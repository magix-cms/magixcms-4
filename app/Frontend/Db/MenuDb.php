<?php

declare(strict_types=1);

namespace App\Frontend\Db;

use Magepattern\Component\Database\QueryBuilder;
use App\Component\Routing\UrlTool;

class MenuDb extends BaseDb
{
    public function debugQuery(QueryBuilder $qb): void
    {
        echo "<div style='background:#f8f9fa; border:1px solid #ddd; padding:15px; margin:10px 0; font-family:monospace; font-size:12px;'>";
        echo "<strong style='color:#d63384;'>[DEBUG QUERYBUILDER]</strong><br><br>";

        if (method_exists($qb, 'getSQL')) {
            echo "<strong>SQL :</strong> " . $qb->getSQL() . "<br>";
        } elseif (method_exists($qb, 'getQuery')) {
            echo "<strong>SQL :</strong> " . $qb->getQuery() . "<br>";
        } else {
            echo "<strong>Structure de l'objet :</strong><pre>";
            print_r($qb);
            echo "</pre>";
        }
        echo "</div>";
    }
    /**
     * Récupère tous les liens du menu (actifs uniquement) pour une langue donnée.
     * Construit et retourne un arbre hiérarchique prêt pour Smarty.
     */
    public function getFrontendTree(int $idLang, string $isoLang = 'fr'): array
    {
        $qb = new QueryBuilder();
        $urlTool = new \App\Component\Routing\UrlTool();

        $selectCols = [
            'm.id_link',
            'm.id_parent',
            'm.mode_link',
            'm.type_link',
            'm.id_page',
            'mc.name_link',
            'mc.title_link',
            'mc.url_link as manual_url',
            'cms_c.url_pages as cms_url',
            'ab_c.url_about as about_url',
            'cat_c.url_cat as category_url'
        ];

        // 🛡️ FIX #68 : On ajoute la condition de publication (published_... = 1)
        // directement dans les jointures. Ainsi, les pages/catégories non publiées
        // ne renverront pas d'URL (fuite stoppée) et seront filtrées par PHP.
        $qb->select(implode(', ', $selectCols))
            ->from('mc_menu', 'm')
            ->leftJoin('mc_menu_content', 'mc', 'm.id_link = mc.id_link AND mc.id_lang = ' . $idLang)
            ->leftJoin('mc_cms_page_content', 'cms_c', "m.type_link = 'pages' AND m.id_page = cms_c.id_pages AND cms_c.id_lang = {$idLang} AND cms_c.published_pages = 1")
            ->leftJoin('mc_about_content', 'ab_c', "m.type_link = 'about_page' AND m.id_page = ab_c.id_about AND ab_c.id_lang = {$idLang} AND ab_c.published_about = 1")
            ->leftJoin('mc_catalog_cat_content', 'cat_c', "m.type_link = 'category' AND m.id_page = cat_c.id_cat AND cat_c.id_lang = {$idLang} AND cat_c.published_cat = 1")
            ->orderBy('m.id_parent', 'ASC')
            ->orderBy('m.order_link', 'ASC')
            ->orderBy('m.id_link', 'ASC');

        $elements = $this->executeAll($qb) ?: [];
        $filteredElements = [];
        $isCalendarEnabled = null;

        // 3. Traitement dynamique des URLs ET Filtrage
        foreach ($elements as $el) {
            $type = $el['type_link'] ?? '';
            $idPage = (int)($el['id_page'] ?? 0);

            // Masque le lien Agenda si l'option a été désactivée dans les paramètres
            if ($type === 'calendar') {
                if ($isCalendarEnabled === null) {
                    $qbCal = new QueryBuilder();
                    $qbCal->select('value')
                        ->from('mc_setting')
                        ->where('name = :name', ['name' => 'calendar_enabled']);
                    $calSetting = $this->executeRow($qbCal);
                    $isCalendarEnabled = (($calSetting['value'] ?? '0') === '1');
                }
                if (!$isCalendarEnabled) {
                    continue;
                }
            }

            // Si la cible est une page mais qu'elle n'a pas d'URL (non traduite ou non publiée), on ignore ce lien
            if ($type === 'pages' && empty($el['cms_url'])) continue;
            if ($type === 'about_page' && empty($el['about_url'])) continue;
            if ($type === 'category' && empty($el['category_url'])) continue;

            // On ignore aussi si le nom du lien est complètement vide
            if (empty($el['name_link'])) continue;

            // Si URL manuelle prioritaire
            if (!empty($el['manual_url'])) {
                $el['url_link'] = $el['manual_url'];
                $filteredElements[] = $el;
                continue;
            }

            $dataUrl = [
                'iso' => $isoLang,
                'id'  => $idPage
            ];

            // Construction de l'URL dynamique
            if ($type === 'pages') {
                $dataUrl['type'] = 'pages';
                $dataUrl['url']  = $el['cms_url'];
                $el['url_link']  = $urlTool->buildUrl($dataUrl);

            } elseif ($type === 'about_page') {
                $dataUrl['type'] = 'about';
                $dataUrl['url']  = $el['about_url'];
                $el['url_link']  = $urlTool->buildUrl($dataUrl);

            } elseif ($type === 'category') {
                $dataUrl['type'] = 'category';
                $dataUrl['url']  = $el['category_url'];
                $el['url_link']  = $urlTool->buildUrl($dataUrl);

            } elseif ($type === 'catalog') {
                $dataUrl['type'] = 'catalog';
                $el['url_link']  = $urlTool->buildUrl($dataUrl);

            } elseif ($type === 'news') {
                $dataUrl['type'] = 'news';
                $el['url_link']  = $urlTool->buildUrl($dataUrl);

            } elseif ($type === 'calendar') {
                $dataUrl['type'] = 'calendar';
                $el['url_link']  = $urlTool->buildUrl($dataUrl);

            } elseif ($type === 'home') {
                $dataUrl['type'] = 'home';
                $el['url_link']  = '/';

            } else {
                $el['url_link'] = '#';
            }

            $filteredElements[] = $el;
        }

        // On construit l'arbre uniquement avec les liens qui ont survécu au filtre
        return $this->buildGenericTree($filteredElements, 'id_link');
    }

