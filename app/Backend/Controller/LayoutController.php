<?php

declare(strict_types=1);

namespace App\Backend\Controller;

use App\Backend\Db\LayoutDb;
use Magepattern\Component\HTTP\Request;
use Magepattern\Component\Tool\FormTool;
use Magepattern\Component\Tool\SmartyTool;
use App\Component\Cache\CacheManager; //  Import du gestionnaire de cache

class LayoutController extends BaseController
{
    protected LayoutDb $layoutDb;

    private const CORE_HOOKS = [
        'displayHomeTop',
        'displayHomeBottom',
        'displayLeftColumn',
        'displayPageBottom',
        'displayCategoryBottom',
        'displayProductExtraContent',
        'displayProductPrivateVideos',
        'displayNewsBottom',
        'displayFooter',
        'displayFooterColLeft',
        'displayFooterColCenter',
        'displayFooterColRight',
        'displayFooterBottom'
    ];

    /**
     *
     */
    public function __construct()
    {
        parent::__construct();
        $this->layoutDb = new LayoutDb();
    }

    /**
     * @return void
     * @throws \Random\RandomException
     * @throws \Smarty\Exception
     */
    public function run(): void
    {
        $action = $_GET['action'] ?? 'index';
        if (method_exists($this, $action)) {
            $this->$action();
        } else {
            $this->index();
        }
    }

    /**
     * @return void
     * @throws \Random\RandomException
     * @throws \Smarty\Exception
     */
    public function index(): void
    {
        $view = SmartyTool::getInstance('admin');
        $hooks = $this->layoutDb->getAllHooks() ?: [];

        $groupedLayout = [
            'Accueil'               => [],
            'Général & Pages'       => [],
            'Pied de page (Footer)' => []
        ];

        foreach ($hooks as $hook) {
            $hookName = $hook['name'];
            $zoneData = [
                'info'    => $hook,
                'is_core' => in_array($hookName, self::CORE_HOOKS, true),
                'items'   => $this->layoutDb->getItemsByHook((int)$hook['id_hook']) ?: []
            ];

            if (str_contains($hookName, 'Home')) {
                $groupedLayout['Accueil'][] = $zoneData;
            } elseif (str_contains($hookName, 'Footer')) {
                $groupedLayout['Pied de page (Footer)'][] = $zoneData;
            } else {
                $groupedLayout['Général & Pages'][] = $zoneData;
            }
        }

        $availablePlugins = $this->getAvailablePlugins();

        $view->assign([
            'layout_groups'    => $groupedLayout,
            'layout'           => $hooks,
            'availablePlugins' => $availablePlugins,
            'hashtoken'        => $this->session->getToken()
        ]);

        $view->display('layout/index.tpl');
    }

    /**
     * @return array
     */
    private function getAvailablePlugins(): array
    {
        $pluginsDir = ROOT_DIR . 'plugins';
        $plugins = [];

        if (is_dir($pluginsDir)) {
            $items = scandir($pluginsDir);

            foreach ($items as $folder) {
                if ($folder === '.' || $folder === '..') continue;

                $pluginPath = $pluginsDir . DS . $folder;
                $manifestFile = $pluginPath . DS . 'manifest.json';

                if (is_dir($pluginPath) && file_exists($manifestFile)) {
                    $jsonContent = file_get_contents($manifestFile);
                    $manifest = json_decode($jsonContent, true);

                    if (is_array($manifest)) {
                        $hasDefaultHooks = !empty($manifest['default_hooks']) && is_array($manifest['default_hooks']);
                        $isExplicitlyHookable = isset($manifest['hookable']) && $manifest['hookable'] === true;

                        if ($hasDefaultHooks || $isExplicitlyHookable) {
                            $plugins[] = [
                                'technical_name' => $folder,
                                'display_name'   => $manifest['name'] ?? $folder,
                                'description'    => $manifest['description'] ?? ''
                            ];
                        }
                    }
                }
            }
        }

        usort($plugins, function ($a, $b) {
            return strcmp($a['display_name'], $b['display_name']);
        });

        return $plugins;
    }

    /**
     * @return void
     */
    public function add(): void
    {
        if (!Request::isMethod('POST')) $this->jsonResponse(false, 'Méthode non autorisée.');

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) $this->jsonResponse(false, 'Jeton invalide.');

        $idHook = (int)($_POST['id_hook'] ?? 0);
        $moduleName = FormTool::simpleClean($_POST['module_name'] ?? '');

        $rawSlug = $_POST['item_slug'] ?? '';
        $itemSlug = null;
        if (!empty(trim($rawSlug))) {
            // On autorise le tiret (-) ET l'underscore (_)
            $itemSlug = strtolower(trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', $rawSlug), '-_'));
        }

        if ($idHook > 0 && !empty($moduleName)) {
            if ($this->layoutDb->addItem($idHook, $moduleName, $itemSlug)) {

                //  PURGE DU CACHE
                CacheManager::clearFrontend('layout');

                $this->jsonResponse(true, 'Widget greffé avec succès.');
            }
        }
        $this->jsonResponse(false, 'Erreur lors de l\'ajout.');
    }

