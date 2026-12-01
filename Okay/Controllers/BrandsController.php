<?php


namespace Okay\Controllers;


use Okay\Core\Router;
use Okay\Core\Routes\RouteFactory;
use Okay\Helpers\BrandsHelper;
use Okay\Helpers\CatalogHelper;
use Okay\Helpers\FilterHelper;
use Okay\Helpers\MetadataHelpers\AllBrandsMetadataHelper;

class BrandsController extends AbstractController
{
    /*Відображення сторінки всіх брендів*/
    public function render(
        BrandsHelper            $brandsHelper,
        FilterHelper            $filterHelper,
        AllBrandsMetadataHelper $allBrandsMetadataHelper,
        RouteFactory            $routeFactory,
        CatalogHelper           $catalogHelper,
                                $filtersUrl = ''
    ) {
        $allBrandsRouteParams = $routeFactory->create('brands')->generateRouteParams();
        $this->design->assign('url', $allBrandsRouteParams->getSlug(), true);
        $this->design->assign('filtersUrl', !empty($filtersUrl) ? $filtersUrl : '');
        $this->design->assign('filtersUrl', !empty($filtersUrl) ? $filtersUrl : '', true);
        $this->design->assign('ajax_filter_route', 'brands_features', true);

        $catalogFeatures = $brandsHelper->getCatalogFeatures();

        $filterHelper->setFiltersUrl($filtersUrl);
        $filterHelper->setFeatures($catalogFeatures);
        $filterHelper->setFeaturesValuesFilter(['brand' => true]);

        $page = $brandsHelper->getBrandsPage();
        $this->design->assign('page',$page);

        if (($productsFilter = $brandsHelper->getProductsFilter(null, $filtersUrl)) === null) {
            return false;
        }

        if (($currentPage = $filterHelper->getCurrentPage($filtersUrl)) === false) {
            return false;
        }

        $filterHelper->changeLangUrls($filtersUrl);

        $metaArray = $filterHelper->getMetaArray($filtersUrl);

        // Якщо в рядку є параметри, яких не має бути у фільтрі, або параметри з іншої категорії, кидаємо 404
        if (!empty($metaArray['features_values'])
            && array_intersect_key($metaArray['features_values'], $catalogFeatures) !== $metaArray['features_values']
        ) {
            return false;
        }

        $isFilterPage = $brandsHelper->isFilterPage($productsFilter);
        $this->design->assign('is_filter_page', $isFilterPage);

        if (!$this->settings->get('deferred_load_features') || $this->request->get('ajax','boolean')) {
            $brandsHelper->assignBrandsFilterProcedure(
                $productsFilter,
                $catalogFeatures
            );
        } else {
            // якщо ввімкнено відкладене завантаження фільтрів, встановимо окремо можливі значення властивостей
            $catalogFeatures = $catalogHelper->setDeferredAvailableFeatures($productsFilter, $catalogFeatures);
        }

        $brandsFilter = $brandsHelper->getBrandsFilter($productsFilter);

        if (!$brandsHelper->paginateBrands(
            $this->settings->get('products_num'),
            $currentPage,
            $brandsFilter,
            $this->design
        )) {
            return false;
        }

        $brands = $brandsHelper->getList(
            $brandsFilter,
            $brandsHelper->getCurrentSort()
        );

        $this->design->assign('brands', $brands);

        if ($this->request->get('ajax','boolean')) {
            $this->design->assign('ajax', 1);
            $result = $brandsHelper->getBrandsAjaxFilterData();
            $this->response->setContent(json_encode($result), RESPONSE_JSON);
            return true;
        }

        $this->design->assign('canonical', Router::generateUrl('brands', [], true));

        if ($isFilterPage) {
            $this->design->assign('noindex_nofollow', true);
        }

        $allBrandsMetadataHelper->setUp(
            $productsFilter['keyword'] ?? null
        );

        $this->setMetadataHelper($allBrandsMetadataHelper);

        $this->response->setContent('brands.tpl');
    }

    public function getFilter(
        FilterHelper $filterHelper,
        BrandsHelper $brandsHelper,
                     $filtersUrl = ''
    ) {
        // Якщо лінива відкладене завантаження фільтра вимкнено, цей метод має давати 404
        if (!$this->settings->get('deferred_load_features')) {
            return false;
        }

        $catalogFeatures = $brandsHelper->getCatalogFeatures();

        $filterHelper->setFiltersUrl($filtersUrl);
        $filterHelper->setFeatures($catalogFeatures);
        $filterHelper->setFeaturesValuesFilter(['brand' => true]);

        if (($productsFilter = $brandsHelper->getProductsFilter(null, $filtersUrl)) === null) {
            return false;
        }

        $this->design->assign('is_filter_page', $brandsHelper->isFilterPage($productsFilter));

        $brandsHelper->assignBrandsFilterProcedure(
            $productsFilter,
            $catalogFeatures
        );

        $this->design->assign('furlRoute', 'brands');

        $response = [
            'features' => $this->design->fetch('features.tpl', true),
            'selected_features' => $this->design->fetch('selected_features.tpl', true),
        ];

        $this->response->setContent(json_encode($response), RESPONSE_JSON);
    }
}