    public function getSubPages(int $idParentPage, int $idLang): array
    {
        $qb = new QueryBuilder();

        $qb->select('p.id_pages, p.id_parent, c.name_pages AS name_link, c.name_pages AS title_link, c.url_pages AS url_link')
            ->from('mc_cms_page', 'p')
            ->join('mc_cms_page_content', 'c', 'p.id_pages = c.id_pages AND c.id_lang = ' . $idLang)
            ->where('p.id_parent = ' . $idParentPage)
            ->where('c.published_pages = 1')
            ->orderBy('p.order_pages', 'ASC')
            ->orderBy('p.id_pages', 'ASC');
            //->orderBy('p.id_parent, p.id_pages');

        $elements = $this->executeAll($qb) ?: [];
        return $this->buildGenericTree($elements, 'id_pages');
    }

    public function getSubAbout(int $idParentAbout, int $idLang): array
    {
        $qb = new QueryBuilder();

        $qb->select('a.id_about, a.id_parent, c.name_about AS name_link, c.name_about AS title_link, c.url_about')
            ->from('mc_about', 'a')
            //  INNER JOIN : Filtre les enfants non traduits
            ->join('mc_about_content', 'c', 'a.id_about = c.id_about AND c.id_lang = ' . (int)$idLang)
            ->where('a.id_parent = ' . (int)$idParentAbout)
            ->where('c.published_about = 1')
            ->orderBy('a.id_parent', 'ASC')
            ->orderBy('a.order_about', 'ASC')
            ->orderBy('a.id_about', 'ASC');

        $elements = $this->executeAll($qb) ?: [];
        return $this->buildGenericTree($elements, 'id_about');
    }

    public function getSubCategories(int $idParentCat, int $idLang): array
    {
        $qb = new QueryBuilder();

        $qb->select('c.id_cat, c.id_parent, cc.name_cat AS name_link, cc.name_cat AS title_link, cc.url_cat')
            ->from('mc_catalog_cat', 'c')
            //  INNER JOIN : Filtre les enfants non traduits
            ->join('mc_catalog_cat_content', 'cc', 'c.id_cat = cc.id_cat AND cc.id_lang = ' . (int)$idLang)
            ->where('c.id_parent = ' . (int)$idParentCat)
            ->where('cc.published_cat = 1')
            ->orderBy('c.id_parent', 'ASC')
            ->orderBy('c.order_cat', 'ASC')
            ->orderBy('c.id_cat', 'ASC');

        $elements = $this->executeAll($qb) ?: [];
        return $this->buildGenericTree($elements, 'id_cat');
    }
    /**
     * Transforme un tableau plat en un tableau multidimensionnel (Arbre).
     * Les enfants sont placés dans une clé 'subdata' et les éléments de premier niveau dans 'root'.
     */
    private function buildGenericTree(array $elements, string $idKey): array
    {
        if (empty($elements)) return [];

        $indexed = [];
        $root = [];

        foreach ($elements as $el) {
            $id = (int)($el[$idKey] ?? 0);
            $el['subdata'] = [];
            $indexed[$id] = $el;
        }

        foreach ($indexed as $id => &$node) {
            $parentId = (int)($node['id_parent'] ?? 0);

            // Si un parent n'est pas dans le dataset (ou vaut 0), l'item est ré-attaché au root
            if ($parentId === 0 || !isset($indexed[$parentId])) {
                $root[] = &$node;
            } else {
                $indexed[$parentId]['subdata'][] = &$node;
            }
        }

        return $root;
    }
}