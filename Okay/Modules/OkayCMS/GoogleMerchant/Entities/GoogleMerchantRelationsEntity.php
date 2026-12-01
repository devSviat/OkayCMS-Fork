<?php


namespace Okay\Modules\OkayCMS\GoogleMerchant\Entities;


use Okay\Core\Entity\Entity;
use Okay\Core\Modules\Extender\ExtenderFacade;

class GoogleMerchantRelationsEntity extends Entity
{
    protected static $fields = [
        'id',
        'feed_id',
        'entity_id',
        'entity_type',
        'include'
    ];

    protected static $table = 'okaycms__google_merchant__relations';

    protected static $tableAlias = 'gmr';

    /**
     * Видаляємо всі категорії
     */
    public function removeAllCategories()
    {
        $delete = $this->queryFactory->newDelete();
        $delete ->from($this->getTable())
                ->where("entity_type = 'category'")
                ->execute();

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());

    }

    /**
     * @param string|integer $feedId
     * Видаляємо всі категорії, закріплені за певним фідом
     */
    public function removeAllCategoriesByFeedId($feedId)
    {
        $delete = $this->queryFactory->newDelete();
        $delete ->from($this->getTable())
                ->where("entity_type = 'category'")
                ->where('feed_id = :feed_id')
                ->bindValue('feed_id', $feedId)
                ->execute();

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

    /**
     * Видаляємо всі бренди
     */
    public function removeAllBrands()
    {
        $delete = $this->queryFactory->newDelete();
        $delete ->from($this->getTable())
                ->where("entity_type = 'brand'")
                ->execute();

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

    /**
     * @param string|integer $feedId
     * Видаляємо всі бренди, закріплені за певним фідом
     */
    public function removeAllBrandsByFeedId($feedId)
    {
        $delete = $this->queryFactory->newDelete();
        $delete ->from($this->getTable())
                ->where("entity_type = 'brand'")
                ->where('feed_id = :feed_id')
                ->bindValue('feed_id', $feedId)
                ->execute();

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

    /**
     * Видаляємо всі продукти
     */
    public function removeAllRelatedProducts()
    {
        $delete = $this->queryFactory->newDelete();
        $delete ->from($this->getTable())
                ->where("entity_type = 'product' AND include = 1")
                ->execute();

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

    /**
     * Видаляємо всі закріплені продукти не для вивантаження
     */
    public function removeAllNotRelatedProducts()
    {
        $delete = $this->queryFactory->newDelete();
        $delete ->from($this->getTable())
                ->where("entity_type = 'product' AND include = 0")
                ->execute();

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

    /**
     * @param array $rows
     * Додаємо відношення
     */
    public function addRelations($rows)
    {
        if (!empty($rows)) {
            $insert = $this->queryFactory->newInsert();
            $insert ->into($this->getTable())
                    ->addRows($rows);
            $insert ->getStatement(); //Todo баг бібліотеки, лише 1 або більше 2 записів
            $insert ->execute();
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }
}