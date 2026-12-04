<?php

namespace Seo;

use Okay\Helpers\MetaRobotsHelper;
use PHPUnit\Framework\TestCase;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;

class MetaRobotsHelperTest extends TestCase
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
    private function makeMetaRobotsHelper($pageAllMaxItems = PAGE_ALL_MAX_ITEMS): MetaRobotsHelper
    {
        $settings = $this->createStub(\Okay\Core\Settings::class);
        $settings->method('get')->willReturnCallback(
            static function ($param) use ($pageAllMaxItems) {
                return $param === 'catalog_page_all_max_items' ? $pageAllMaxItems : null;
            }
        );

        return new MetaRobotsHelper($settings);
    }

    /**
     * @param array $robotsSettings
     * @param array $otherFilters
     * @param $expectedResult
     *
     */
    #[DataProvider('getBaseCatalogOtherFiltersDataProvider')]
    public function testGetBaseCatalogRobots(array $robotsSettings, array $otherFilters, $expectedResult)
    {
        // Оскільки метод приватний, доступ до нього отримуємо через рефлексію
        $reflector = new \ReflectionClass(MetaRobotsHelper::class);
        $method = $reflector->getMethod('getBaseCatalogRobots');

        $metaRobotsHelper = $this->makeMetaRobotsHelper();

        // Передаємо потрібні налаштування в наш клас
        call_user_func_array([$metaRobotsHelper, 'setParams'], $robotsSettings);

        $actualResult = $method->invokeArgs($metaRobotsHelper, [$otherFilters]);

        $this->assertEquals($expectedResult, $actualResult);
    }

    /**
     * @param array $features
     * @param string $expectedExceptionMessage
     */
    #[DataProvider('setAvailableFeaturesDataProvider')]
    public function testSetAvailableFeatures(array $features, string $expectedExceptionMessage)
    {
        $metaRobotsHelper = $this->makeMetaRobotsHelper();

        $actualResult = '';
        try {
            $metaRobotsHelper->setAvailableFeatures($features);
        } catch (Exception $e) {
            $actualResult = $e->getMessage();
        }
        $this->assertEquals($actualResult, $expectedExceptionMessage);
    }

    /**
     * Інтеграційний тест, перевіряє, як спрацює повне визначення robots для категорії
     * 
     * @param array $robotsSettings
     * @param $page
     * @param array $otherFilters
     * @param array $featuresFilter
     * @param array $brandsFilter
     * @param $expectedResult
     * @throws Exception
     */
    #[DataProvider('getCatalogPaginationFullFiltersDataProvider')]
    public function testGetCatalogRobots(array $robotsSettings, $page, array $otherFilters, array $featuresFilter, array $brandsFilter, $expectedResult)
    {
        $metaRobotsHelper = $this->makeMetaRobotsHelper();

        $metaRobotsHelper->setAvailableFeatures([
            (object)[
                'id' => 1,
                'features_values' => [
                    (object)[
                        'value' => 'val_11',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_12',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_111',
                        'to_index' => 0,
                    ],
                    (object)[
                        'value' => 'val_112',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_113',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_114',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1151',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1152',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1153',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_117',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1161',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1162',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1163',
                        'to_index' => 1,
                    ],
                ],
            ],
            (object)[
                'id' => 2,
                'features_values' => [
                    (object)[
                        'value' => 'val_2122',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_22',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_211',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_212',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_213',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_214',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_215',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_1161',
                        'to_index' => 1,
                    ],
                    (object)[
                        'value' => 'val_21',
                        'to_index' => 1,
                    ],
                ],
            ],
        ]);

        // Передаємо потрібні налаштування в наш клас
        call_user_func_array([$metaRobotsHelper, 'setParams'], $robotsSettings);

        $actualResult = $metaRobotsHelper->getCatalogRobots($page, $otherFilters, $featuresFilter, $brandsFilter);

        $this->assertEquals($expectedResult, $actualResult);
    }

    /**
     * @param array $robotsSettings
     * @param array $featuresFilter
     * @param array $brandsFilter
     * @param array|false $expectedResult
     * @throws \ReflectionException
     */
    #[DataProvider('getCatalogFeaturesFilterDataProvider')]
    public function testGetCatalogRobotsExecutor(array $robotsSettings, array $featuresFilter, array $brandsFilter, $expectedResult)
    {
        // Оскільки метод приватний, доступ до нього отримуємо через рефлексію
        $reflector = new \ReflectionClass(MetaRobotsHelper::class);
        $method = $reflector->getMethod('getCatalogRobotsExecutor');

        $metaRobotsHelper = $this->makeMetaRobotsHelper();

        // Передаємо потрібні налаштування в наш клас
        call_user_func_array([$metaRobotsHelper, 'setParams'], $robotsSettings);

        $actualResult = $method->invokeArgs($metaRobotsHelper, [$featuresFilter, $brandsFilter]);
        $this->assertEquals($expectedResult, $actualResult);
    }

    public static function getCatalogFeaturesFilterDataProvider() : array
    {
        return [
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    1 => [
                        150 => 'val_11',
                    ],
                    2 => [
                        250 => 'val_2122',
                    ],
                ],
                [],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_NOINDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    1 => [
                        150 => 'val_12',
                    ],
                    2 => [
                        250 => 'val_22',
                    ],
                ],
                [],
                ROBOTS_NOINDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_NOINDEX_NOFOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    1 => [
                        150 => 'val_13',
                    ],
                    2 => [
                        250 => 'val_23',
                    ],
                ],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    1, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    1 => [
                        150 => 'val_14',
                    ],
                    2 => [
                        250 => 'val_24',
                    ],
                ],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    1, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    1 => [
                        150 => 'val_15',
                        151 => 'val_25',
                    ],
                ],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
        ];
    }
    
    public static function getBaseCatalogOtherFiltersDataProvider() : array
    {
        return [
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    'featured',
                ],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_NOINDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    'featured',
                ],
                ROBOTS_NOINDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_NOINDEX_NOFOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    'featured',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [// У налаштуваннях вказано index,follow, але перевищена максимальна кількість дод. фільтрів, виводимо noindex,nofollow
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    1, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                [
                    'featured',
                    'discounted',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [// У налаштуваннях вказано index,follow, але перевищена максимальна вкладеність фільтрів, виводимо noindex,nofollow
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    0, // Загальна максимальна вкладеність фільтра
                ],
                [
                    'featured',
                    'discounted',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
        ];
    }

    /**
     * Декілька кейсів визначення robots у категорії за різних умов
     * @return array[]
     */
    public static function getCatalogPaginationFullFiltersDataProvider() : array
    {
        return [
            [
                [
                    ROBOTS_NOINDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_NOINDEX_NOFOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [
                    1 => [
                        150 => 'val_112',
                    ],
                    2 => [
                        250 => 'val_211',
                    ],
                ],
                [],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_NOINDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_NOINDEX_NOFOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [
                    1 => [
                        150 => 'val_111',
                    ],
                    2 => [
                        250 => 'val_211',
                    ],
                ],
                [],
                ROBOTS_NOINDEX_NOFOLLOW, // Значення властивості не індексоване
            ],
            [
                [
                    ROBOTS_NOINDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_NOINDEX_NOFOLLOW, // filter pagination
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
                    1 => [
                        150 => 'val_112',
                    ],
                    2 => [
                        250 => 'val_212',
                    ],
                ],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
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
                [
                    1 => [
                        150 => 'val_113',
                    ],
                    2 => [
                        250 => 'val_213',
                    ],
                ],
                [
                    'brand_1',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    1, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [
                    1 => [
                        150 => 'val_114',
                    ],
                    2 => [
                        250 => 'val_214',
                    ],
                ],
                [
                    'brand_1',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    1, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [
                    1 => [
                        150 => 'val_1151',
                        151 => 'val_1161',
                    ],
                    2 => [
                        250 => 'val_21',
                    ],
                ],
                [
                    'brand_1',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                ],
                [
                    1 => [
                        150 => 'val_1152',
                        151 => 'val_1162',
                    ],
                    2 => [
                        250 => 'val_215',
                    ],
                ],
                [
                    'brand_1',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    3, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                null,
                [
                    'featured',
                    'discounted',
                    'all-products',
                ],
                [
                    1 => [
                        150 => 'val_1153',
                        151 => 'val_1163',
                    ],
                    2 => [
                        250 => 'val_21',
                    ],
                ],
                [
                    'brand_1',
                ],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_NOINDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    3, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                5,
                [],
                [
                    1 => [
                        150 => 'val_117',
                    ],
                ],
                [
                    'brand_1',
                ],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_NOINDEX_NOFOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    3, // Максимальна кількість значень однієї властивості
                    3, // Загальна максимальна вкладеність фільтра
                ],
                5,
                [
                    'discounted'
                ],
                [],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    1, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                2,
                [],
                [],
                [],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_NOINDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    0, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [],
                [],
                [],
                ROBOTS_NOINDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_NOINDEX_NOFOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    0, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                4,
                [],
                [],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    1, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                [],
                [],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_NOINDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                [],
                [],
                ROBOTS_NOINDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_NOINDEX_NOFOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                'all',
                [],
                [],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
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
                [],
                [],
                ROBOTS_INDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_NOINDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    2, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [
                    'featured',
                ],
                [],
                [],
                ROBOTS_NOINDEX_FOLLOW,
            ],
            [
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_NOINDEX_NOFOLLOW, // filter pagination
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
                [],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
            [// У налаштуваннях вказано index,follow, але перевищена максимальна кількість дод. фільтрів, виводимо noindex,nofollow
                [
                    ROBOTS_INDEX_FOLLOW, // pagination
                    ROBOTS_INDEX_FOLLOW, // page-all
                    ROBOTS_INDEX_FOLLOW, // brand filter
                    ROBOTS_INDEX_FOLLOW, // features filter
                    ROBOTS_INDEX_FOLLOW, // other filters
                    ROBOTS_INDEX_FOLLOW, // filter pagination
                    2, // Максимальна кількість брендів
                    1, // Максимальна кількість дод. фільтрів
                    2, // Максимальна кількість різних властивостей
                    2, // Максимальна кількість значень однієї властивості
                    2, // Загальна максимальна вкладеність фільтра
                ],
                3,
                [
                    'featured',
                    'discounted',
                ],
                [],
                [],
                ROBOTS_NOINDEX_NOFOLLOW,
            ],
        ];
    }
    
    public static function setAvailableFeaturesDataProvider() : array
    {
        return [
            [
                [
                    (object)[
                        'name' => 'test',
                    ],
                ],
                'Param $features must have id property',
            ],
            [
                [
                    (object)[
                        'id' => 1,
                    ],
                ],
                'Param $features must have features_values property',
            ],
            [
                [
                    (object)[
                        'id' => 1,
                        'features_values' => [
                            (object)[
                                'name' => 'test'
                            ],
                        ],
                    ],
                ],
                'Param $features[]->features_values must have value property',
            ],
            [
                [
                    (object)[
                        'id' => 1,
                        'features_values' => [
                            (object)[
                                'value' => 'test'
                            ],
                        ],
                    ],
                ],
                'Param $features[]->features_values must have to_index property',
            ],
            [
                [
                    (object)[
                        'id' => 1,
                        'features_values' => [
                            (object)[
                                'value' => 'test',
                                'to_index' => 1
                            ],
                        ],
                    ],
                ],
                '',
            ],
        ];
    }
    
}
