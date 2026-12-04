<?php


namespace Okay\Helpers;


use Okay\Core\FrontTranslations;
use Okay\Core\Money as MoneyCore;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Request;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;
use Okay\Entities\TranslationsEntity;
use Okay\Entities\ProductsEntity;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Entities\FeaturesEntity;

class CatalogHelper
{
    /** @var MoneyCore */
    private $money;

    /** @var Settings */
    private $settings;

    /** @var Request */
    private $request;

    /** @var FilterHelper */
    private $filterHelper;

    /** @var MetaRobotsHelper */
    private $metaRobotsHelper;

    /** @var Design */
    private $design;


    /** @var FeaturesEntity */
    private $featuresEntity;

    /** @var ProductsEntity */
    private $productsEntity;


    /** @var string[] */
    private $otherFilters = [
        'discounted',
        'featured',
    ];

    public function __construct(
        EntityFactory    $entityFactory,
        MoneyCore        $money,
        Settings         $settings,
        Request          $request,
        FilterHelper     $filterHelper,
        MetaRobotsHelper $metaRobotsHelper,
        Design           $design
    )
    {
        $this->money            = $money;
        $this->settings         = $settings;
        $this->request          = $request;
        $this->filterHelper     = $filterHelper;
        $this->metaRobotsHelper = $metaRobotsHelper;
        $this->design           = $design;

        $this->featuresEntity = $entityFactory->get(FeaturesEntity::class);
        $this->productsEntity = $entityFactory->get(ProductsEntity::class);
    }

