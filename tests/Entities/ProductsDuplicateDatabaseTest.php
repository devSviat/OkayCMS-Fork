<?php

namespace Entities;

use Aura\Sql\ExtendedPdo;
use Okay\Core\Config;
use Okay\Core\EntityFactory;
use Okay\Core\ServiceLocator;
use Okay\Entities\ProductsEntity;
use PHPUnit\Framework\TestCase;

/**
 * Копія товару не має відгуків, тож і бал з кількістю оцінок у неї нульові: інакше вітрина й
 * розмітка Product показують «5.0 (1)» без жодного відгуку. Тест пропускається без бази;
 * фікстура живе в транзакції й відкочується.
 */
class ProductsDuplicateDatabaseTest extends TestCase
{
    private ExtendedPdo $pdo;
    private string $px;
    private bool $inTransaction = false;

    protected function setUp(): void
    {
        try {
            $this->pdo = ServiceLocator::getInstance()->getService(ExtendedPdo::class);
            $this->pdo->query('SELECT 1');
        } catch (\PDOException $e) {
            $this->markTestSkipped('немає бази: ' . $e->getMessage());
        }

        $prefix = (string) ServiceLocator::getInstance()->getService(Config::class)->get('db_prefix');
        if (!preg_match('/^[a-z0-9_]*$/i', $prefix)) {
            $this->fail('підозрілий префікс таблиць');
        }
        $this->px = $prefix;
        $this->pdo->beginTransaction();
        $this->inTransaction = true;
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }

    public function testCopyStartsWithoutRating(): void
    {
        $products = ServiceLocator::getInstance()->getService(EntityFactory::class)->get(ProductsEntity::class);
        $id = (int) $products->add((object) ['name' => 'Duplicate rating fixture', 'url' => 'duplicate-rating-fixture', 'visible' => 0, 'rating' => 5.0, 'votes' => 2]);

        $products->duplicate($id);

        $copy = $this->pdo->fetchOne("SELECT rating, votes FROM {$this->px}products WHERE id > :id ORDER BY id DESC LIMIT 1", ['id' => $id]);
        $this->assertIsArray($copy, 'копію не створено');
        $this->assertSame(0.0, (float) $copy['rating']);
        $this->assertSame(0, (int) $copy['votes']);

        $original = $this->pdo->fetchOne("SELECT rating, votes FROM {$this->px}products WHERE id = :id", ['id' => $id]);
        $this->assertSame([5.0, 2], [(float) $original['rating'], (int) $original['votes']], 'оригінал не змінюється');
    }
}