    /**
     * @return void
     */
    public function delete(): void
    {
        $token = $_GET['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) $this->jsonResponse(false, 'Jeton invalide.');

        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0 && $this->layoutDb->deleteItem($id)) {

            //  PURGE DU CACHE
            CacheManager::clearFrontend('layout');

            $this->jsonResponse(true, 'Widget retiré.');
        }
        $this->jsonResponse(false, 'Erreur de suppression.');
    }

    /**
     * @return void
     */
    public function toggle(): void
    {
        $token = $_GET['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) $this->jsonResponse(false, 'Jeton invalide.');

        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0 && $this->layoutDb->toggleActive($id)) {

            //  PURGE DU CACHE
            CacheManager::clearFrontend('layout');

            $this->jsonResponse(true, 'Statut mis à jour.');
        }
        $this->jsonResponse(false, 'Erreur de mise à jour.');
    }

    /**
     * @return void
     */
    public function move(): void
    {
        $token = $_GET['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Jeton invalide.');
        }

        $id = (int)($_GET['id'] ?? 0);
        $dir = $_GET['direction'] ?? '';

        if ($id > 0 && in_array($dir, ['up', 'down'])) {
            if ($this->layoutDb->moveItem($id, $dir)) {

                //  PURGE DU CACHE
                CacheManager::clearFrontend('layout');

                $this->jsonResponse(true, "Déplacement $dir effectué !");
            } else {
                $this->jsonResponse(true, "L'élément est déjà à cette extrémité.");
            }
        }
        $this->jsonResponse(false, "Action impossible.");
    }

    /**
     * @return void
     */
    public function sort(): void
    {
        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Jeton invalide.');
        }

        $idHook = (int)($_POST['id_hook'] ?? 0);
        $ids = $_POST['order'] ?? [];

        if ($idHook > 0 && is_array($ids) && !empty($ids)) {
            if ($this->layoutDb->reorder($ids, $idHook)) {

                //  PURGE DU CACHE
                CacheManager::clearFrontend('layout');

                $this->jsonResponse(true, "L'ordre et les zones ont été mis à jour.");
            }
        }

        $this->jsonResponse(false, "Données invalides ou aucun changement.");
    }

    /**
     * @return void
     */
    public function addHook(): void
    {
        if (!Request::isMethod('POST')) {
            $this->jsonResponse(false, 'Méthode non autorisée.');
        }

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Jeton invalide.');
        }

        $name        = trim((string)($_POST['hook_name'] ?? ''));
        $title       = FormTool::simpleClean($_POST['hook_title'] ?? '');
        $description = FormTool::simpleClean($_POST['hook_description'] ?? '');

        // Format strict : commence par une lettre, alphanumérique + underscore, 3 à 64 caractères
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{2,63}$/', $name)) {
            $this->jsonResponse(
                false,
                'Nom technique invalide (3 à 64 caractères alphanumériques, sans espace, ex: displayProductPrivateVideos).'
            );
        }

        if ($title === '') {
            $this->jsonResponse(false, 'Le titre lisible du hook est obligatoire.');
        }

        if ($this->layoutDb->hookExists($name)) {
            $this->jsonResponse(false, "Le hook « {$name} » existe déjà.");
        }

        $title = mb_substr($title, 0, 128);

        if ($this->layoutDb->addHook($name, $title, $description)) {
            CacheManager::clearFrontend('layout');
            $this->jsonResponse(true, "Zone « {$name} » créée avec succès.", ['reload' => true]);
        }

        $this->jsonResponse(false, 'Erreur lors de la création du hook.');
    }

    /**
     * @return void
     */
    public function deleteHook(): void
    {
        if (!Request::isMethod('POST')) {
            $this->jsonResponse(false, 'Méthode non autorisée.');
        }

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Jeton invalide.');
        }

        $idHook = (int)($_POST['id_hook'] ?? 0);
        if ($idHook <= 0) {
            $this->jsonResponse(false, 'Identifiant de hook invalide.');
        }

        $hook = $this->layoutDb->getHookById($idHook);
        if (!$hook) {
            $this->jsonResponse(false, 'Hook introuvable.');
        }

        if (in_array($hook['name'], self::CORE_HOOKS, true)) {
            $this->jsonResponse(false, 'Les hooks natifs du cœur ne peuvent pas être supprimés.');
        }

        if ($this->layoutDb->countItemsByHook($idHook) > 0) {
            $this->jsonResponse(false, 'Débranchez d\'abord les widgets greffés sur ce hook avant de le supprimer.');
        }

        if ($this->layoutDb->deleteHook($idHook)) {
            CacheManager::clearFrontend('layout');
            $this->jsonResponse(true, "Zone « {$hook['name']} » supprimée.", ['reload' => true]);
        }

        $this->jsonResponse(false, 'Erreur lors de la suppression du hook.');
    }
}