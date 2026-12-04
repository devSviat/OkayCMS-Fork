<?php


namespace Okay\Modules\OkayCMS\GoogleMerchant\Helpers;


use Okay\Core\EntityFactory;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\QueryFactory;
use Okay\Core\Request;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Helpers\ProductsHelper;
use Okay\Modules\OkayCMS\GoogleMerchant\Entities\GoogleMerchantFeedsEntity;
use Okay\Modules\OkayCMS\GoogleMerchant\Entities\GoogleMerchantRelationsEntity;

class BackendGoogleMerchantHelper
{
    /** @var QueryFactory */
    private $queryFactory;

    /** @var Request */
    private $request;

    /** @var ProductsHelper */
    private $productsHelper;


    /** @var GoogleMerchantFeedsEntity */
    private $feedsEntity;

    /** @var GoogleMerchantRelationsEntity */
    private $relationsEntity;

    /**
     * Усі зв'язки, прочитані один раз на запит. Чотири публічні читання
     * відрізнялись лише entity_type/include, а індекс для таких вибірок
     * непридатний — провідна колонка feed_id.
     *
     * @var object[]|null
     */
    private $allRelations;

    public function __construct(
        EntityFactory  $entityFactory,
        QueryFactory   $queryFactory,
        Request        $request,
        ProductsHelper $productsHelper
    )
    {
        $this->queryFactory   = $queryFactory;
        $this->request        = $request;
        $this->productsHelper = $productsHelper;

        $this->feedsEntity     = $entityFactory->get(GoogleMerchantFeedsEntity::class);
        $this->relationsEntity = $entityFactory->get(GoogleMerchantRelationsEntity::class);
    }

    /**
     * @param array $feed
     * Додаємо новий фід
     * @return integer|bool
     */
    public function addFeed($feed = [
        'name' => 'New Feed',
        'url' => '',
        'enabled' => 0
    ])
    {
        if (empty($feed['url'])) {
            $feed['url'] = $this->feedsEntity->count() + 1;

            while ($this->feedsEntity->findOne(['url' => $feed['url']])) {
                $feed['url']++;
            }
        }

        $feedId = $this->feedsEntity->add($feed);

        return ExtenderFacade::execute(__METHOD__, $feedId, func_get_args());
    }

    /**
     * @param string|integer $feedId
     * Видаляємо фід
     */
    public function removeFeed($feedId)
    {
        $this->feedsEntity->delete($feedId);
    }

