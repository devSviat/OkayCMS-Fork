<?php


namespace Okay\Helpers;


use Exception;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Settings;

class MetaRobotsHelper
{
    /** Найбільший мінімум товарів бренд-фільтра, який зберігає адмінка; поза межами — 0, перевірку вимкнено. */
    public const int CATEGORY_BRAND_MIN_PRODUCTS_MAX = 100000;

    private $settings;

    private $catalogPagination;
    private $catalogPageAll;
    private $catalogBrand;
    private $catalogFeatures;
    private $catalogOtherFilter;
    private $catalogFilterPagination;
    
    private $maxBrandFilterDepth;
    private $maxOtherFilterDepth;
    private $maxFeaturesFilterDepth;
    private $maxFeaturesValuesFilterDepth;
    private $maxFilterDepth;

    /** 0 — як для категорії з брендом */
    private $allProductsBrand;
    
    private $features = [];

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Вимкнений page-all віддає звичайну першу сторінку, тож окремою адресою
     * він більше не є. Без цього robots брались би з налаштування для page-all
     * і могли б закрити від індексації звичайну першу сторінку.
     *
     * @param string|int $page
     * @return string|int
     */
    private function normalizePageAll($page)
    {
        if ($page == 'all'
            && okay_page_all_max_items($this->settings->get('catalog_page_all_max_items')) === PAGE_ALL_OFF) {
            // Саме таке значення приходить із FilterHelper::getCurrentPage()
            // для першої сторінки.
            return '';
        }

        return $page;
    }

    public function setParams(
        $catalogPagination,
        $catalogPageAll,
        $catalogBrand,
        $catalogFeatures,
        $catalogOtherFilter,
        $catalogFilterPagination,
        $maxBrandFilterDepth,
        $maxOtherFilterDepth,
        $maxFeaturesFilterDepth,
        $maxFeaturesValuesFilterDepth,
        $maxFilterDepth,
        $allProductsBrand = null
    ) {
        $this->catalogPagination = (int)$catalogPagination;
        $this->catalogPageAll = (int)$catalogPageAll;
        $this->catalogBrand = (int)$catalogBrand;
        $this->catalogFeatures = (int)$catalogFeatures;
        $this->catalogOtherFilter = (int)$catalogOtherFilter;
        $this->catalogFilterPagination = (int)$catalogFilterPagination;
        
        $this->maxBrandFilterDepth = (int)$maxBrandFilterDepth;
        $this->maxOtherFilterDepth = (int)$maxOtherFilterDepth;
        $this->maxFeaturesFilterDepth = (int)$maxFeaturesFilterDepth;
        $this->maxFeaturesValuesFilterDepth = (int)$maxFeaturesValuesFilterDepth;
        $this->maxFilterDepth = (int)$maxFilterDepth;

        $this->allProductsBrand = (int)$allProductsBrand;
    }

    /**
     * @param object[] $features Масив доступних властивостей для цієї сторінки.
     * Як властивість має бути об'єкт властивості, що містить у властивості features_values масив об'єктів значень.
     * Як значення властивості має бути об'єкт значення, що містить (властивості об'єкта) value і to_index
     *
     * Приклад даних:
     * [
     *  (object)[
     *      'id' => 1,
     *      'features_values' => [
     *          (object)[
     *              'value' => 'red',
     *              'to_index' => 1,
     *          ],
     *          (object)[
     *              'value' => 'blue',
     *              'to_index' => 0,
     *          ],
     *      ],
     *  ],
     *  (object)[
     *      'id' => 2,
     *      'features_values' => [
     *          (object)[
     *              'value' => 'small',
     *              'to_index' => 1,
     *          ],
     *      ],
     *  ],
     * ]
     *
     * @return $this
     * @throws Exception
     */
    public function setAvailableFeatures(array $features) : self
    {
        if (!empty($features)) {
            $firstItem = reset($features);
            if (is_object($firstItem)) {
                foreach ($features as $feature) {
                    if (!property_exists($feature, 'id')) {
                        throw new Exception('Param $features must have id property');
                    }
                    if (!property_exists($feature, 'features_values')) {
                        throw new Exception('Param $features must have features_values property');
                    }
                    foreach ($feature->features_values as $value) {

                        if (!property_exists($value, 'value')) {
                            throw new Exception('Param $features[]->features_values must have value property');
                        }
                        if (!property_exists($value, 'to_index')) {
                            throw new Exception('Param $features[]->features_values must have to_index property');
                        }
                        
                        $this->features[$feature->id][$value->value] = $value;
                    }
                }
            }
        }

        return $this;
    }
    
