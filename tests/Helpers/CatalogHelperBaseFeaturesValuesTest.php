<?php

namespace Helpers;

use Okay\Helpers\CatalogHelper;
use Okay\Helpers\FilterHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Фіксуємо звуження вибірки в CatalogHelper::getBaseFeaturesValues().
 *
 * Втрата звуження не падає і не видна в розмітці: FeaturesValuesEntity поверне
 * значення всього каталогу, викликач відкине чужі циклом, сторінка
 * відмалюється так само — просто повільніше на порядок.
 */
class CatalogHelperBaseFeaturesValuesTest extends TestCase
{
    /**
     * Хелпер збирається без конструктора: getBaseFeaturesValues() читає лише
     * filterHelper, а решта залежностей тягнуть за собою пів ядра.
     */
    private function makeHelper(FilterHelper $filterHelper): CatalogHelper
    {
        $reflection = new ReflectionClass(CatalogHelper::class);
        $helper = $reflection->newInstanceWithoutConstructor();

        $reflection->getProperty('filterHelper')->setValue($helper, $filterHelper);

        return $helper;
    }

    /**
     * @param int[] $featureIds id властивостей; ключами масиву їх робить FilterHelper::setFeatures()
     * @param array<string, mixed> $featuresValuesFilter
     */
    private function makeFilterHelper(array $featureIds, array $featuresValuesFilter = []): FilterHelper
    {
        $features = [];
        foreach ($featureIds as $id) {
            $features[$id] = (object) ['id' => $id];
        }

        return $this->makeFilterHelperFor($features, $featuresValuesFilter);
    }

    /**
     * @param object[] $features
     * @param array<string, mixed> $featuresValuesFilter
     */
    private function makeFilterHelperFor(array $features, array $featuresValuesFilter = []): FilterHelper
    {
        return new class ($features, $featuresValuesFilter) extends FilterHelper {
            /** @var array<string, mixed>|null */
            public $captured;

            /** @param object[] $features */
            public function __construct(private array $features, private array $featuresValuesFilter)
            {
            }

            public function getFeatures(): array
            {
                return $this->features;
            }

            public function getFeaturesValuesFilter(): array
            {
                return $this->featuresValuesFilter;
            }

            public function getKeyword(): ?string
            {
                return null;
            }

            public function getFeaturesValues(array $filter)
            {
                $this->captured = $filter;
                return [];
            }
        };
    }

    public function testNarrowsToFeaturesHeldByFilterHelper(): void
    {
        $filterHelper = $this->makeFilterHelper([7, 9, 11]);

        $this->makeHelper($filterHelper)->getBaseFeaturesValues();

        $this->assertSame([7, 9, 11], array_values($filterHelper->captured['feature_id']));
    }

    public function testKeepsFeatureIdSuppliedByCaller(): void
    {
        $filterHelper = $this->makeFilterHelper([7, 9]);

        $this->makeHelper($filterHelper)->getBaseFeaturesValues(['feature_id' => [42]]);

        $this->assertSame([42], $filterHelper->captured['feature_id']);
    }

    public function testNarrowsFilterTakenFromFilterHelper(): void
    {
        $filterHelper = $this->makeFilterHelper([7], ['category_id' => [1, 2]]);

        $this->makeHelper($filterHelper)->getBaseFeaturesValues();

        $this->assertSame([1, 2], $filterHelper->captured['category_id']);
        $this->assertSame([7], array_values($filterHelper->captured['feature_id']));
    }

    /**
     * Порожній масив у фільтрі Entity відкидає умову повністю, тому
     * ключа не має бути взагалі.
     */
    public function testAddsNoFeatureIdWithoutFeatures(): void
    {
        $filterHelper = $this->makeFilterHelper([]);

        $this->makeHelper($filterHelper)->getBaseFeaturesValues();

        $this->assertArrayNotHasKey('feature_id', $filterHelper->captured);
    }

    #[DataProvider('notNarrowedFeatureIdProvider')]
    public function testTreatsNullAndEmptyFeatureIdAsNotNarrowed(mixed $featureId): void
    {
        $filterHelper = $this->makeFilterHelper([7]);

        $this->makeHelper($filterHelper)->getBaseFeaturesValues(['feature_id' => $featureId]);

        $this->assertSame([7], array_values($filterHelper->captured['feature_id']));
    }

    /** @return array<string, array{0: mixed}> */
    public static function notNarrowedFeatureIdProvider(): array
    {
        return ['null' => [null], 'empty array' => [[]]];
    }

    /**
     * Ключі масиву не джерело істини: getFeatures() віддає результат через
     * ExtenderFacade, і модуль вільний переукласти масив як завгодно.
     */
    public function testTakesIdFromFeatureObjectNotFromArrayKey(): void
    {
        $filterHelper = $this->makeFilterHelperFor([
            'brand' => (object) ['id' => 7],
            0       => (object) ['id' => 9],
        ]);

        $this->makeHelper($filterHelper)->getBaseFeaturesValues();

        $this->assertSame([7, 9], array_values($filterHelper->captured['feature_id']));
    }

    /**
     * Властивості тримає FilterHelper. Звернення до $this->features всередині    /**
     * Властивості тримає FilterHelper. Звернення до $this->features всередині
     * CatalogHelper мовчить: empty() на неоголошеній властивості не попереджає.
     */
    public function testReadsFeaturesThroughFilterHelperOnly(): void
    {
        $source = file_get_contents((new ReflectionClass(CatalogHelper::class))->getFileName());

        $this->assertDoesNotMatchRegularExpression('/\$this->features(?![A-Za-z_])/', $source);
    }
}
