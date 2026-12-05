<?php

namespace Seo;

use Okay\Core\EntityFactory;
use Okay\Core\ServiceLocator;
use Okay\Entities\ProductsEntity;
use Okay\Helpers\MetadataHelpers\CategoryMetadataHelper;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * При відкладеному завантаженні фільтрів діапазон цін рахує окремий XHR, тож на момент
 * meta-тегів catalog_prices немає. Хелпер добирає ціну сам — і лише коли шаблон її просить.
 */
class CategoryDeferredPriceMetadataTest extends TestCase
{
    private const array FILTER = ['category_id' => [18], 'brand_id' => [7], 'visible' => 1];

    private function makeHelper(array $parts, ?array $priceRangeFilter, ProductsEntity $products): CategoryMetadataHelper
    {
        $reflector = new ReflectionClass(CategoryMetadataHelper::class);
        /** @var CategoryMetadataHelper $helper */
        $helper = $reflector->newInstanceWithoutConstructor();

        $entityFactory = $this->createStub(EntityFactory::class);
        $entityFactory->method('get')->willReturn($products);
        $serviceLocator = $this->createStub(ServiceLocator::class);
        $serviceLocator->method('getService')->willReturn($entityFactory);

        foreach (['parts' => $parts, 'priceRangeFilter' => $priceRangeFilter, 'SL' => $serviceLocator] as $name => $value) {
            $reflector->getProperty($name)->setValue($helper, $value);
        }

        return $helper;
    }

    private function addDeferredPriceParts(CategoryMetadataHelper $helper, string $pattern): array
    {
        $reflector = new ReflectionClass(CategoryMetadataHelper::class);
        $reflector->getMethod('addDeferredPriceParts')->invoke($helper, $pattern);

        return $reflector->getProperty('parts')->getValue($helper);
    }

    public function testPriceIsFetchedOnceWhenTemplateAsksForIt(): void
    {
        $products = $this->createMock(ProductsEntity::class);
        $products->expects($this->once())->method('getPriceRange')->with(self::FILTER)
            ->willReturn((object) ['min' => '235', 'max' => '1890']);
        $helper = $this->makeHelper(['{$brand}' => 'DeLonghi'], self::FILTER, $products);

        $parts = $this->addDeferredPriceParts($helper, '{$brand}{$if}, ціни від {$product_min_price} грн{$endif}');
        $parts = $this->addDeferredPriceParts($helper, 'до {$product_max_price} грн');

        $this->assertSame('235', $parts['{$product_min_price}']);
        $this->assertSame('1890', $parts['{$product_max_price}']);
    }

    public function testNoQueryWhenTemplateDoesNotUsePrice(): void
    {
        $products = $this->createMock(ProductsEntity::class);
        $products->expects($this->never())->method('getPriceRange');
        $helper = $this->makeHelper(['{$brand}' => 'DeLonghi'], self::FILTER, $products);

        $parts = $this->addDeferredPriceParts($helper, '{$brand} — позицій: {$products_count}');

        $this->assertArrayNotHasKey('{$product_min_price}', $parts);
    }

    /** Без відкладеного завантаження ціну вже поклав catalog_prices — другий запит зайвий. */
    public function testNoQueryWhenPriceIsAlreadyKnown(): void
    {
        $products = $this->createMock(ProductsEntity::class);
        $products->expects($this->never())->method('getPriceRange');
        $helper = $this->makeHelper(['{$product_min_price}' => '99', '{$product_max_price}' => '500'], self::FILTER, $products);

        $parts = $this->addDeferredPriceParts($helper, 'від {$product_min_price} грн');

        $this->assertSame('99', $parts['{$product_min_price}']);
    }

    /** Хелпер, якому контролер фільтра не передав (модулі зі старим setUp), поводиться як раніше. */
    public function testNoQueryWithoutFilter(): void
    {
        $products = $this->createMock(ProductsEntity::class);
        $products->expects($this->never())->method('getPriceRange');
        $helper = $this->makeHelper(['{$brand}' => 'DeLonghi'], null, $products);

        $parts = $this->addDeferredPriceParts($helper, 'від {$product_min_price} грн');

        $this->assertArrayNotHasKey('{$product_min_price}', $parts);
    }
}