    /**
     * @param string|int $page поточна сторінка, може бути all
     * @param array $otherFilter одновимірний масив, що містить значення ['discounted', 'featured'...]
     * @param array $featuresFilter
     * @param array $brandsFilter
     * @param int|null $productsCount товарів у лістингу сторінки; з ним порожній лістинг і фільтр за одним
     *                                брендом без інших фільтрів, де товарів менше за getCategoryBrandMinProducts(),
     *                                отримують щонайменше noindex,follow. null — без цієї перевірки
     * @return int
     * @throws Exception
     *
     * Визначення meta robots для категорії
     */
    public function getCatalogRobots($page, array $otherFilter, array $featuresFilter, array $brandsFilter, ?int $productsCount = null) : int
    {
        $robots = $this->catalogRobots($page, $otherFilter, $featuresFilter, $brandsFilter, $this->catalogBrand);

        // Порожній лістинг — тонка сторінка; follow лишає роботу шлях до підкатегорій і меню.
        if ($productsCount === 0) {
            $robots = max($robots, ROBOTS_NOINDEX_FOLLOW);
        }

        if ($productsCount !== null
            && count($brandsFilter) === 1
            && empty($otherFilter)
            && empty($featuresFilter)
            && $this->isBelowCategoryBrandMinProducts($productsCount)
        ) {
            $robots = max($robots, ROBOTS_NOINDEX_FOLLOW);
        }

        return $robots; // no ExtenderFacade
    }

    /**
     * Мінімум товарів, з якого бренд-фільтр категорії (/catalog/x/brand-y) індексується
     * й потрапляє в карту сайту. 0 — без мінімуму.
     */
    public function getCategoryBrandMinProducts(): int
    {
        $value = $this->settings->get('robots_category_brand_min_products');
        $value = is_numeric($value) && (int)$value >= 1 && (int)$value <= self::CATEGORY_BRAND_MIN_PRODUCTS_MAX
            ? (int)$value
            : 0;

        return ExtenderFacade::execute(__METHOD__, $value, func_get_args());
    }

    public function isBelowCategoryBrandMinProducts(int $productsCount): bool
    {
        $result = $productsCount < $this->getCategoryBrandMinProducts();

        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }

    /**
     * Robots сторінки всіх товарів: як getCatalogRobots(), але фільтр за брендом
     * підпорядковується robots_all_products_brand, а незадане — robots_category_brand.
     *
     * @param string|int $page поточна сторінка, може бути all
     * @throws Exception
     */
    public function getAllProductsRobots($page, array $otherFilter, array $featuresFilter, array $brandsFilter) : int
    {
        $robots = $this->catalogRobots(
            $page,
            $otherFilter,
            $featuresFilter,
            $brandsFilter,
            $this->allProductsBrand ?: $this->catalogBrand
        );

        return ExtenderFacade::execute(__METHOD__, $robots, func_get_args());
    }

    /**
     * Robots посадкової «бренд + значення властивості» (BrandFeatureLandingsHelper::isLanding()).
     * Перша сторінка індексується; пагінація — за robots_catalog_filter_pagination, як у фільтрів.
     * Глибина фільтра й to_index значень тут не діють: їх замінює позначка властивості.
     *
     * @param string|int $page поточна сторінка, може бути all
     */
    public function getBrandFeatureLandingRobots($page): int
    {
        $robots = empty($this->normalizePageAll($page)) ? ROBOTS_INDEX_FOLLOW : $this->catalogFilterPagination;

        return ExtenderFacade::execute(__METHOD__, $robots, func_get_args());
    }

