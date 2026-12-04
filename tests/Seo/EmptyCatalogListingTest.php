<?php

namespace Seo;

use Okay\Core\EntityFactory;
use Okay\Core\Response;
use Okay\Core\Settings;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\ProductsEntity;
use Okay\Helpers\BrandFeatureLandingsHelper;
use Okay\Helpers\CanonicalHelper;
use Okay\Helpers\FilterHelper;
use Okay\Helpers\MainHelper;
use Okay\Helpers\MetaRobotsHelper;
use Okay\Helpers\SiteMapHelper;
use PHPUnit\Framework\TestCase;

/**
 * Категорія чи бренд без жодного товару в лістингу віддає noindex,follow і не
 * потрапляє в карту сайту. При missing_products=hide порожньою стає й сторінка,
 * де всі товари не в наявності.
 */
class EmptyCatalogListingTest extends TestCase
{
    private $argv;

    /** @var list<array<string, mixed>> умови кожного ProductsEntity::count() */
    private array $countFilters = [];

    protected function setUp(): void
    {
        require_once 'Okay/Core/config/constants.php';
        $this->argv = $GLOBALS['argv'] ?? null;
        $GLOBALS['argv'] = ['ok', 'root_url=https://example.com'];
    }

    protected function tearDown(): void
    {
        $GLOBALS['argv'] = $this->argv;
    }

    public function testEmptyListingIsNoindexFollow(): void
    {
        $this->assertSame(ROBOTS_NOINDEX_FOLLOW, $this->robots()->getCatalogRobots('', [], [], [], 0));
    }

    public function testListingWithProductsStaysIndexed(): void
    {
        $this->assertSame(ROBOTS_INDEX_FOLLOW, $this->robots()->getCatalogRobots('', [], [], [], 1));
    }

    /** Без кількості (карта сайту, метадані) правило не діє. */
    public function testWithoutCountNothingChanges(): void
    {
        $this->assertSame(ROBOTS_INDEX_FOLLOW, $this->robots()->getCatalogRobots('', [], [], []));
    }

    /** Суворіше налаштування сторінки порожній лістинг не послаблює. */
    public function testStricterSettingWins(): void
    {
        $this->assertSame(
            ROBOTS_NOINDEX_NOFOLLOW,
            $this->robots(ROBOTS_NOINDEX_NOFOLLOW)->getCatalogRobots('', [], [], [7], 0)
        );
    }

    public function testSitemapSkipsEmptyAndUnreachableCategories(): void
    {
        $hidden = $this->category(4, 0);
        $categories = [
            $this->category(1, 1),
            $this->category(2, 1),
            $this->category(3, 1, $hidden),
            $hidden,
        ];

        $helper = $this->sitemap(MISSING_PRODUCTS_MOVE_END, categories: $categories, counts: [1 => 5, 2 => 0, 3 => 5, 4 => 5]);

        $this->assertSame([1], array_map(fn($c) => $c->id, $helper->getSitemapCategories()));
    }

    public function testSitemapSkipsEmptyBrands(): void
    {
        $brands = [(object)['id' => 10], (object)['id' => 11]];

        $helper = $this->sitemap(MISSING_PRODUCTS_MOVE_END, brands: $brands, counts: [10 => 0, 11 => 3]);

        $this->assertSame([11], array_map(fn($b) => $b->id, $helper->getSitemapBrands()));
    }

    /** Ті самі умови, що в CatalogHelper::paginate(): видимі товари, при hide — лише в наявності. */
    public function testCountUsesListingConditions(): void
    {
        $this->sitemap(MISSING_PRODUCTS_HIDE, brands: [(object)['id' => 10]], counts: [10 => 1])->getSitemapBrands();
        $this->sitemap(MISSING_PRODUCTS_MOVE_END, brands: [(object)['id' => 10]], counts: [10 => 1])->getSitemapBrands();

        $this->assertSame(
            [
                ['brand_id' => [10], 'visible' => 1, 'in_stock' => true],
                ['brand_id' => [10], 'visible' => 1],
            ],
            $this->countFilters
        );
    }

    private function robots(int $categoryBrand = ROBOTS_INDEX_FOLLOW): MetaRobotsHelper
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(
            static fn($param) => $param === 'catalog_page_all_max_items' ? PAGE_ALL_MAX_ITEMS : null
        );

        $helper = new MetaRobotsHelper($settings);
        $helper->setParams(
            ROBOTS_INDEX_FOLLOW,
            ROBOTS_INDEX_FOLLOW,
            $categoryBrand,
            ROBOTS_INDEX_FOLLOW,
            ROBOTS_INDEX_FOLLOW,
            ROBOTS_INDEX_FOLLOW,
            2,
            2,
            2,
            2,
            3
        );

        return $helper;
    }

    /**
     * @param array<int, int> $counts товарів у лістингу за id категорії чи бренду
     */
    private function sitemap(string $missingProducts, array $categories = [], array $brands = [], array $counts = []): SiteMapHelper
    {
        $categoriesEntity = $this->createStub(CategoriesEntity::class);
        $categoriesEntity->method('find')->willReturn($categories);

        $brandsEntity = $this->createStub(BrandsEntity::class);
        $brandsEntity->method('count')->willReturn(count($brands));
        $brandsEntity->method('find')->willReturn($brands);

        $productsEntity = $this->createStub(ProductsEntity::class);
        $productsEntity->method('count')->willReturnCallback(function (array $filter) use ($counts) {
            $this->countFilters[] = $filter;
            $id = ($filter['category_id'] ?? $filter['brand_id'])[0];

            return $counts[$id];
        });

        $entityFactory = $this->createStub(EntityFactory::class);
        $entityFactory->method('get')->willReturnMap([
            [CategoriesEntity::class, $categoriesEntity],
            [BrandsEntity::class, $brandsEntity],
            [ProductsEntity::class, $productsEntity],
        ]);

        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(
            static fn($param) => $param === 'missing_products' ? $missingProducts : null
        );

        $language = new \stdClass();
        $language->label = 'ua';
        $mainHelper = $this->createStub(MainHelper::class);
        $mainHelper->method('getCurrentLanguage')->willReturn($language);

        return new SiteMapHelper(
            $entityFactory,
            $this->createStub(Response::class),
            $mainHelper,
            $settings,
            $this->createStub(FilterHelper::class),
            $this->createStub(MetaRobotsHelper::class),
            $this->createStub(CanonicalHelper::class),
            $this->createStub(BrandFeatureLandingsHelper::class)
        );
    }

    private function category(int $id, int $visible, ?\stdClass $parent = null): \stdClass
    {
        $category = new \stdClass();
        $category->id = $id;
        $category->url = 'c' . $id;
        $category->visible = $visible;
        $category->children = [$id];
        $category->path = $parent ? [$parent, $category] : [$category];

        return $category;
    }
}