    /**
     * @param array $feeds
     * Оновлюємо отримані фіди
     */
    public function updateFeeds($feeds)
    {
        foreach ($feeds as $feedId => $feed) {
            $this->feedsEntity->update($feedId, $feed);
        }

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * @param string|integer|array $feeds
     * Валідуємо фіди. Перевіряємо URL на унікальність
     * @return array
     * Повертаємо помилки, індивідуальні для кожного фіда
     */
    public function validateFeeds($feeds)
    {
        $errors = [];
        foreach ($feeds as $feedId => $feed) {
            if (($dbFeed = $this->feedsEntity->findOne(['url' => $feed['url']])) && ($dbFeed->id != $feedId)) {
                $errors['feeds'][$feedId]['url'] = true;
            } else if (preg_match('/[А-я]/', $feed['url'])) {
                $errors['feeds'][$feedId]['url_cyrillic'] = true;
            }
        }

        return ExtenderFacade::execute(__METHOD__, $errors, func_get_args());
    }

    /**
     * @param string|integer $feedId
     * Закріплюємо всі категорії за фідом
     */
    public function addAllCategories($feedId)
    {
        $this->relationsEntity->removeAllCategoriesByFeedId($feedId);

        $this->forgetRelations();

        $select = $this->queryFactory->newSelect();
        $select ->from(CategoriesEntity::getTable())
            ->cols(['id']);
        $categoriesIds = $select->results('id');
        $rows = [];
        foreach ($categoriesIds as $categoryId) {
            $rows[] = [
                'feed_id'     => $feedId,
                'entity_id'   => $categoryId,
                'entity_type' => 'category',
                'include'     => 1
            ];
        }

        $this->relationsEntity->addRelations($rows);

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * @param string|integer $feedId
     * Снимаем все категории с фида
     *
     * Обгортка існує заради forgetRelations(): контролер знімав категорії
     * прямим викликом на сутності, повз хелпер, і кеш лишався б чинним.
     */
    public function removeAllCategoriesByFeedId($feedId)
    {
        $this->relationsEntity->removeAllCategoriesByFeedId($feedId);

        $this->forgetRelations();

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * @param string|integer $feedId
     * Знімаємо всі бренди з фіда
     */
    public function removeAllBrandsByFeedId($feedId)
    {
        $this->relationsEntity->removeAllBrandsByFeedId($feedId);

        $this->forgetRelations();

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * @param array $relatedCategories
     * Закріплюємо за фідом вручну відмічені категорії
     */
    public function updateRelatedCategories($relatedCategories)
    {
        $this->relationsEntity->removeAllCategories();

        $this->forgetRelations();

        if (!empty($relatedCategories)) {
            $rows = [];
            foreach ($relatedCategories as $feedId => $categoriesIds) {
                foreach ($categoriesIds as $categoryId) {
                    $rows[] = [
                        'feed_id'     => $feedId,
                        'entity_id'   => $categoryId,
                        'entity_type' => 'category',
                        'include'     => 1
                    ];
                }
            }

            $this->relationsEntity->addRelations($rows);
        }

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * @param string|integer $feedId
     * Закріплюємо всі бренди за фідом
     */
    public function addAllBrands($feedId)
    {
        $this->relationsEntity->removeAllBrandsByFeedId($feedId);

        $this->forgetRelations();

        $select = $this->queryFactory->newSelect();
        $select ->from(BrandsEntity::getTable())
            ->cols(['id']);
        $brandsIds = $select->results('id');
        $rows = [];
        foreach ($brandsIds as $brandId) {
            $rows[] = [
                'feed_id'     => $feedId,
                'entity_id'   => $brandId,
                'entity_type' => 'brand',
                'include'     => 1
            ];
        }

        $this->relationsEntity->addRelations($rows);

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * @param array $relatedBrands
     * Закріплюємо за фідом вручну відмічені бренди
     */
    public function updateRelatedBrands($relatedBrands)
    {
        $this->relationsEntity->removeAllBrands();

        $this->forgetRelations();

        if (!empty($relatedBrands)) {
            $rows = [];
            foreach ($relatedBrands as $feedId => $brandsIds) {
                foreach ($brandsIds as $brandId) {
                    $rows[] = [
                        'feed_id'     => $feedId,
                        'entity_id'   => $brandId,
                        'entity_type' => 'brand',
                        'include'     => 1
                    ];
                }
            }

            $this->relationsEntity->addRelations($rows);
        }

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * Закріплюємо за фідом вручну відмічені продукти
     */
    public function updateRelatedProducts()
    {
        $this->relationsEntity->removeAllRelatedProducts();

        $this->forgetRelations();

        $feeds = $this->feedsEntity->noLimit()->find();

        $rows = [];
        foreach ($feeds as $feed) {
            $relatedProducts = $this->request->post("related_products_{$feed->id}");
            if (!empty($relatedProducts)) {
                $relatedProducts = array_unique($relatedProducts);
                foreach ($relatedProducts as $productId) {
                    $rows[] = [
                        'feed_id'     => $feed->id,
                        'entity_id'   => $productId,
                        'entity_type' => 'product',
                        'include'     => 1
                    ];
                }
            }
        }

        $this->relationsEntity->addRelations($rows);

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * Закріплюємо за фідом вручну відмічені продукти не для вивантаження
     */
    public function updateNotRelatedProducts()
    {
        $this->relationsEntity->removeAllNotRelatedProducts();

        $this->forgetRelations();

        $feeds = $this->feedsEntity->noLimit()->find();

        $rows = [];
        foreach ($feeds as $feed) {
            $notRelatedProducts = $this->request->post("not_related_products_{$feed->id}");
            if (!empty($notRelatedProducts)) {
                $notRelatedProducts = array_unique($notRelatedProducts);
                foreach ($notRelatedProducts as $productId) {
                    $rows[] = [
                        'feed_id'     => $feed->id,
                        'entity_id'   => $productId,
                        'entity_type' => 'product',
                        'include'     => 0
                    ];
                }
            }
        }

        $this->relationsEntity->addRelations($rows);

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /** @return object[] */
    private function getAllRelations()
    {
        if ($this->allRelations === null) {
            $relations = $this->relationsEntity->noLimit()->find();

            // find() віддає результат через ExtenderFacade, тож повернути
            // не масив може будь-який чужий ChainExtender — а нижче по
            // ланцюгу це foreach без перевірки.
            $this->allRelations = is_array($relations) ? $relations : [];
        }

        return $this->allRelations;
    }

    /** Кеш живе один запит; скидається після кожного запису. */
    private function forgetRelations()
    {
        $this->allRelations = null;
    }

    /**
     * @param string $entityType
     * @param int|null $include
     * @return object[]
     */
    private function filterRelations($entityType, $include = null)
    {
        $filtered = [];
        foreach ($this->getAllRelations() as $relation) {
            if ($relation->entity_type !== $entityType) {
                continue;
            }
            if ($include !== null && (int)$relation->include !== $include) {
                continue;
            }
            $filtered[] = $relation;
        }

        return $filtered;
    }

    /**
     * @param object[] $relations
     * @return array
     */
    private function groupProductsByFeed(array $relations)
    {
        $ids = [];
        foreach ($relations as $relation) {
            $ids[] = $relation->entity_id;
        }

        // autoFilter() (Okay/Core/Entity/filter.php) мовчки викидає порожній
        // масив, тож getList(['id' => []]) віддавав увесь каталог.
        $products = empty($ids) ? [] : $this->productsHelper->getList(['id' => $ids]);

        $grouped = [];
        foreach ($relations as $relation) {
            // Зв'язок переживає видалений товар.
            if (!isset($products[$relation->entity_id])) {
                continue;
            }
            $grouped[$relation->feed_id][] = $products[$relation->entity_id];
        }

        return $grouped;
    }

    /**
     * @return array
     * Дістаємо масив ids закріплених категорій
     */
    public function getAllRelatedCategoriesIds()
    {
        $relatedCategoriesIds = [];
        foreach ($this->filterRelations('category') as $categoryRelation) {
            $relatedCategoriesIds[$categoryRelation->feed_id][] = $categoryRelation->entity_id;
        }

        return ExtenderFacade::execute(__METHOD__, $relatedCategoriesIds, func_get_args());
    }

    /**
     * @return array
     * Дістаємо масив ids закріплених брендів
     */
    public function getAllRelatedBrandsIds()
    {
        $relatedBrandsIds = [];
        foreach ($this->filterRelations('brand') as $brandRelation) {
            $relatedBrandsIds[$brandRelation->feed_id][] = $brandRelation->entity_id;
        }

        return ExtenderFacade::execute(__METHOD__, $relatedBrandsIds, func_get_args());
    }

    /**
     * @return array
     * Дістаємо масив закріплених продуктів
     * @throws \Exception
     */
    public function getAllRelatedProducts()
    {
        $relatedProducts = $this->groupProductsByFeed($this->filterRelations('product', 1));

        return ExtenderFacade::execute(__METHOD__, $relatedProducts, func_get_args());
    }

    /**
     * @return array
     * Дістаємо масив закріплених продуктів не для вивантаження
     * @throws \Exception
     */
    public function getAllNotRelatedProducts()
    {
        $notRelatedProducts = $this->groupProductsByFeed($this->filterRelations('product', 0));

        return ExtenderFacade::execute(__METHOD__, $notRelatedProducts, func_get_args());
    }
}