    /**
     * @throws Exception
     */
    private function catalogRobots($page, array $otherFilter, array $featuresFilter, array $brandsFilter, ?int $brandRobots) : int
    {
        $page = $this->normalizePageAll($page);

        // Якщо хоч одне значення властивості позначено як не індексувати - сторінка не індексується
        if (!empty($featuresFilter)) {
            foreach ($featuresFilter as $featureId=>$values) {
                foreach ($values as $value) {
                    if (!isset($this->features[$featureId])) {
                        throw new Exception('Wrong feature id "'.$featureId.'". Need set available features ids via '
                            . self::class
                            . '::setAvailableFeatures() method');
                    } elseif (!isset($this->features[$featureId][$value])) {
                        throw new Exception('Wrong feature value "'.$value.'" for feature id "'.$featureId.'". Need set available feature value via '
                            . self::class
                            . '::setAvailableFeatures() method');
                    }
                    if ($this->features[$featureId][$value]->to_index == false) {
                        return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
                    }
                }
            }
        }

        // Підраховуємо загальну глибину фільтра
        $filterDepth = 0;
        if (!empty($otherFilter)) {
            $filterDepth++;
        }
        if (!empty($featuresFilter)) {
            $filterDepth += count($featuresFilter);
        }
        if (!empty($brandsFilter)) {
            $filterDepth++;
        }

        if ($filterDepth > $this->maxFilterDepth) {
            return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
        }

        if (!empty($page) && (!empty($otherFilter) || !empty($featuresFilter) || !empty($brandsFilter))) {
            $paginationCatalogRobots = $this->catalogFilterPagination; // no ExtenderFacade
        } else if (!empty($page)) {
            if ($page == 'all') {
                $paginationCatalogRobots = $this->catalogPageAll; // no ExtenderFacade
            } else {
                $paginationCatalogRobots = $this->catalogPagination; // no ExtenderFacade
            }
        } else {
            $paginationCatalogRobots = 0;
        }

        $baseCatalogRobots = $this->getBaseCatalogRobots($otherFilter);
        $catalogRobots = $this->getCatalogRobotsExecutor($featuresFilter, $brandsFilter, $brandRobots);

        return max($baseCatalogRobots, $catalogRobots, $paginationCatalogRobots); // no ExtenderFacade
    }

    private function getCatalogRobotsExecutor(array $featuresFilter, array $brandsFilter, ?int $brandRobots = null) : int
    {
        if (!empty($featuresFilter)) {
            foreach ($featuresFilter as $values) {
                if (count($values) > $this->maxFeaturesValuesFilterDepth) {
                    return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
                }
            }
            if (count($featuresFilter) > $this->maxFeaturesFilterDepth) {
                return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
            }
        }
        
        if (!empty($brandsFilter)) {
            if (count($brandsFilter) > $this->maxBrandFilterDepth) {
                return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
            }
        }

        if (!empty($featuresFilter)) {
            return $this->catalogFeatures; // no ExtenderFacade
        }

        if (!empty($brandsFilter)) {
            return $brandRobots ?? $this->catalogBrand; // no ExtenderFacade
        }

        return ROBOTS_INDEX_FOLLOW;
    }

    /**
     * @param array $otherFilter
     * @return int
     */
    private function getBaseCatalogRobots(array $otherFilter) : int
    {
        if ($this->maxFilterDepth === 0 && !empty($otherFilter)) {
            return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
        }

        if (!empty($otherFilter)) {
            if (count($otherFilter) > $this->maxOtherFilterDepth) {
                return ROBOTS_NOINDEX_NOFOLLOW; // no ExtenderFacade
            }
        }

        if (!empty($otherFilter)) {
            return $this->catalogOtherFilter; // no ExtenderFacade
        }
        
        return ROBOTS_INDEX_FOLLOW;
    }
}