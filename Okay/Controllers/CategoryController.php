<?php

namespace Okay\Controllers;

use Okay\Core\Router;
use Okay\Core\Routes\RouteFactory;
use Okay\Entities\ProductsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Helpers\BrandFeatureLandingsHelper;
use Okay\Helpers\CanonicalHelper;
use Okay\Helpers\CatalogHelper;
use Okay\Helpers\CategoriesHelper;
use Okay\Helpers\FilterHelper;
use Okay\Helpers\MetadataHelpers\CategoryMetadataHelper;
use Okay\Helpers\MetaRobotsHelper;
use Okay\Helpers\ProductsHelper;

class CategoryController extends AbstractController
{
    public function render(
        CategoriesEntity       $categoriesEntity,
        CatalogHelper          $catalogHelper,
        ProductsHelper         $productsHelper,
        FilterHelper           $filterHelper,
        ProductsEntity         $productsEntity,
        CategoryMetadataHelper $categoryMetadataHelper,
        CanonicalHelper        $canonicalHelper,
        MetaRobotsHelper       $metaRobotsHelper,
        RouteFactory           $routeFactory,
        CategoriesHelper       $categoriesHelper,
        BrandFeatureLandingsHelper $brandFeatureLandingsHelper,
                               $url,
                               $filtersUrl = ''
    ) {
        $categoryRoute = $routeFactory->create('category');
        $this->design->assign('url', $categoryRoute->generateSlugUrl($url), true);
        $this->design->assign('filtersUrl', !empty($filtersUrl) ? $filtersUrl : '', true);
        $this->design->assign('ajax_filter_route', 'category_features', true);

        $category = $categoriesEntity->get((string)$url);

        if (empty($category) || (!$category->visible && !\Okay\Core\Security\SessionNames::isAdmin())) {
            return false;
        }

        //метод можна розширювати і скасувати подальшу логіку роботи контролера
        if (($setCategory = $categoriesHelper->setCatalogCategory($category)) !== null) {
            return $setCategory;
        }

        $catalogFeatures = $categoriesHelper->getCatalogFeatures($category);

        $filterHelper->setFiltersUrl($filtersUrl);
        $filterHelper->setFeatures($catalogFeatures);
        $filterHelper->setFeaturesValuesFilter(['category_id' => $category->children]);

        if (($productsFilter = $categoriesHelper->getProductsFilter($category, $filtersUrl)) === null) {
            return false;
        }
        
        if (($currentPage = $filterHelper->getCurrentPage($filtersUrl)) === false) {
            return false;
        }

        $filterHelper->generateCacheKey("category-{$category->id}");

        $filterHelper->changeLangUrls($filtersUrl);

        $productsSort = $catalogHelper->getProductsSort($filtersUrl);

        //  додаємо зміст в описі категорії блогу
        if ($category->show_table_content && !empty($category->description)) {
            $result = $categoriesHelper->getTableOfContent($category->description);
            $category->description = $result[0];

            // Виводимо зміст лише якщо там більше трьох пунктів
            if (count($result[1]) >= 2) {
                $this->design->assign('table_of_content', $result[1]);
            }
        }

        $this->design->assign('category', $category);
        $this->design->assign('sort', $productsSort);

        $catalogBrands = $filterHelper->getBrands($filterHelper->getCategoryBrandsFilter($category->children));
         
        $metaArray = $filterHelper->getMetaArray($filtersUrl);

        // Якщо в рядку є параметри, яких не має бути у фільтрі, або параметри з іншої категорії, кидаємо 404
        if (!empty($metaArray['features_values'])
            && array_intersect_key($metaArray['features_values'], $catalogFeatures) !== $metaArray['features_values']
            || !empty($metaArray['brand'])
            && array_intersect_key($metaArray['brand'], $catalogBrands) !== $metaArray['brand']
        ) {
            return false;
        }

        $isFilterPage = $categoriesHelper->isFilterPage($productsFilter);
        $this->design->assign('is_filter_page', $isFilterPage);

        if (!$this->settings->get('deferred_load_features') || $this->request->get('ajax','boolean')) {
            $categoriesHelper->assignFilterProcedure(
                $productsFilter,
                $catalogFeatures,
                $category
            );
        } else {
            // якщо ввімкнено відкладене завантаження фільтрів, встановимо окремо можливі значення властивостей
            $catalogFeatures = $catalogHelper->setDeferredAvailableFeatures($productsFilter, $catalogFeatures);
        }

        // Той самий фільтр, що бере assignFilterProcedure() для діапазону цін: до розширень і пагінації.
        $priceRangeFilter = $productsFilter;
        unset($priceRangeFilter['price']);

        $productsFilter = $filterHelper->getCategoryProductsFilter($productsFilter);

        if (!$catalogHelper->paginate(
            $this->settings->get('products_num'),
            $currentPage,
            $productsFilter,
            $this->design
        )) {
            return false;
        }

        // Товари
        $products = $productsHelper->getList($productsFilter, $productsSort);
        $products = $productsHelper->attachDescriptionByTemplate($products);
        $this->design->assign('products', $products);
        
        if ($this->request->get('ajax','boolean')) {
            $this->design->assign('ajax', 1);
            $result = $catalogHelper->getAjaxFilterData();
            $this->response->setContent(json_encode($result), RESPONSE_JSON);
            return true;
        }

        //lastModify
        $lastModify = $productsEntity->cols(['last_modify'])
            ->order('last_modify_desc')
            ->find([
                'category_id' => $productsFilter['category_id'],
                'limit' => 1,
            ]);
        $lastModify[] = $category->last_modify;
        if ($this->page) {
            $lastModify[] = $this->page->last_modify;
        }
        $this->response->setHeaderLastModify(max($lastModify));
        //lastModify END

        $landingRobots = null;
        if (isset($productsFilter['keyword'])) {
            $this->design->assign('noindex_nofollow', true);
        } else {
            if ($brandFeatureLandingsHelper->isLanding($category, $catalogFeatures, $productsFilter)) {
                $landingRobots = $metaRobotsHelper->getBrandFeatureLandingRobots($currentPage);
            }

            switch ($landingRobots ?? $metaRobotsHelper->getCatalogRobots(
                $currentPage,
                $productsFilter['other_filter'] ?? [],
                $metaArray['features_values'] ?? [],
                $productsFilter['brand_id'] ?? [],
                (int)$this->design->getVar('total_products_num'))
            ) {
                case ROBOTS_NOINDEX_FOLLOW:
                    $this->design->assign('noindex_follow', true);
                    break;
                case ROBOTS_NOINDEX_NOFOLLOW:
                    $this->design->assign('noindex_nofollow', true);
                    break;
            }
        }

        if (!empty($metaArray['features_values'])) {
            $canonicalFeaturesValues = array_combine(
                array_map(fn($featureId) => $catalogFeatures[$featureId]->url, array_keys($metaArray['features_values'])),
                $metaArray['features_values']
            );
        } else {
            $canonicalFeaturesValues = [];
        }

        if ($landingRobots !== null) {
            $canonicalData = $canonicalHelper->getBrandFeatureLandingCanonicalData(
                $currentPage,
                $canonicalFeaturesValues,
                $productsFilter['brand_id']
            );
        } else {
            $canonicalData = $canonicalHelper->getCatalogCanonicalData(
                $currentPage,
                $productsFilter['other_filter'] ?? [],
                $canonicalFeaturesValues,
                $productsFilter['brand_id'] ?? []
            );
        }

        if ($canonicalData) {
            $canonical = Router::generateUrl('category', ['url' => $category->url], true);
            $canonical = $canonicalHelper->appendFilterUrl($canonical, $filterHelper->filterChpuUrl($canonicalData));
            
            $this->design->assign('canonical', $canonical);
        }
        
        $relPrevNext = $this->design->fetch('products_rel_prev_next.tpl');
        $this->design->assign('rel_prev_next', $relPrevNext);

        $categoryMetadataHelper->setUp(
            $category,
            $isFilterPage,
            $this->design->getVar('is_all_pages'),
            $this->design->getVar('current_page_num'),
            $productsFilter['features'] ?? [],
            $metaArray,
            $productsFilter['keyword'] ?? null,
            $landingRobots,
            $priceRangeFilter
        );
        $this->setMetadataHelper($categoryMetadataHelper);

        // Тема без блоку посилань змінну не читає; без позначених властивостей її немає зовсім.
        if ($brandFeatureLandingsLinks = $brandFeatureLandingsHelper->getCategoryLinks($category, $catalogFeatures, $productsFilter)) {
            $this->design->assign('brand_feature_landings', $brandFeatureLandingsLinks);
        }

        $this->response->setContent('products.tpl');
    }

