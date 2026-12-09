<?php

namespace Helpers;

use Okay\Admin\Helpers\BackendImportHelper;
use Okay\Core\EntityFactory;
use Okay\Core\Entity\Entity;
use Okay\Core\Import;
use Okay\Core\QueryFactory;
use Okay\Entities\FeaturesEntity;
use Okay\Entities\FeaturesValuesEntity;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * Повтор одного значення в клітинці імпорту створював кілька значень
 * з однаковим translit, бо $valuesIds не оновлювався після add().
 */
class ImportFeatureValuesDuplicateTest extends TestCase
{
    private const FEATURE_ID = 5;
    private const PRODUCT_ID = 100;

    /** @var list<object> */
    private array $createdValues = [];
    private string $linkSql = '';

    public function testRepeatedValueIsCreatedOnce(): void
    {
        $this->importCell('A+, A+, B');

        self::assertSame(['A+', 'B'], array_column($this->createdValues, 'value'));
        self::assertSame(2, substr_count($this->linkSql, "('100'"));
    }

    public function testEmptyPartsAreSkipped(): void
    {
        $this->importCell('A,, ,B,');

        self::assertSame(['A', 'B'], array_column($this->createdValues, 'value'));
    }

    private function importCell(string $cell): void
    {
        $nextValueId = 1000;

        // col() у сутності final, тому підставляємо справжній клас без БД.
        $features = new class extends FeaturesEntity {
            public function __construct()
            {
            }

            public function find(array $filter = [])
            {
                return [5];
            }

            public function addFeatureCategory($featureId, $categoryId)
            {
            }
        };
        (new ReflectionProperty(Entity::class, 'selectFields'))->setValue($features, []);

        $values = $this->createStub(FeaturesValuesEntity::class);
        $values->method('find')->willReturn([]);
        $values->method('add')->willReturnCallback(function ($value) use (&$nextValueId) {
            $this->createdValues[] = $value;
            return $nextValueId++;
        });

        $factory = $this->createStub(EntityFactory::class);
        $factory->method('get')->willReturnCallback(
            fn(string $class) => $class === FeaturesEntity::class ? $features : $values
        );

        $import = $this->createStub(Import::class);
        $import->method('getValuesDelimiter')->willReturn(',');

        $sql = new class {
            public ?\Closure $onStatement = null;

            public function setStatement(string $statement): static
            {
                ($this->onStatement)($statement);
                return $this;
            }

            public function execute(): void
            {
            }
        };
        $sql->onStatement = function (string $statement): void {
            $this->linkSql = $statement;
        };
        $queryFactory = $this->createStub(QueryFactory::class);
        $queryFactory->method('newSqlQuery')->willReturn($sql);

        $reflector = new ReflectionClass(BackendImportHelper::class);
        $helper = $reflector->newInstanceWithoutConstructor();
        $reflector->getProperty('entityFactory')->setValue($helper, $factory);
        $reflector->getProperty('featuresEntity')->setValue($helper, $features);
        $reflector->getProperty('import')->setValue($helper, $import);
        $reflector->getProperty('queryFactory')->setValue($helper, $queryFactory);

        $reflector->getMethod('addFeatures')->invoke($helper, ['Код' => $cell], self::PRODUCT_ID, 1);
    }
}
