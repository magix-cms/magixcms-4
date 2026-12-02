<?php

declare(strict_types=1);

namespace App\Frontend\Controller;

use App\Frontend\Db\HomeDb;

class HomeController extends BaseController
{
    public function run(): void
    {
        $db = new HomeDb();
        $idLang = (int)$this->currentLang['id_lang'];

        // 1. Récupération des données (renverra false si désactivé)
        $homeData = $db->getHomeDataByLang($idLang);

        // 2. Fallbacks SEO par défaut (réutilise $this->companyInfo chargé par BaseController)
        $siteName = $this->companyInfo['name'] ?? 'MagixCMS';
        $seoTitle = $siteName;
        $seoDesc  = '';

        if ($homeData) {
            $seoTitle = !empty($homeData['seo_title_page']) ? $homeData['seo_title_page'] : $siteName;
            $seoDesc  = (string)($homeData['seo_desc_page'] ?? '');
        }

        // 3. Enrichit la description du nœud WebSite dans le JSON-LD global si renseignée
        if ($seoDesc !== '') {
            $this->refreshGlobalJsonLd($seoDesc);
        }

        // 4. Assignation à Smarty
        $this->view->assign([
            'seo_title' => $seoTitle,
            'seo_desc'  => $seoDesc,
            'home_data' => $homeData ?: [],
            'current_c' => 'home'
        ]);

        // 5. Affichage du template
        $this->view->display('home/index.tpl');
    }
}