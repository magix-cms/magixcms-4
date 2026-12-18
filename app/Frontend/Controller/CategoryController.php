<?php

declare(strict_types=1);

namespace App\Frontend\Controller;

use App\Frontend\Db\CategoryDb;
use App\Frontend\Db\ProductDb;
use App\Frontend\Db\CompanyDb;
use App\Frontend\Model\CategoryPresenter;
use App\Frontend\Model\ProductPresenter;
use Magepattern\Component\HTTP\Request;
use App\Frontend\Model\SeoHelper;

class CategoryController extends BaseController
{
    public function run(): void
    {
        $id = Request::isGet('id') ? (int)$_GET['id'] : 0;

        if ($id === 0) {
            $this->render404();
        }

        $idLang = (int)($this->currentLang['id_lang'] ?? 1);
        $isoLang = strtolower($this->currentLang['iso_lang'] ?? 'fr');
        $db = new CategoryDb();

        // 1. VÉRIFICATION STRICTE DE L'URL ET REDIRECTION 301
        $rawCategory = $db->getCategoryPage($id, $idLang);

        if (!$rawCategory) {
            $this->render404();
        }

        $urlTool = new \App\Component\Routing\UrlTool();
        $officialUrl = $urlTool->buildUrl([
            'type' => 'category',
            'id'   => $id,
            'url'  => $rawCategory['url_cat'],
            'iso'  => $isoLang
        ]);

        $currentUri = explode('?', $_SERVER['REQUEST_URI'])[0];
        $officialUri = parse_url($officialUrl, PHP_URL_PATH);

        if ($currentUri !== $officialUri) {
            header("HTTP/1.1 301 Moved Permanently");
            header("Location: " . $officialUrl);
            exit;
        }

        // 2. GESTION DU CACHE
        $cacheId = md5($_SERVER['REQUEST_URI']);

        if (!$this->view->isCached('catalog/category.tpl', $cacheId)) {

            $siteUrl = $this->view->getTemplateVars('site_url');
            $companyDb = new CompanyDb();
            $companyInfo = $companyDb->getCompanyInfo() ?: [];

            $siteName = $companyInfo['name'] ?? 'MagixCMS';
            $defaultCategoryTitle = (string)($this->view->getConfigVars('category_default_title') ?: 'Catégorie');

            $seoTitle = !empty($rawCategory['seo_title_cat'])
                ? $rawCategory['seo_title_cat']
                : (!empty($rawCategory['name_cat']) ? $rawCategory['name_cat'] : $defaultCategoryTitle) . ' - ' . $siteName;

            $seoDesc = !empty($rawCategory['seo_desc_cat'])
                ? $rawCategory['seo_desc_cat']
                : ($rawCategory['resume_cat'] ?? '');

            $skinFolder = $this->siteSettings['theme']['value'] ?? 'default';

            // Formatage de la catégorie courante
            $category = CategoryPresenter::format($rawCategory, $this->currentLang, $siteUrl, $companyInfo, $skinFolder);

            // Galerie d'images
            $category['gallery'] = [];
            $images = $db->getCategoryImages($id, $idLang);
            foreach ($images as $imgRow) {
                $category['gallery'][] = CategoryPresenter::format(array_merge($rawCategory, $imgRow), $this->currentLang, $siteUrl, $companyInfo, $skinFolder)['img'];
            }

            // Sous-catégories
            $category['subdata'] = [];
            $rawChildren = $db->getCategoryChildren($id, $idLang);
            if (!empty($rawChildren)) {
                foreach ($rawChildren as $childRow) {
                    $category['subdata'][] = CategoryPresenter::format($childRow, $this->currentLang, $siteUrl, $companyInfo, $skinFolder);
                }
            }

            // Liste des produits (paginée selon product_per_page)
            $category['products'] = [];
            $productDb = new ProductDb();

            $page  = Request::isGet('p') ? max(1, (int)$_GET['p']) : 1;
            $limit = (int)($this->siteSettings['product_per_page']['value'] ?? 12);

            if ($limit > 0) {
                $dbResult = $productDb->getPaginatedProductList($idLang, [
                    'id_cat' => $id,
                    'page'   => $page,
                    'limit'  => $limit
                ]);
                $rawProducts    = $dbResult['items'] ?? [];
                $paginationData = $dbResult['pagination'] ?? [];
            } else {
                $rawProducts = $productDb->getProductList($idLang, [
                    'id_cat'              => $id,
                    'allow_front_filters' => true
                ]);
                $paginationData = [];
            }

            if (!empty($rawProducts)) {
                foreach ($rawProducts as $productRow) {
                    $formattedProduct = ProductPresenter::format($productRow, $this->currentLang, $siteUrl, $companyInfo, $skinFolder, $this->siteSettings);
                    if ($formattedProduct) {
                        $category['products'][] = $formattedProduct;
                    }
                }
            }

            // URL de base pour la pagination Smarty
            $currentUrl = $_SERVER['REQUEST_URI'] ?? '/';
            $currentUrl = preg_replace('/([?&])p=[0-9]+&?/', '$1', $currentUrl);
            $currentUrl = rtrim($currentUrl, '?&');
            $sep = str_contains($currentUrl, '?') ? '&' : '?';
            $pageUrlBase = $currentUrl . $sep . 'p=';

            if ($page > 1) {
                $pageLabel = (string)($this->view->getConfigVars('seo_page_label') ?: 'Page');
                $seoTitle .= ' - ' . $pageLabel . ' ' . $page;
            }

            $jsonLdList = SeoHelper::generateItemListJsonLd($category['products']);

            // GÉNÉRATION DU TABLEAU HREFLANG
            $allLangs = $this->view->getTemplateVars('langs');
            $hreflangUrls = [];

            if ($allLangs && is_array($allLangs)) {
                foreach ($allLangs as $l) {
                    $lId = (int)$l['id_lang'];
                    $lIso = strtolower($l['iso_lang']);

                    $translatedCat = $db->getCategoryPage($id, $lId);

                    if ($translatedCat && !empty($translatedCat['url_cat'])) {
                        $hreflangUrls[$lId] = $urlTool->buildUrl([
                            'type' => 'category',
                            'id'   => $id,
                            'url'  => $translatedCat['url_cat'],
                            'iso'  => $lIso
                        ]);

                        if (isset($l['is_default']) && $l['is_default'] == 1) {
                            $this->view->assign('x_default_url', $hreflangUrls[$lId]);
                        }
                    }
                }
            }

            // Pousser l'URL officielle dans la balise canonique du layout
            $this->view->assign('canonical_url', $officialUrl);

            $this->view->assign([
                'category'      => $category,
                'pagination'    => $paginationData,
                'page_url_base' => $pageUrlBase,
                'json_ld'       => $jsonLdList,
                'hreflang'      => $hreflangUrls,
                'seo_title'     => $seoTitle,
                'seo_desc'      => $seoDesc
            ]);
        }

        $this->view->display('catalog/category.tpl', $cacheId);
    }
}