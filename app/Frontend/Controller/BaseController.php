<?php

declare(strict_types=1);

namespace App\Frontend\Controller;

use Magepattern\Component\Tool\SmartyTool;
use Magepattern\Component\HTTP\Session;
use Magepattern\Component\HTTP\Url;
use Magepattern\Component\Debug\Logger;
use App\Frontend\Db\SettingDb;
use App\Frontend\Db\LangDb;
use App\Frontend\Db\CompanyDb;
use App\Frontend\Db\ConfigDb;
use App\Frontend\Db\LogoDb;
use App\Frontend\Db\MenuDb;
use App\Frontend\Db\ShareDb;
use App\Component\File\ImageTool;
use Smarty\Smarty;
use Magepattern\Component\HTTP\JSON;
use App\Component\Routing\UrlTool;
use App\Frontend\Model\SeoHelper;
use App\Component\Hook\HookManager;
use Detection\MobileDetect;

abstract class BaseController
{
    protected Smarty $view;
    protected Session $session;
    protected Logger $logger;
    protected array $siteSettings = [];
    protected array $currentLang = [];
    protected array $companyInfo = [];
    protected string $logoUrl = '';
    /**
     * @var JSON
     */
    protected JSON $json;

    public function __construct()
    {
        // NOUVEAU : Configuration de l'outil de chiffrement Magepattern
        // Placé tout en haut pour que tout le frontend puisse l'utiliser (Formulaires de contact, etc.)
        if (class_exists('\Magepattern\Component\Security\CryptTool')) {
            $secretKey = defined('SECRET_KEY') ? constant('SECRET_KEY') : null;

            \Magepattern\Component\Security\CryptTool::configure(
                $secretKey,
                ROOT_DIR . 'app' . DIRECTORY_SEPARATOR . 'init',
                'MagixCMS'
            );
        }

        $this->view = SmartyTool::getInstance('front');
        $this->logger = Logger::getInstance();
        $this->json = new JSON();

        // 1. On charge les configurations depuis la BDD
        $this->initSettings();

        $cacheSetting = $this->siteSettings['cache']['value'] ?? 'none';

        if ($cacheSetting !== 'none') {
            // Le cache est activé dans l'admin
            $this->view->setCaching(Smarty::CACHING_LIFETIME_CURRENT);
            $this->view->setCacheLifetime(3600); // 1 heure de cache
        } else {
            // Le cache est désactivé
            $this->view->setCaching(Smarty::CACHING_OFF);
        }

        // 3. Suite de vos initialisations habituelles...
        $isSsl = isset($this->siteSettings['ssl']['value']) ? (int)$this->siteSettings['ssl']['value'] : 0;
        $isSslActive = ($isSsl === 1);

        $this->session = new Session($isSslActive);

        static $pluginsLoaded = false;

        if (!$pluginsLoaded) {
            if (class_exists('\App\Component\Hook\HookManager')) {
                $this->view->registerPlugin('function', 'hook', ['\App\Component\Hook\HookManager', 'smartyHook']);

                $this->view->registerPlugin('function', 'event', function(array $params, $template) {
                    return HookManager::exec($params);
                });
            }

            $this->bootPlugins();

            $pluginsLoaded = true;
        }

        $this->initSiteUrl();
        $this->initSkin();
        $this->initLanguage();
        $this->initTranslations();

        $this->checkMaintenanceMode();

        $this->initCookieConsent();
        $this->initDeviceDetection();
        $this->initGlobalData();
        $this->initMenu();
        $this->initCanonicalUrl();
    }

    /**
     * @return void
     */
    // BaseController.php