    public function getFilter(
        CategoriesEntity $categoriesEntity,
        FilterHelper     $filterHelper,
        CategoriesHelper $categoriesHelper,
                         $url,
                         $filtersUrl = ''
    ) {

        // Якщо лінива відкладене завантаження фільтра вимкнено, цей метод має давати 404
        if (!$this->settings->get('deferred_load_features')) {
            return false;
        }

        $isFilterPage = false;
        $filter['visible'] = 1;

        $filterHelper->setFiltersUrl($filtersUrl);

        $category = $categoriesEntity->get((string)$url);

        if (empty($category) || (!$category->visible && !\Okay\Core\Security\SessionNames::isAdmin())) {
            return false;
        }

        $catalogFeatures = $categoriesHelper->getCatalogFeatures($category);

        $filterHelper->setFiltersUrl($filtersUrl);
        $filterHelper->setFeatures($catalogFeatures);
        $filterHelper->setFeaturesValuesFilter(['category_id' => $category->children]);

        if (($productsFilter = $categoriesHelper->getProductsFilter($category, $filtersUrl)) === null) {
            return false;
        }

        $this->design->assign('is_filter_page', $categoriesHelper->isFilterPage($productsFilter));

        $categoriesHelper->assignFilterProcedure(
            $productsFilter,
            $catalogFeatures,
            $category
        );

        $this->design->assign('furlRoute', 'category');
        $this->design->assign('category', $category);

        $response = [
            'features' => $this->design->fetch('features.tpl', true),
            'selected_features' => $this->design->fetch('selected_features.tpl', true),
        ];

        $this->response->setContent(json_encode($response), RESPONSE_JSON);
    }
}