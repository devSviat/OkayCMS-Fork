<?php

namespace Core\Entity;

use Aura\Sql\ExtendedPdo;
use Okay\Core\Config;
use Okay\Core\EntityFactory;
use Okay\Core\ServiceLocator;
use Okay\Entities\BlogCategoriesEntity;
use Okay\Entities\BlogEntity;
use Okay\Entities\ProductsEntity;
use PHPUnit\Framework\TestCase;

/**
 * Прив'язки статті до категорій блогу й рекомендованих товарів лежать в окремих таблицях.
 * Видалення статті чи товару мусить прибрати їх, інакше лишаються рядки без власника.
 */
class BlogDeleteRelationsTest extends TestCase
{
    private ExtendedPdo $pdo;
    private EntityFactory $entities;
    private string $prefix;
    private bool $inTransaction = false;

    private int $postId;
    private int $categoryId;
    private int $productId;

    protected function setUp(): void
    {
        try {
            $locator = ServiceLocator::getInstance();
            $this->pdo = $locator->getService(ExtendedPdo::class);
            $this->prefix = (string) $locator->getService(Config::class)->get('db_prefix');
            $this->pdo->query("SELECT 1 FROM {$this->prefix}related_blogs LIMIT 1");
        } catch (\PDOException $e) {
            $this->markTestSkipped('немає бази: ' . $e->getMessage());
        }
        $this->pdo->beginTransaction();
        $this->inTransaction = true;

        $this->entities = $locator->getService(EntityFactory::class);
        $blog = $this->entities->get(BlogEntity::class);
        $categories = $this->entities->get(BlogCategoriesEntity::class);

        $this->postId = (int) $blog->add(['name' => 'Blogdel post', 'url' => 'blogdel-post', 'visible' => 0]);
        $this->categoryId = (int) $categories->add(['name' => 'Blogdel cat', 'url' => 'blogdel-cat', 'parent_id' => 0, 'visible' => 0]);
        $this->productId = (int) $this->entities->get(ProductsEntity::class)
            ->add(['name' => 'Blogdel product', 'url' => 'blogdel-product', 'visible' => 0]);

        $categories->addPostCategory($this->postId, $this->categoryId);
        $blog->addRelatedProduct($this->postId, $this->productId);
    }

    protected function tearDown(): void
    {
        if ($this->inTransaction && $this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
        $this->inTransaction = false;
        if (isset($this->entities)) {
            $this->entities->get(BlogCategoriesEntity::class)->initCategories();
        }
    }

    public function testDeletingPostRemovesItsCategoryAndProductRelations(): void
    {
        $this->assertSame(1, $this->rows('blog_categories_relation', 'post_id', $this->postId));
        $this->assertSame(1, $this->rows('related_blogs', 'post_id', $this->postId));

        $this->entities->get(BlogEntity::class)->delete($this->postId);

        $this->assertSame(0, $this->rows('blog_categories_relation', 'post_id', $this->postId));
        $this->assertSame(0, $this->rows('related_blogs', 'post_id', $this->postId));
    }

    public function testDeletingProductRemovesItFromPostsRelatedProducts(): void
    {
        $this->entities->get(ProductsEntity::class)->delete($this->productId);

        $this->assertSame(0, $this->rows('related_blogs', 'related_id', $this->productId));
    }

    public function testDeletingNothingTouchesNoPost(): void
    {
        $this->assertFalse($this->entities->get(BlogEntity::class)->delete([]));
        $this->assertSame(1, $this->rows('related_blogs', 'post_id', $this->postId));
    }

    private function rows(string $table, string $column, int $id): int
    {
        $statement = $this->pdo->prepare("SELECT COUNT(*) FROM {$this->prefix}{$table} WHERE {$column} = :id");
        $statement->execute(['id' => $id]);
        return (int) $statement->fetchColumn();
    }
}