    private function initMenu(): void
    {
        $menuDb = new MenuDb();
        $idLang = (int)($this->currentLang['id_lang'] ?? 1);
        $isoLang = $this->currentLang['iso_lang'] ?? 'fr';
        $urlTool = new UrlTool();

        $menuTree = $menuDb->getFrontendTree($idLang, $isoLang);

        foreach ($menuTree as &$item) {

            $urlLink = (string)($item['url_link'] ?? '');

            if (!empty($urlLink) && !str_starts_with($urlLink, 'http') && $urlLink !== '#') {
                $urlLink = '/' . ltrim($urlLink, '/');

                if (!str_starts_with($urlLink, "/{$isoLang}/") && $urlLink !== "/{$isoLang}") {
                    $urlLink = "/{$isoLang}{$urlLink}";
                }

                // Forcer le slash de fin pour les URLs internes
                // On s'assure de ne pas casser les URLs contenant des paramètres (?) ou des ancres (#)
                if (!str_contains($urlLink, '?') && !str_contains($urlLink, '#')) {
                    $urlLink = rtrim($urlLink, '/') . '/';
                }

                $item['url_link'] = $urlLink;
            }

            if (isset($item['mode_link']) && in_array($item['mode_link'], ['dropdown', 'mega'])) {
                $type = $item['type_link'] ?? '';
                $idPageTarget = (int)($item['id_page'] ?? 0);

                if ($type === 'pages' && $idPageTarget > 0) {
                    $subData = $menuDb->getSubPages($idPageTarget, $idLang);
                    foreach ($subData as &$sub) {
                        $sub['url_link'] = $urlTool->buildUrl([
                            'type' => 'pages',
                            'id'   => $sub['id_pages'],
                            'url'  => $sub['url_pages'] ?? $sub['url_link'],
                            'iso'  => $isoLang
                        ]);
                    }
                    $item['subdata'] = $subData;
                }
                elseif ($type === 'about_page' && $idPageTarget > 0) {
                    $subData = $menuDb->getSubAbout($idPageTarget, $idLang);
                    foreach ($subData as &$sub) {
                        $sub['url_link'] = $urlTool->buildUrl([
                            'type' => 'about',
                            'id'   => $sub['id_about'],
                            'url'  => $sub['url_about'],
                            'iso'  => $isoLang
                        ]);
                    }
                    $item['subdata'] = $subData;
                }
                elseif ($type === 'category' && $idPageTarget > 0) {
                    $subData = $menuDb->getSubCategories($idPageTarget, $idLang);
                    foreach ($subData as &$sub) {
                        $sub['url_link'] = $urlTool->buildUrl([
                            'type' => 'category',
                            'id'   => $sub['id_cat'],
                            'url'  => $sub['url_cat'],
                            'iso'  => $isoLang
                        ]);
                    }
                    $item['subdata'] = $subData;
                }
            }
        }
        unset($item);

        $currentUrl = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
        $this->markActiveTrail($menuTree, $currentUrl, $isoLang);

        $this->view->assign('menuData', $menuTree);
        $this->view->assign('active_link', ['controller' => '', 'ids' => []]);
    }

    /**
     * @return void
     */
    private function bootPlugins(): void
    {
        $pluginsDir = ROOT_DIR . 'plugins';
        if (!is_dir($pluginsDir)) return;

        foreach (scandir($pluginsDir) as $pluginFolder) {
            if ($pluginFolder === '.' || $pluginFolder === '..') continue;

            $bootFile = $pluginsDir . DS . $pluginFolder . DS . 'Boot.php';
            if (file_exists($bootFile)) {

                require_once $bootFile;

                $bootClass = "\\Plugins\\" . $pluginFolder . "\\Boot";
                if (class_exists($bootClass)) {
                    $bootInstance = new $bootClass();
                    if (method_exists($bootInstance, 'register')) {
                        $bootInstance->register();
                    }
                }
            }
        }
    }

    /**
     * @return void
     */
    private function initSettings(): void
    {
        $settingDb = new SettingDb();
        $this->siteSettings = $settingDb->fetchAllSettings();
        $this->view->assign('mc_settings', $this->siteSettings);
    }

    /**
     * @return void
     */
    private function initSiteUrl(): void
    {
        // 1. DÉTECTION DE L'ENVIRONNEMENT (DEV vs PROD)
        $isDevMode = false;

        // Méthode A : Si vous avez un paramètre "mode" dans votre BDD (mc_setting)
        if (isset($this->siteSettings['mode']['value']) && (int)$this->siteSettings['mode']['value'] == "dev") {
            $isDevMode = true;
        }
        // Méthode B : Fallback automatique -> Si on est en local, on force le mode Dev
        elseif (in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', '::1'])) {
            $isDevMode = true;
        }
        // (Vous pouvez aussi utiliser une constante ici ex: if(defined('APP_ENV') && APP_ENV === 'dev'))

        // 2. RÉCUPÉRATION DE L'URL ET DU HOST ACTUEL
        $baseSiteUrl = rtrim(Url::resolve(''), '/');
        // On récupère le host actuel (et on enlève le port ex: :8000 s'il y en a un)
        $currentHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);

