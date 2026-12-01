<?php

namespace Seo;

use Okay\Helpers\CanonicalHelper;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class CanonicalHelperTest extends TestCase
{
    protected function setUp(): void
    {
        // TestCase::__construct() у PHPUnit 10+ final.
        require_once 'Okay/Core/config/constants.php';
    }

    /**
     * Налаштування page-all за замовчуванням увімкнене: ці тести перевіряють
     * саму матрицю канонікалів, а не вимикач.
     */
    private function makeCanonicalHelper($pageAllMaxItems = PAGE_ALL_MAX_ITEMS): CanonicalHelper
    {
        $settings = $this->createStub(\Okay\Core\Settings::class);
        $settings->method('get')->willReturnCallback(
            static function ($param) use ($pageAllMaxItems) {
                return $param === 'catalog_page_all_max_items' ? $pageAllMaxItems : null;
            }
        );

        return new CanonicalHelper($settings);
    }

    /**
     * @param array $canonicalSettings
     * @param $page
     * @param array $featuresFilter
     * @param array $brandsFilter
     * @param array|false $expectedResult
     * @throws \ReflectionException
     */
    #[DataProvider('getCatalogFeaturesFilterDataProvider')]
    #[DataProvider('getCatalogBrandsFilterDataProvider')]
    #[DataProvider('getCatalogFeaturesBrandsFilterDataProvider')]
    #[DataProvider('getCatalogPaginationFeaturesBrandsFilterDataProvider')]
    public function testGetCatalogCanonicalDataExecutor(array $canonicalSettings, $page, array $featuresFilter, array $brandsFilter, $expectedResult)
    {
        // Оскільки метод приватний, доступ до нього отримуємо через рефлексію
        $reflector = new \ReflectionClass(CanonicalHelper::class);
        $method = $reflector->getMethod('getCatalogCanonicalDataExecutor');

        $canonicalHelper = $this->makeCanonicalHelper();

        // Передаємо потрібні налаштування в наш клас
        call_user_func_array([$canonicalHelper, 'setParams'], $canonicalSettings);

        $actualResult = $method->invokeArgs($canonicalHelper, [(string)$page, $featuresFilter, $brandsFilter]);
        $this->assertEquals($expectedResult, $actualResult);
    }

    /**
     * @param array $canonicalSettings
     * @param $page
     * @param array $otherFilters
     * @param array|false $expectedResult
     */
    #[DataProvider('getBaseCatalogPaginationDataProvider')]
    #[DataProvider('getBaseCatalogOtherFiltersDataProvider')]
    #[DataProvider('getBaseCatalogOtherFiltersPaginationDataProvider')]
    public function testGetBaseCatalogCanonical(array $canonicalSettings, $page, array $otherFilters, $expectedResult)
    {
        // Оскільки метод приватний, доступ до нього отримуємо через рефлексію
        $reflector = new \ReflectionClass(CanonicalHelper::class);
        $method = $reflector->getMethod('getBaseCatalogCanonicalData');

        $canonicalHelper = $this->makeCanonicalHelper();

        // Передаємо потрібні налаштування в наш клас
        call_user_func_array([$canonicalHelper, 'setParams'], $canonicalSettings);

        $actualResult = $method->invokeArgs($canonicalHelper, [(string)$page, $otherFilters]);
        
        $this->assertEquals($expectedResult, $actualResult);
    }

    /**
     * Інтеграційний тест, перевіряє, як спрацює повне визначення канонікала для категорії
     * 
     * @param array $canonicalSettings
     * @param $page
     * @param array $otherFilters
     * @param array $featuresFilter
     * @param array $brandsFilter
     * @param array|false $expectedResult
     */
    #[DataProvider('getCatalogPaginationFullFiltersDataProvider')]
    public function testGetCatalogCanonicalData(array $canonicalSettings, $page, array $otherFilters, array $featuresFilter, array $brandsFilter, $expectedResult)
    {
        $canonicalHelper = $this->makeCanonicalHelper();
        
        // Передаємо потрібні налаштування в наш клас
        call_user_func_array([$canonicalHelper, 'setParams'], $canonicalSettings);
        
        $actualResult = $canonicalHelper->getCatalogCanonicalData($page, $otherFilters, $featuresFilter, $brandsFilter);
        
        $this->assertEquals($expectedResult, $actualResult);
    }

    public static function getCatalogFeaturesFilterDataProvider() : array
    {
        return [
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку без фільтра, canonical на сторінку без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [],
                [
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку фільтра, canonical на сторінку фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                ],
                [],
                [],
            ],
            [ // Сторінка фільтрів, у налаштуваннях "відсутній", canonical на сторінці відсутній
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_ABSENT, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                ],
                [],
                false,
            ],
        ];
    }
    
    public static function getCatalogBrandsFilterDataProvider() : array
    {
        return [
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку без фільтра, canonical на сторінку без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'brand_1',
                ],
                [
                    'brand' => null,
                ],
            ],
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку фільтра, canonical на сторінку фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'brand_1',
                ],
                [],
            ],
            [ // Сторінка фільтрів, у налаштуваннях "відсутній", canonical на сторінці відсутній
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_ABSENT, // Catalog brand filter
                    CANONICAL_ABSENT, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'brand_1',
                ],
                false,
            ],
        ];
    }
    
    public static function getCatalogFeaturesBrandsFilterDataProvider() : array
    {
        return [
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку без фільтра та без бренду, canonical на сторінку без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'brand' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку фільтра та бренду, canonical на сторінку фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                [],
            ],
            [ // Сторінка фільтрів, у налаштуваннях властивостей "відсутній" на сторінку бренду, canonical на сторінці відсутній
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_ABSENT, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                false,
            ],
            [ // Сторінка фільтрів, у налаштуваннях без бренду з властивістю, canonical на властивості без бренду
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_WITH_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'brand' => null,
                ],
            ],
        ];
    }
    
    public static function getCatalogPaginationFeaturesBrandsFilterDataProvider() : array
    {
        return [
            [ // Сторінка фільтрів і пагінації, у налаштуваннях веде на першу сторінку без фільтра, canonical на першу сторінку без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                1,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'page' => null,
                    'brand' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [ // Сторінка фільтрів і пагінації, у налаштуваннях веде на першу сторінку з фільтром, canonical на першу сторінку з фільтром
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                1,
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'page' => null,
                ],
            ],
            [ // Сторінка фільтрів і пагінації, у налаштуваннях веде на цю сторінку з фільтром, canonical на цю сторінку з фільтром
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'page' => 'all',
                ],
            ],
            [ // Сторінка фільтрів і пагінації, у налаштуваннях "відсутній", canonical відсутній
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand_1',
                ],
                false,
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    1, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'feature_1' => [
                        150 => 'val_11',
                    ],
                    'feature_2' => [
                        250 => 'val_22',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'page' => null,
                    'brand' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    1, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'feature_1' => [
                        150 => 'val_11',
                        151 => 'val_12',
                    ],
                    'feature_2' => [
                        250 => 'val_22',
                    ],
                ],
                [
                    'brand_1',
                ],
                [
                    'page' => null,
                    'brand' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    1, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'feature_1' => [
                        150 => 'val_11',
                        151 => 'val_12',
                    ],
                    'feature_2' => [
                        250 => 'val_21',
                        251 => 'val_22',
                        252 => 'val_23',
                    ],
                ],
                [],
                [
                    'page' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    1, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                [
                    'brand_1',
                    'brand_2',
                    'brand_3',
                ],
                [
                    'page' => null,
                    'brand' => null,
                ],
            ],
        ];
    }

    public static function getBaseCatalogPaginationDataProvider() : array
    {
        return [
            [ // Сторінка пагінації, canonical на першу
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [],
                [
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка без пагінації, canonical на каталог
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'sort' => null,
                ],
            ],
            [ // Сторінка без пагінації, у налаштуваннях веде на сторінку пагінації, canonical на сторінку без пагінації
                [
                    CANONICAL_CURRENT_PAGE, // Catalog pagination
                    CANONICAL_CURRENT_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'sort' => null,
                ],
            ],
            [ // Сторінка пагінації, у налаштуваннях веде на сторінку пагінації, canonical на сторінку пагінації
                [
                    CANONICAL_CURRENT_PAGE, // Catalog pagination
                    CANONICAL_CURRENT_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [],
                [
                    'page' => 2,
                    'sort' => null,
                ],
            ],
            [ // Сторінка пагінації, у налаштуваннях веде на page-all, canonical на сторінку пагінації
                [
                    CANONICAL_PAGE_ALL, // Catalog pagination
                    CANONICAL_CURRENT_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [],
                [
                    'page' => 'all',
                    'sort' => null,
                ],
            ],
            [ // Сторінка без пагінації, у налаштуваннях веде на page-all, canonical на сторінку без пагінації
                [
                    CANONICAL_PAGE_ALL, // Catalog pagination
                    CANONICAL_CURRENT_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'sort' => null,
                ],
            ],
            [ // Сторінка пагінації, у налаштуваннях "відсутній", canonical відсутній
                [
                    CANONICAL_ABSENT, // Catalog pagination
                    CANONICAL_CURRENT_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [],
                false,
            ],
            [ // Сторінка page-all, у налаштуваннях веде на першу сторінку, canonical на першу сторінку
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                [
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка page-all, у налаштуваннях веде на page-all, canonical на page-all
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_CURRENT_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                [
                    'page' => 'all',
                    'sort' => null,
                ],
            ],
            [ // Сторінка page-all, у налаштуваннях "відсутній", canonical відсутній
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_ABSENT, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                false,
            ],
        ];
    }
    
    public static function getBaseCatalogOtherFiltersDataProvider() : array
    {
        return [
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку без фільтра, canonical на сторінку без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'discounted',
                ],
                [
                    'filter' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка фільтрів, у налаштуваннях веде на сторінку з фільтром, canonical на сторінку з фільтром
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITH_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'discounted',
                ],
                [
                    'sort' => null,
                ],
            ],
            [ // Сторінка фільтрів, у налаштуваннях "відсутній", canonical відсутній
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'discounted',
                ],
                false,
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITH_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    1, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                    'discounted',
                ],
                [
                    'sort' => null,
                    'filter' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITH_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    0, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                    'discounted',
                ],
                [
                    'sort' => null,
                    'filter' => null,
                ],
            ],
        ];
    }

    /**
     * Тест сторінки пагінації результатів фільтрації
     * @return array[]
     */
    public static function getBaseCatalogOtherFiltersPaginationDataProvider() : array
    {
        return [
            [ // Сторінка пагінації та дод. фільтра, у налаштуваннях без пагінації без дод. фільтра canonical на першу без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [
                    'featured',
                ],
                [
                    'filter' => null,
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка пагінації та дод. фільтром, у налаштуваннях без пагінації з дод. фільтром canonical на без пагінації з дод. фільтром
                [
                    CANONICAL_CURRENT_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITH_FILTER, // Catalog other filter
                    CANONICAL_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                5,
                [
                    'featured',
                ],
                [
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка пагінації та дод. фільтром, у налаштуваннях з пагінацією з дод. фільтром canonical на пагінацію з дод. фільтром
                [
                    CANONICAL_CURRENT_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                5,
                [
                    'featured',
                ],
                [
                    'page' => 5,
                    'sort' => null,
                ],
            ],
            [ // Сторінка пагінації та дод. фільтра, у налаштуваннях "відсутній" canonical відсутній
                [
                    CANONICAL_ABSENT, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                5,
                [
                    'featured',
                ],
                false,
            ],
            [ // Сторінка page-all та дод. фільтра, у налаштуваннях без пагінації без дод. фільтра canonical на першу без фільтра
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'featured',
                ],
                [
                    'filter' => null,
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка page-all та дод. фільтром, у налаштуваннях без пагінації з дод. фільтром canonical на без пагінації з дод. фільтром
                [
                    CANONICAL_CURRENT_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITH_FILTER, // Catalog other filter
                    CANONICAL_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'featured',
                ],
                [
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [ // Сторінка page-all та дод. фільтром, у налаштуваннях з пагінацією з дод. фільтром canonical на page-all з дод. фільтром
                [
                    CANONICAL_CURRENT_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'featured',
                ],
                [
                    'page' => 'all',
                    'sort' => null,
                ],
            ],
            [ // Сторінка page-all та дод. фільтра, у налаштуваннях "відсутній" canonical відсутній
                [
                    CANONICAL_ABSENT, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITHOUT_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'featured',
                ],
                false,
            ],
        ];
    }
    
    /**
     * Декілька кейсів визначення канонікала в категорії за різних умов
     * @return array[]
     */
    public static function getCatalogPaginationFullFiltersDataProvider() : array
    {
        return [
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_WITHOUT_FILTER_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    4, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand',
                ],
                [
                    'filter' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                    'sort' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_FIRST_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    4, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [
                    'featured',
                ],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand',
                ],
                [
                    'page' => null,
                    'sort' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    4, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [
                    'featured',
                ],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand',
                ],
                [
                    'page' => 3,
                    'sort' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    4, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [
                    'featured',
                ],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [
                    'brand',
                ],
                false,
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_WITHOUT_FILTER, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        250 => 'val_2',
                    ],
                ],
                [],
                [
                    'feature_1' => null,
                    'feature_2' => null,
                    'sort' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITHOUT_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [],
                [],
                false,
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_ABSENT, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                ],
                [],
                [
                    'sort' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                ],
                [],
                [
                    'page' => 2,
                    'sort' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    1, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [],
                [
                    'feature_1' => [
                        150 => 'val_1',
                    ],
                    'feature_2' => [
                        350 => 'val_133',
                    ],
                ],
                [],
                [
                    'page' => null,
                    'sort' => null,
                    'feature_1' => null,
                    'feature_2' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    1, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [],
                [
                    'feature_11' => [
                        150 => 'val_1',
                        154 => 'val_1',
                    ],
                ],
                [],
                [
                    'sort' => null,
                    'feature_11' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [
                    'discounted'
                ],
                [
                    'feature_11' => [
                        150 => 'val_1',
                    ],
                ],
                [
                    'brand_123'
                ],
                [
                    'page' => null,
                    'sort' => null,
                    'feature_11' => null,
                    'brand' => null,
                    'filter' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'discounted'
                ],
                [
                    'feature_11' => [
                        150 => 'val_1',
                    ],
                    'feature_45345' => [
                        150 => 'val_1',
                    ],
                ],
                [
                    'brand_123'
                ],
                [
                    'sort' => null,
                    'feature_11' => null,
                    'feature_45345' => null,
                    'brand' => null,
                    'filter' => null,
                ],
            ],
            [
                [
                    CANONICAL_FIRST_PAGE, // Catalog pagination
                    CANONICAL_FIRST_PAGE, // page-all
                    CANONICAL_WITH_FILTER, // Catalog brand filter
                    CANONICAL_WITH_FILTER, // Catalog features filter
                    CANONICAL_ABSENT, // Catalog other filter
                    CANONICAL_CURRENT_PAGE, // Catalog filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    1, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'discounted',
                    'featured',
                ],
                [
                    'feature_11' => [
                        150 => 'val_1',
                    ],
                ],
                [
                    'brand_123'
                ],
                [
                    'sort' => null,
                    'feature_11' => null,
                    'brand' => null,
                    'filter' => null,
                ],
            ],
        ];
    }
    
}