    public function assignCatalogDataProcedure(
        array  $productsFilter,
        array  $catalogFeatures,
        array  $catalogCategories = [],
        ?array $catalogBrands = null,
        ?int   $featuresLimit = null
    ): void {
        if ($catalogBrands === null) {
            $brandsFilter = $this->filterHelper->prepareFilterGetBrands($productsFilter);
            $catalogBrands = $this->filterHelper->getBrands($brandsFilter);
        }

        $otherFiltersFilter = $this->getOtherFiltersFilter($productsFilter);

        if (!empty($catalogFeatures)) {
            /**
             * Отримуємо значення властивостей для каталогу, щоб на сторінках фільтрів прибрати фільтри
             * у яких спочатку був лише один варіант вибору
             */
            $baseFeaturesValues = $this->getBaseFeaturesValues(null, $this->settings->get('missing_products'));

            $catalogFeatures = $this->addSelectedFeaturesValues($productsFilter, $catalogFeatures);

            // Дістаємо значення властивостей поточної категорії
            $featuresValuesFilter = $this->filterHelper->prepareFilterGetFeaturesValues($productsFilter, null, $this->settings->get('missing_products'));
            foreach ($this->filterHelper->getFeaturesValues($featuresValuesFilter) as $featureValue) {
                if (isset($catalogFeatures[$featureValue->feature_id])) {
                    $this->filterHelper->setFeatureValue($featureValue);
                    $catalogFeatures[$featureValue->feature_id]->features_values[$featureValue->id] = $featureValue;
                }
            }

            $unusedFeatures = 0;
            foreach ($catalogFeatures as $i => $feature) {
                // Якщо хоч одне значення властивості вибрано, його прибирати не можна
                if (empty($productsFilter['features'][$feature->id])) {
                    // На сторінці фільтра прибираємо властивості, у яких взагалі немає значень (відфільтрувалися)
                    // або вони спочатку мали лише один варіант вибору
                    if (
                        // Обмеження рахуємо лише додатне: викликачі беруть його з
                        // features_max_count_products, а порожнє поле в адмінці дає 0 —
                        // це «без обмеження», не «жодного фільтра».
                        ($featuresLimit > 0 && $unusedFeatures >= $featuresLimit)
                        || !isset($baseFeaturesValues[$feature->id])
                        || ($this->settings->get('hide_single_filters')
                            && ((count($baseFeaturesValues[$feature->id]) <= 1)
                                || !isset($feature->features_values)
                                || count($feature->features_values) <= 1))
                    ) {
                        unset($catalogFeatures[$i]);
                    } else {
                        $unusedFeatures++;
                    }
                }
            }
            $catalogFeatures = $this->removeFeaturesWithoutValues($productsFilter, $catalogFeatures);
        }

        $rangeFilter = $productsFilter;
        unset($rangeFilter['price']);

        $catalogPrices = $this->productsEntity->getPriceRange($rangeFilter);

        // Встановимо можливі значення властивостей
        $this->metaRobotsHelper->setAvailableFeatures($catalogFeatures);

        $this->design->assign('catalog_categories', $catalogCategories);
        $this->design->assign('catalog_brands', $catalogBrands);
        $this->design->assign('catalog_other_filters', $this->getOtherFilters($otherFiltersFilter));
        $this->design->assign('catalog_features', $catalogFeatures);
        $this->design->assign('catalog_prices', $catalogPrices);

        $this->design->assign('selected_catalog_features', $productsFilter['features'] ?? []);
        $this->design->assign('selected_catalog_brands_ids', $productsFilter['brand_id'] ?? []);
        $this->design->assign('selected_catalog_other_filters', $productsFilter['other_filter'] ?? []);
        $this->design->assign('selected_catalog_prices', $productsFilter['price'] ?? []);

        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
    
    public function getOtherFiltersFilter(array $filter)
    {

        if (!empty($filter['price']) && $filter['price']['min'] != '' && $filter['price']['max'] != '') {
            if (isset($filter['price']['min'])) {
                $filter['price']['min'] = round($this->money->convert($filter['price']['min'], null, false));
            }

            if (isset($filter['price']['max'])) {
                $filter['price']['max'] = round($this->money->convert($filter['price']['max'], null, false));
            }
        }
        
        return ExtenderFacade::execute(__METHOD__, $filter, func_get_args());
    }
    
    public function getOtherFilters(array $filter)
    {
        $SL = ServiceLocator::getInstance();
        /** @var FrontTranslations $translations */
        $translations = $SL->getService(FrontTranslations::class);

        $otherFilters = [];
        foreach ($this->otherFilters as $f) {
            $label = 'features_filter_'.$f;
            $item = (object)[
                'url' => $f,
                'name' => $translations->{$label},
                'translation' => $label,
            ];
            if (empty($filter['other_filter']) || !in_array($f, $filter['other_filter'])) {
                $tmFilter = $filter;
                $tmFilter['other_filter'] = [$f];
                $cnt = $this->productsEntity->count($tmFilter);
                if ($cnt > 0) {
                    $otherFilters[] = $item;
                }
            } else {
                $otherFilters[] = $item;
            }
        }

        return ExtenderFacade::execute(__METHOD__, $otherFilters, func_get_args());
    }

    /**
     * Метод повертає дані для Ajax відповіді при фільтрації
     *
     * @return object
     */
    public function getAjaxFilterData()
    {
        $result = new \stdClass;
        $result->products_content = $this->design->fetch('products_content.tpl');
        $result->products_pagination = $this->design->fetch('chpu_pagination.tpl');
        $result->products_sort = $this->design->fetch('products_sort.tpl');
        $result->features = $this->design->fetch('features.tpl');
        $result->selected_features = $this->design->fetch('selected_features.tpl');
        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }
    
    public function paginate($itemsPerPage, $currentPage, array &$filter, Design $design)
    {
        if ($this->settings->get('missing_products') === MISSING_PRODUCTS_HIDE) {
            $filter['in_stock'] = true;
        }
        
        // Обчислюємо кількість сторінок
        $productsCount = $this->productsEntity->count($filter);

        // Показати всі сторінки одразу
        $maxAllPages = okay_page_all_max_items($this->settings->get('catalog_page_all_max_items'));

        // Шаблон бере готове рішення, а не повторює цю логіку: порівняння
        // рядка з нулем у Smarty дало б інший результат, і кнопка «всі»
        // показувалась би там, де page-all уже вимкнено.
        $design->assign('page_all_enabled', $maxAllPages > PAGE_ALL_OFF);

        $allPages = false;
        if ($currentPage == 'all' && $maxAllPages > PAGE_ALL_OFF) {
            $allPages = true;
            $itemsPerPage = min($productsCount, $maxAllPages);
        }

        // Якщо не задана, то дорівнює 1
        $currentPage = max(1, (int)$currentPage);
        $design->assign('current_page_num', $currentPage);
        $design->assign('is_all_pages', $allPages);
        
        $pagesNum = !empty($itemsPerPage) ? ceil($productsCount/$itemsPerPage) : 0;

        // page-all для шаблону — одна сторінка: посилання пагінації рахуються
        // по $itemsPerPage з налаштувань, тож віджет показав би менше сторінок,
        // ніж лістинг має насправді.
        if ($allPages && $pagesNum > 1) {
            $pagesNum = 1;
        }
        $design->assign('total_pages_num', $pagesNum);
        $design->assign('total_products_num', $productsCount);

        $filter['page'] = $currentPage;
        $filter['limit'] = $itemsPerPage;

        $result = true;
        if ($allPages === false && $currentPage > 1 && $currentPage > $pagesNum) {
            $result = false;
        }

        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }

    /**
     * Значення свойств, вибрані у фільтрі, без жодного звуження.
     *
     * Порожній масив id у фільтр не потрапляє: Entity відкидає таку умову цілком
     * і вибрала б усю таблицю.
     *
     * @param array<string, mixed> $productsFilter
     * @return object[]
     */
    public function getSelectedFeaturesValues(array $productsFilter): array
    {
        $valuesIds = [];
        foreach ($productsFilter['features'] ?? [] as $values) {
            foreach (array_keys((array) $values) as $valueId) {
                $valuesIds[] = (int) $valueId;
            }
        }

        $selected = [];
        if (!empty($valuesIds)) {
            $selected = $this->filterHelper->getFeaturesValues(['id' => $valuesIds]);
        }

        return ExtenderFacade::execute(__METHOD__, $selected, func_get_args());
    }

    /**
     * Можливі значення свойств для MetaRobotsHelper, коли сам блок фільтра
     * завантажується окремим ajax-запитом (deferred_load_features). Метатеги
     * сторінки фільтра рахуються вже зараз, і без цього набору
     * getCatalogRobots() кидає виняток на власному посиланні фільтра.
     *
     * Спільне для категорії, бренду, усіх товарів і сторінки брендів.
     *
     * @param array<string, mixed> $productsFilter
     * @param array<int, object> $catalogFeatures свойства каталогу за id
     * @return array<int, object> ті самі свойства без тих, що лишились без значень
     */
    public function setDeferredAvailableFeatures(array $productsFilter, array $catalogFeatures): array
    {
        $baseFeaturesValues = $this->getBaseFeaturesValues(null, $this->settings->get('missing_products'));
        foreach ($baseFeaturesValues as $values) {
            foreach ($values as $value) {
                if (isset($catalogFeatures[$value->feature_id])) {
                    $catalogFeatures[$value->feature_id]->features_values[$value->id] = $value;
                }
            }
        }

        $catalogFeatures = $this->addSelectedFeaturesValues($productsFilter, $catalogFeatures);
        $catalogFeatures = $this->removeFeaturesWithoutValues($productsFilter, $catalogFeatures);

        $this->metaRobotsHelper->setAvailableFeatures($catalogFeatures);

        return ExtenderFacade::execute(__METHOD__, $catalogFeatures, func_get_args());
    }

    /**
     * Вибрані значення окремою вибіркою по id, а не з базових: ті при
     * missing_products=hide уже звужені по in_stock. Без вибраного значення
     * MetaRobotsHelper кидає «Wrong feature value» — 500 на власному посиланні.
     *
     * @param array<string, mixed> $productsFilter
     * @param array<int, object> $catalogFeatures
     * @return array<int, object>
     */
    private function addSelectedFeaturesValues(array $productsFilter, array $catalogFeatures): array
    {
        foreach ($this->getSelectedFeaturesValues($productsFilter) as $value) {
            if (isset($catalogFeatures[$value->feature_id])) {
                $catalogFeatures[$value->feature_id]->features_values[$value->id] = $value;
            }
        }

        return $catalogFeatures;
    }

    /**
     * Свойство з вибраним значенням прибирати не можна: MetaRobotsHelper дістав
     * би набір, який суперечить URL, і кинув би «Wrong feature id».
     *
     * @param array<string, mixed> $productsFilter
     * @param array<int, object> $catalogFeatures
     * @return array<int, object>
     */
    private function removeFeaturesWithoutValues(array $productsFilter, array $catalogFeatures): array
    {
        foreach ($catalogFeatures as $k => $feature) {
            if (!empty($productsFilter['features'][$feature->id])) {
                continue;
            }

            if (!property_exists($feature, 'features_values') || empty($feature->features_values)) {
                unset($catalogFeatures[$k]);
            }
        }

        return $catalogFeatures;
    }

    /**
     * Метод повертає базові значення властивостей (без урахування фільтрації)
     * Використовується на сторінці фільтра, і потрібно, щоб визначити у фільтра один варіант значення (який потрібно сховати)
     * або спочатку було багато значень, тоді такий фільтр залишається
     */
    public function getBaseFeaturesValues(?array $filter = null, ?string $missingProducts = null): array
    {
        $filter ??= $this->filterHelper->getFeaturesValuesFilter();

        // Якщо ховаємо з каталогу товари не в наявності, значить і у фільтрі їхні значення теж не будуть потрібні
        if ($missingProducts === MISSING_PRODUCTS_HIDE) {
            $filter['in_stock'] = true;
        }

        if (($keyword = $this->filterHelper->getKeyword()) !== null) {
            $filter['product_keyword'] = $keyword;
        }

        // Властивості фільтра зберігає FilterHelper. Без звуження вибираються значення
        // всього каталогу, а викликачу потрібні лише ці.
        $features = $this->filterHelper->getFeatures();
        if (empty($filter['feature_id']) && !empty($features)) {
            // id беремо з об'єкта, а не з ключа: getFeatures() розширюваний.
            $filter['feature_id'] = array_map(static fn(object $feature) => $feature->id, $features);
        }

        /**
         * Отримуємо значення властивостей для категорії, щоб на сторінках фільтрів прибрати фільтри
         * у яких спочатку був лише один варіант вибору
         */
        $baseFeaturesValues = [];
        foreach ($this->filterHelper->getFeaturesValues($filter) as $fv) {
            $baseFeaturesValues[$fv->feature_id][$fv->id] = $fv;
        }

        return ExtenderFacade::execute(__METHOD__, $baseFeaturesValues, func_get_args());
    }

    public function getProductsFilter(?string $filtersUrl = null, array $filter = []): ?array
    {
        if (($currentFeatures = $this->filterHelper->getCurrentFeatures($filtersUrl)) === false) {
            return ExtenderFacade::execute(__METHOD__, null, func_get_args());
        } else {
            foreach ($this->filterHelper->getFeatures() as $feature) {
                if (isset($currentFeatures[$feature->id])) {
                    $filter['features'][$feature->id] = $currentFeatures[$feature->id];
                }
            }
        }

        if (($currentBrandsIds = $this->filterHelper->getCurrentBrands($filtersUrl)) === false) {
            return ExtenderFacade::execute(__METHOD__, null, func_get_args());
        } else if (!empty($currentBrandsIds)) {
            $filter['brand_id'] = $currentBrandsIds;
        }

        if (($currentOtherFilters = $this->filterHelper->getCurrentOtherFilters($filtersUrl)) === false) {
            return ExtenderFacade::execute(__METHOD__, null, func_get_args());
        } else if (!empty($currentOtherFilters)) {
            $filter['other_filter'] = $currentOtherFilters;
        }

        if (($currentPrices = $this->filterHelper->getCurrentPrices($filtersUrl)) === false) {
            return ExtenderFacade::execute(__METHOD__, null, func_get_args());
        } else if (!empty($currentPrices)) {
            $filter['price'] = $currentPrices;
        }

        $filter['visible'] = 1;

        $keyword = $this->request->getRawString('keyword');
        if ($keyword = strip_tags($keyword)) {
            $filter['keyword'] = $keyword;
        }

        return ExtenderFacade::execute(__METHOD__, $filter, func_get_args());
    }

    public function getCatalogFeaturesFilter(): array
    {
        $filter = [
            'in_filter' => 1,
            'visible' => 1,
        ];

        if (($keyword = $this->filterHelper->getKeyword()) !== null) {
            $filter['product_keyword'] = $keyword;
        }

        return ExtenderFacade::execute(__METHOD__, $filter, func_get_args());
    }

    public function getCatalogFeatures(?array $filter = null): array
    {
        $filter ??= $this->getCatalogFeaturesFilter();

        $features = $this->featuresEntity->mappedBy('id')->find($filter);

        return ExtenderFacade::execute(__METHOD__, $features, func_get_args());
    }

    public function getProductsSort(?string $filtersUrl = null)
    {
        if (($currentSort = $this->filterHelper->getCurrentSort($filtersUrl)) === false) {
            return ExtenderFacade::execute(__METHOD__, false, func_get_args());
        }

        // Сортування товарів, зберігаємо в сесії, щоб поточне сортування залишалося для всього сайту
        if (!empty($currentSort)) {
            $_SESSION['sort'] = $currentSort;
        }
        if (!empty($_SESSION['sort'])) {
            $sortProducts = $_SESSION['sort'];
        } else {
            $sortProducts = 'position';
        }

        return ExtenderFacade::execute(__METHOD__, $sortProducts, func_get_args());
    }
}