        // 3. BOUCLIER DE PRODUCTION (Host Header Validation)
        if (!$isDevMode) {
            $settingDb = new SettingDb();
            $allowedDomains = $settingDb->getAllowedDomains();

            // Si la table des domaines n'est pas vide ET que le domaine actuel n'est pas dedans
            if (!empty($allowedDomains) && !in_array($currentHost, $allowedDomains, true)) {

                // On log la tentative d'intrusion
                $this->logger->log("Sécurité: Tentative d'accès bloquée via un domaine non autorisé ({$currentHost})", "security");

                // On coupe brutalement l'accès avec une erreur 403 (Interdit)
                header('HTTP/1.1 403 Forbidden');
                die("Erreur 403 : L'accès via ce nom de domaine n'est pas autorisé par le CMS.");
            }
        }

        // 4. FALLBACK SSL (Optionnel, si la BDD exige le HTTPS mais que le serveur l'a manqué)
        $dbSsl = isset($this->siteSettings['ssl']['value']) ? (int)$this->siteSettings['ssl']['value'] : 0;
        if ($dbSsl === 1 && str_starts_with($baseSiteUrl, 'http://')) {
            $baseSiteUrl = str_replace('http://', 'https://', $baseSiteUrl);
        }

        // 5. ASSIGNATION
        $this->view->assign('site_url', $baseSiteUrl);
    }

    /**
     * @return void
     */
    private function initSkin(): void
    {
        $baseSkinDir = realpath(ROOT_DIR . 'skin');
        $rawSkinFolder = (string)($this->siteSettings['theme']['value'] ?? 'default');

        // 1. Assainissement strict : lettres, chiffres, tirets uniquement (neutralise ../)
        $cleanSkinFolder = basename(preg_replace('/[^a-zA-Z0-9_-]/', '', $rawSkinFolder));
        if (empty($cleanSkinFolder)) {
            $cleanSkinFolder = 'default';
        }

        $skinPath = ROOT_DIR . 'skin' . DS . $cleanSkinFolder;
        $realSkinPath = realpath($skinPath);

        // 2. Validation triple :
        // - Le dossier existe et est bien confiné dans /skin/
        // - Le fichier maître layout.tpl est bien présent
        $isValidSkin = ($baseSkinDir !== false &&
            $realSkinPath !== false &&
            str_starts_with($realSkinPath, $baseSkinDir) &&
            is_dir($realSkinPath) &&
            file_exists($realSkinPath . DS . 'layout.tpl'));

        if ($isValidSkin) {
            $activeSkin = $cleanSkinFolder;
            $activePath = $realSkinPath;
        } else {
            // 3. VRAI REPLI DE SÉCURITÉ SUR LE THÈME PAR DÉFAUT
            $this->logger->log("Le skin '{$rawSkinFolder}' est invalide ou incomplet. Basculement sécurisé sur default.", "warning");
            $activeSkin = 'default';
            $activePath = ROOT_DIR . 'skin' . DS . 'default';
        }

        $this->view->setTemplateDir($activePath);
        $this->view->setConfigDir($activePath . DS . 'i18n');

        $siteUrl = $this->view->getTemplateVars('site_url');
        $this->view->assign('skin_url', $siteUrl . '/skin/' . $activeSkin);

        // On mémorise le thème validé pour éviter les réévaluations dans les méthodes suivantes
        $this->siteSettings['theme']['value'] = $activeSkin;
    }

    /**
     * @return void
     */
    private function initLanguage(): void
    {
        $langDb = new LangDb();
        $allLangs = $langDb->getFrontendLanguages(); // Toutes les langues
        $defaultLang = $langDb->getDefaultLanguage() ?: ['id_lang' => 1, 'iso_lang' => 'fr'];

        $requestedIso = '';

        // 1. Vérifier si l'URL contient une langue (ex: ?lang=en)
        if (!empty($_GET['lang'])) {
            $requestedIso = strtolower(trim($_GET['lang']));
        }
        // 2. Sinon, vérifier la session
        elseif ($this->session->get('user_lang')) {
            $requestedIso = $this->session->get('user_lang');
        }

        // 3. Chercher la langue dans la liste via une variable temporaire (pour respecter le type array)
        $foundLang = [];
        if ($requestedIso) {
            foreach ($allLangs as $lang) {
                if ($lang['iso_lang'] === $requestedIso) {
                    $foundLang = $lang;
                    break;
                }
            }
        }

        // 4. On assigne la langue trouvée, sinon on prend celle par défaut
        $this->currentLang = !empty($foundLang) ? $foundLang : $defaultLang;

        // 5. Sauvegarder en session pour éviter de la perdre en naviguant
        if ($this->session->get('user_lang') !== $this->currentLang['iso_lang']) {
            $this->session->set('user_lang', $this->currentLang['iso_lang']);
        }

        // 6. Assigner à Smarty
        $this->view->assign('current_lang', $this->currentLang);
        $this->view->assign('langs', $allLangs);
        $this->view->assign('default_lang', $defaultLang);
    }

    /**
     * Lit le cookie de consentement RGPD (magix_consent) s'il existe
     * et transmet l'objet JSON décodé à Smarty.
     */
    private function initCookieConsent(): void
    {
        $consentedCookies = [];
        $consentAsked = false;

        // Le nom du cookie doit correspondre exactement à celui défini dans votre JS (cookie-consent.js)
        $cookieName = 'magix_consent';

        if (isset($_COOKIE[$cookieName])) {
            $consentAsked = true; // L'utilisateur a déjà répondu au bandeau

            // On décode la chaîne JSON stockée dans le cookie
            $decoded = json_decode($_COOKIE[$cookieName], true);

            // Si le JSON est valide, on l'assigne au tableau
            if (is_array($decoded)) {
                $consentedCookies = $decoded;
            }
        }

        // On assigne les variables à Smarty
        $this->view->assign([
            'consentedCookies' => $consentedCookies,
            'consentAsked'     => $consentAsked
        ]);
    }
    /**
     * Détecte le type d'appareil du visiteur et assigne les variables à Smarty.
     */
    private function initDeviceDetection(): void
    {
        try {
            $detect = new MobileDetect();

            $isTablet  = $detect->isTablet();
            $isPhone   = $detect->isMobile() && !$isTablet;
            $isDesktop = !$detect->isMobile();

            //  AJOUT DU 3ème PARAMÈTRE "true" POUR LE NOCACHE
            $this->view->assign([
                'is_phone'   => $isPhone,
                'is_tablet'  => $isTablet,
                'is_desktop' => $isDesktop,
                'is_mobile'  => $detect->isMobile()
            ], null, true);

        } catch (\Throwable $e) {
            $this->logger->log("Erreur MobileDetect : " . $e->getMessage(), "warning");

            //  IDEM ICI EN CAS D'ERREUR
            $this->view->assign([
                'is_phone'   => false,
                'is_tablet'  => false,
                'is_desktop' => true,
                'is_mobile'  => false
            ], null, true);
        }
    }
    /**
     * Centralise le chargement de TOUTES les données transversales
     */
    /**
     * Centralise le chargement de TOUTES les données transversales
     */
    private function initGlobalData(): void
    {
        try {
            // 1. ENTREPRISE ET CONFIG
            $companyDb = new CompanyDb();
            $companyInfo = $companyDb->getCompanyInfo() ?: [];
            $this->companyInfo = $companyInfo;

            // J'assigne les deux noms pour ne pas casser vos anciens templates
            $this->view->assign('company', $companyInfo);
            $this->view->assign('companyData', $companyInfo);

            $configDb = new ConfigDb();
            $this->view->assign('mc_config', $configDb->getGlobalConfig());

            // 2. LOGO
            $logoDb = new LogoDb();
            $imageTool = new ImageTool();
            $idLang = (int)($this->currentLang['id_lang'] ?? 1);

            // --- Logo Principal (Header) ---
            $rawLogo = $logoDb->getActiveLogo($idLang);
            $activeLogo = null;
            if ($rawLogo) {
                $formattedLogos = $imageTool->setModuleImages('logo', 'logo', [$rawLogo], 0, '/img/logo/');
                $activeLogo = $formattedLogos[0] ?? null;
            }
            $this->view->assign('logo', $activeLogo);

            // --- Logo Secondaire (Footer) ---
            $rawFooterLogo = $logoDb->getActiveFooterLogo($idLang);
            $activeFooterLogo = null;
            if ($rawFooterLogo) {
                $formattedFooterLogos = $imageTool->setModuleImages('logo', 'logo', [$rawFooterLogo], 0, '/img/logo/');
                $activeFooterLogo = $formattedFooterLogos[0] ?? null;
            }
            $this->view->assign('logoFooter', $activeFooterLogo);

            // 3. VARIABLES D'URL POUR LE FRONTEND (Multilingue)
            $siteUrl = rtrim((string)$this->view->getTemplateVars('site_url'), '/');
            $baseUrl = $siteUrl . '/';
            $langIso = (string)($this->currentLang['iso_lang'] ?? '');

            $langs = $this->view->getTemplateVars('langs');
            $isMultilang = (is_array($langs) && count($langs) > 1);

            $this->view->assign([
                'base_url'     => $baseUrl,
                'lang_iso'     => $langIso,
                'is_multilang' => $isMultilang
            ]);

            // 4. LOGO ACTIF ET JSON-LD GLOBAL (@graph WebSite + Organization + sameAs)
            $this->logoUrl = $this->extractLogoUrl($activeLogo, $siteUrl);
            SeoHelper::setLogoUrl($this->logoUrl);

            $siteDesc = (string)($this->siteSettings['site_description']['value'] ?? '');
            $this->refreshGlobalJsonLd($siteDesc);

            // 5. RÉSEAUX DE PARTAGE
            $shareDb = new ShareDb();
            $this->view->assign('shareNetworks', $shareDb->getActiveNetworks());

            // 6. FAVICON
            $faviconPath = ROOT_DIR . 'img' . DS . 'favicon' . DS . 'favicon-32x32.png';
            $hasFavicon = false;
            $faviconVersion = '';

            if (file_exists($faviconPath)) {
                $hasFavicon = true;
                $faviconVersion = (string)filemtime($faviconPath);
            }

            $this->view->assign([
                'has_favicon'     => $hasFavicon,
                'favicon_version' => $faviconVersion
            ]);

        } catch (\Throwable $e) {
            $this->logger->log("Erreur chargement globales front : " . $e->getMessage(), "warning");
        }
    }
    /**
     * Génère ou met à jour le JSON-LD global du site (disponible sur toutes les pages et plugins)
     */
    protected function refreshGlobalJsonLd(string $seoDesc = ''): void
    {
        $siteUrl  = (string)$this->view->getTemplateVars('site_url');
        $isoLang  = (string)($this->currentLang['iso_lang'] ?? 'fr');
        $siteName = !empty($this->companyInfo['name']) ? (string)$this->companyInfo['name'] : 'Magix CMS';

        $globalJsonLd = SeoHelper::generateGlobalGraphJsonLd(
            $siteName,
            $siteUrl,
            $isoLang,
            $seoDesc,
            $this->companyInfo,
            $this->logoUrl
        );

        $this->view->assign('global_json_ld', $globalJsonLd);
    }

    /**
     * Extrait l'URL absolue du logo actif formaté par ImageTool
     */
    private function extractLogoUrl(?array $activeLogo, string $siteUrl): string
    {
        if (empty($activeLogo['img']) || !is_array($activeLogo['img'])) {
            return '';
        }

        $logoSrc = '';
        foreach (['original', 'large', 'default', 'medium', 'small'] as $sizeKey) {
            if (!empty($activeLogo['img'][$sizeKey]['src'])) {
                $logoSrc = (string)$activeLogo['img'][$sizeKey]['src'];
                break;
            }
        }

        if ($logoSrc === '') {
            foreach ($activeLogo['img'] as $variant) {
                if (is_array($variant) && !empty($variant['src'])) {
                    $logoSrc = (string)$variant['src'];
                    break;
                }
            }
        }

        if ($logoSrc === '') {
            return '';
        }

        return preg_match('#^https?://#i', $logoSrc)
            ? $logoSrc
            : $siteUrl . '/' . ltrim($logoSrc, '/');
    }
    /**
     * Charge les fichiers de traduction (.conf) pour le thème et les plugins
     */
    protected function initTranslations(): void
    {
        $locale = $this->currentLang['iso_lang'] ?? 'fr';

        // 1. PLUGINS D'ABORD (Priorité basse)
        // On charge les traductions de tous les plugins actifs.
        $this->stackPluginsTranslations($locale);

        // 2. SKIN EN DERNIER (Priorité haute : écrase les clés identiques des plugins)
        // On utilise le thème déjà assaini et validé par initSkin
        $skinFolder = basename(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($this->siteSettings['theme']['value'] ?? 'default')));
        $skinConfFile = ROOT_DIR . 'skin' . DS . $skinFolder . DS . 'i18n' . DS . $locale . '.conf';

        try {
            if (file_exists($skinConfFile)) {
                $this->view->configLoad($skinConfFile);
            } else {
                // Fallback sur le français si la langue demandée n'existe pas dans le skin
                $fallbackConfFile = ROOT_DIR . 'skin' . DS . $skinFolder . DS . 'i18n' . DS . 'fr.conf';
                if (file_exists($fallbackConfFile)) {
                    $this->view->configLoad($fallbackConfFile);
                }
            }
        } catch (\Exception $e) {
            $this->logger->log("Erreur chargement i18n front (Skin) : " . $e->getMessage(), "warning");
        }
    }

    /**
     * Empile les traductions frontend des plugins
     */
    private function stackPluginsTranslations(string $locale): void
    {
        $pluginsPath = ROOT_DIR . 'plugins' . DS;
        if (!is_dir($pluginsPath)) return;

        try {
            foreach (scandir($pluginsPath) as $pluginFolder) {
                if ($pluginFolder === '.' || $pluginFolder === '..') continue;

                $pluginConf = $pluginsPath . $pluginFolder . DS . 'i18n' . DS . 'front' . DS . $locale . '.conf';

                if (file_exists($pluginConf)) {
                    $this->view->configLoad($pluginConf);
                }
            }
        } catch (\Throwable $e) {
            $this->logger->log("Erreur chargement i18n front (Plugins) : " . $e->getMessage(), "warning");
        }
    }
    private function initCanonicalUrl(): void
    {
        $settingDb = new SettingDb();
        $canonicalDomain = $settingDb->getCanonicalDomain();

        if (!$canonicalDomain) {
            $this->view->assign('canonical_url', false);
            return;
        }

        $requestUri = $_SERVER['REQUEST_URI'] ?? '/';

        // On bloque les requêtes de fichiers statiques fantômes
        // Si la requête cherche une image, une icône ou un fichier txt, on coupe court.
        if (preg_match('/\.(ico|png|jpg|jpeg|gif|webp|txt)$/i', $requestUri)) {
            $this->view->assign('canonical_url', false);
            return;
        }

        $isSsl = isset($this->siteSettings['ssl']['value']) ? (int)$this->siteSettings['ssl']['value'] : 0;
        $protocol = ($isSsl === 1) ? 'https://' : 'http://';

        $cleanDomain = rtrim($canonicalDomain, '/');

        $uriParts = explode('?', $requestUri);
        $cleanUri = $uriParts[0];

        $canonicalUrl = $protocol . $cleanDomain . $cleanUri;

        $this->view->assign('canonical_url', $canonicalUrl);
    }

    /**
     * Vérifie si le site est en maintenance et bloque l'accès aux visiteurs.
     * Laisse passer les administrateurs connectés avec un avertissement.
     */
    private function checkMaintenanceMode(): void
    {
        $isMaintenance = isset($this->siteSettings['maintenance']['value']) ? (int)$this->siteSettings['maintenance']['value'] : 0;

        $companyDb = new CompanyDb();
        // S'assurer qu'on passe bien un tableau même si vide
        $companyInfo = $companyDb->getCompanyInfo() ?: [];

        // 2. Fallbacks SEO par défaut
        $siteName = $companyInfo['name'] ?? 'MagixCMS';

        if ($isMaintenance === 1) {

            // On utilise bien 'id_admin' comme vous l'avez précisé
            $isAdminLoggedIn = $this->session->get('id_admin') !== null;

            if (!$isAdminLoggedIn) {
                // VISITEUR : On bloque et on affiche la page 503
                header('HTTP/1.1 503 Service Temporarily Unavailable');
                header('Status: 503 Service Temporarily Unavailable');
                header('Retry-After: 3600');

                $this->view->assign('companyData', $siteName);
                $this->view->assign('skin_url', $this->view->getTemplateVars('site_url') . '/skin/default');

                $this->view->display('maintenance.tpl');
                exit;
            } else {
                //  ADMINISTRATEUR : On laisse passer, mais on prévient Smarty !
                $this->view->assign('admin_maintenance_warning', true);
            }
        } else {
            // Sécurité : on s'assure que la variable est à false en temps normal
            $this->view->assign('admin_maintenance_warning', false);
        }
    }

    /**
     * Parcours récursivement l'arbre du menu pour définir 'active' = true
     * sur le lien courant ET sur tous ses parents (Active Trail).
     */
    private function markActiveTrail(array &$items, string $currentUrl, string $isoLang): bool
    {
        $hasActiveChild = false;

        foreach ($items as &$item) {
            $item['active'] = false; // Initialisation par défaut
            $linkUrl = $item['url_link'] ?? '';

            $isMatch = false;

            // On compare les URLs (en ignorant le slash de fin pour éviter les faux négatifs)
            if ($linkUrl === $currentUrl || rtrim($linkUrl, '/') === rtrim($currentUrl, '/')) {
                // Règle stricte pour la page d'accueil (pour éviter qu'elle ne soit active partout)
                $homeUrls = ['/', "/{$isoLang}", "/{$isoLang}/"];
                if (!in_array($linkUrl, $homeUrls) || in_array($currentUrl, $homeUrls)) {
                    $isMatch = true;
                }
            }

            // Si c'est le lien exact
            if ($isMatch) {
                $item['active'] = true;
                $hasActiveChild = true;
            }

            // Si l'élément possède un sous-menu, on plonge dedans !
            if (!empty($item['subdata'])) {
                // L'appel récursif nous dira si un des enfants (ou petits-enfants) est actif
                $childIsActive = $this->markActiveTrail($item['subdata'], $currentUrl, $isoLang);

                if ($childIsActive) {
                    $item['active'] = true; // LA MAGIE EST ICI : Le parent s'allume !
                    $hasActiveChild = true;
                }
            }
        }

        return $hasActiveChild; // On prévient le niveau supérieur
    }

    /**
     * Affiche la page d'erreur 404 globale et stoppe le script.
     */
    /**
     * @return void
     * @throws \Smarty\Exception
     */
    protected function render404(): void
    {
        // 1. On envoie le code HTTP 404 au navigateur (crucial pour le SEO)
        header("HTTP/1.0 404 Not Found");

        // 2. Récupération des traductions SEO (.conf) avec fallback par défaut
        $seoTitle = (string)($this->view->getConfigVars('error_404_seo_title') ?: 'Page introuvable - Erreur 404');
        $seoDesc  = (string)($this->view->getConfigVars('error_404_seo_desc') ?: "La page que vous recherchez n'existe plus ou a été déplacée.");

        $this->view->assign([
            'seo_title'     => $seoTitle,
            'seo_desc'      => $seoDesc,
            'canonical_url' => false // On ne veut pas de balise canonical sur une 404
        ]);

        // 3. Affichage du template
        $tpl404 = 'errors/404.tpl';
        if ($this->view->templateExists($tpl404)) {
            $this->view->display($tpl404);
        } else {
            // Sécurité ultime si le fichier tpl a été supprimé par erreur
            die('<h1>' . htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') . '</h1><p>' . htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') . '</p>');
        }

        // 4. TRÈS IMPORTANT : On coupe l'exécution de PHP ici !
        exit;
    }
    /**
     * Envoie une réponse JSON proprement formatée et arrête le script.
     */
    protected function jsonResponse(bool $status, string $message, array $data = []): void
    {
        $payload = array_merge([
            'status'  => $status,
            'success' => $status,
            'message' => $message,
            'time'    => time()
        ], $data);

        header('Content-Type: application/json; charset=utf-8');
        echo $this->json->encode($payload);
        exit;
    }
    /**
     * @return void
     */
    abstract public function run(): void;
}