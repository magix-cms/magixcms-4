<?php

declare(strict_types=1);

namespace Plugins\MagixLastNews\src;

use App\Frontend\Db\NewsDb;
use App\Frontend\Model\NewsPresenter;
use Magepattern\Component\Tool\SmartyTool;
use App\Frontend\Db\CompanyDb;
use App\Component\Db\PluginDb;
use Magepattern\Component\HTTP\Url;

class FrontendController
{
    /**
     * Méthode appelée par défaut par le HookManager
     */
    public static function renderWidget(array $params = []): string
    {
        $hookName = (string)($params['name'] ?? '');

        // Aiguillage pour le footer
        if (str_starts_with($hookName, 'displayFooterCol')) {
            return self::renderFooterWidget($params);
        }

        // =========================================================
        // 1. DÉTECTION FIABLE DU TYPE D'INSTANCE (news vs calendar)
        // =========================================================
        static $callCount = [];

        if (!isset($callCount[$hookName])) {
            $callCount[$hookName] = 0;
        }

        $currentIndex = $callCount[$hookName];
        $callCount[$hookName]++;

        // Priorité à instance_slug fourni directement par HookManager::execFront()
        $itemSlug = strtolower(trim((string)($params['instance_slug'] ?? '')));

        if ($itemSlug === '' || $itemSlug === 'default') {
            $pluginDb = new PluginDb();
            $widgetOrder = $pluginDb->getWidgetOrder($hookName, 'MagixLastNews');
            if (isset($widgetOrder[$currentIndex])) {
                $itemSlug = strtolower(trim((string)($widgetOrder[$currentIndex]['item_slug'] ?? '')));
            }
        }

        $isEventMode = ($itemSlug === 'calendar');

        // =========================================================
        // 2. RÉCUPÉRATION DES DONNÉES SQL
        // =========================================================
        $currentLang = $params['current_lang'] ?? ['id_lang' => 1, 'iso_lang' => 'fr'];
        $idLang      = (int)($currentLang['id_lang'] ?? 1);
        $siteUrl     = rtrim((string)($params['site_url'] ?? 'http://localhost'), '/');
        $skinFolder  = (string)($params['mc_settings']['theme']['value'] ?? 'default');

        $newsDb = new NewsDb();

        $queryFilters = [
            'limit'    => 3,
            'is_event' => $isEventMode
        ];

        $dbResult = $newsDb->getNewsList($idLang, $queryFilters);
        $rawNews  = $dbResult['items'] ?? [];

        if (empty($rawNews)) {
            return '';
        }

        $lastNews    = [];
        $companyDb   = new CompanyDb();
        $companyInfo = $companyDb->getCompanyInfo() ?: [];

        foreach ($rawNews as $row) {
            $formatted = NewsPresenter::format($row, $currentLang, $siteUrl, $companyInfo, $skinFolder);

            $tags = $newsDb->getNewsTags((int)$formatted['id'], $idLang);
            if ($tags) {
                foreach ($tags as &$tag) {
                    $tag['slug'] = Url::clean($tag['name_tag']);
                }
                unset($tag);
            }
            $formatted['tags'] = $tags;

            $lastNews[] = $formatted;
        }

        // =========================================================
        // 3. RENDU SMARTY SÉCURISÉ
        // =========================================================
        $view = SmartyTool::getInstance('front');

        $view->assign('is_event_widget', $isEventMode);
        $view->assign('last_news', $lastNews);

        // Inclusion de la langue et (en mode agenda) de la date du jour pour éviter tout cache périmé
        $dateSalt = $isEventMode ? '_' . date('Y-m-d') : '';
        $cacheId  = md5('magixlastnews_' . $idLang . '_' . $hookName . '_' . $itemSlug . '_' . $currentIndex . $dateSalt);

        return $view->fetch(ROOT_DIR . 'plugins/MagixLastNews/views/front/widget.tpl', $cacheId);
    }

    /**
     * Méthode spécifique pour le Footer
     */
    public static function renderFooterWidget(array $params = []): string
    {
        $currentLang = $params['current_lang'] ?? ['id_lang' => 1, 'iso_lang' => 'fr'];
        $idLang      = (int)($currentLang['id_lang'] ?? 1);
        $siteUrl     = rtrim((string)($params['site_url'] ?? 'http://localhost'), '/');
        $skinFolder  = (string)($params['mc_settings']['theme']['value'] ?? 'default');

        $newsDb = new NewsDb();

        $dbResult = $newsDb->getNewsList($idLang, [
            'limit'    => 3,
            'is_event' => false
        ]);

        $rawNews = $dbResult['items'] ?? [];

        if (empty($rawNews)) {
            return '';
        }

        $footerNews  = [];
        $companyDb   = new CompanyDb();
        $companyInfo = $companyDb->getCompanyInfo() ?: [];

        foreach ($rawNews as $row) {
            $footerNews[] = NewsPresenter::format($row, $currentLang, $siteUrl, $companyInfo, $skinFolder);
        }

        $view = SmartyTool::getInstance('front');
        $view->assign('footer_news', $footerNews);

        $cacheId = md5('magixlastnews_footer_' . $idLang);

        return $view->fetch(ROOT_DIR . 'plugins/MagixLastNews/views/front/widget_footer.tpl', $cacheId);
    }
}
