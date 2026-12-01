<?php


namespace Okay\Admin\Helpers;


use Okay\Core\Design;
use Okay\Core\Request;
use Okay\Core\Translit;
use Okay\Core\Database;
use Okay\Core\QueryFactory;
use Okay\Core\EntityFactory;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\FeaturesEntity;
use Okay\Entities\FeaturesValuesEntity;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Entities\ProductsEntity;

class BackendFeaturesHelper
{
    /**
     * @var FeaturesValuesEntity
     */
    private $featuresValuesEntity;

    /**
     * @var CategoriesEntity
     */
    private $categoriesEntity;

    /**
     * @var FeaturesEntity
     */
    private $featuresEntity;

    /**
     * @var QueryFactory
     */
    private $queryFactory;

    /**
     * @var Translit
     */
    private $translit;

    /**
     * @var Database
     */
    private $db;

    /**
     * @var Request
     */
    private $request;

    /**
     * @var Design
     */
    private $design;

    /**
     * @var ProductsEntity
     */
    private $productsEntity;

    public function __construct(
        EntityFactory $entityFactory,
        QueryFactory  $queryFactory,
        Translit      $translit,
        Database      $db,
        Request       $request,
        Design        $design
    ) {
        $this->featuresValuesEntity = $entityFactory->get(FeaturesValuesEntity::class);
        $this->featuresEntity       = $entityFactory->get(FeaturesEntity::class);
        $this->productsEntity       = $entityFactory->get(ProductsEntity::class);
        $this->queryFactory         = $queryFactory;
        $this->translit             = $translit;
        $this->db                   = $db;
        $this->request              = $request;
        $this->design               = $design;
    }

    public function updateProductFeatures($product, $featuresValues, $featuresValuesText, $newFeaturesNames, $newFeaturesValues, $productsCategories)
    {
        // Видалимо всі значення властивостей товару
        $this->featuresValuesEntity->deleteProductValue($product->id);
        if (!empty($featuresValues)) {
            foreach ($featuresValues as $featureId => $feature_values) {
                foreach ($feature_values as $k => $valueId) {

                    $value = trim($featuresValuesText[$featureId][$k]);
                    if (!empty($value)) {
                        if (!empty($valueId)) {
                            $this->featuresValuesEntity->update($valueId, ['value' => $value]);
                        } else {
                            /**
                             * Перевіримо, може є значення з таким транслітом,
                             * щоб виключити дублювання значень "ТВ приставка" і "TV приставка" та подібних
                             */
                            $valueTranslit = $this->translit->translitAlpha($value);

                            // Шукаємо значення за транслітом в основній таблиці, якщо ми створюємо значення не основною мовою
                            $select = $this->queryFactory->newSelect();
                            $select->from('__features_values')
                                ->cols(['id'])
                                ->where('feature_id=:feature_id')
                                ->where('translit=:translit')
                                ->limit(1)
                                ->bindValues([
                                    'feature_id' => $featureId,
                                    'translit' => $valueTranslit,
                                ]);
                            $this->db->query($select);
                            $valueId = $this->db->result('id');

                            if (empty($valueId) && ($fv = $this->featuresValuesEntity->find(['feature_id' => $featureId, 'translit' => $valueTranslit]))) {
                                $fv = reset($fv);
                                $valueId = $fv->id;
                            }

                            // Якщо такого значення ще немає, але його запостили, тоді додамо
                            if (!$valueId) {
                                $toIndex = $this->featuresEntity->cols(['to_index_new_value'])->get((int)$featureId)->to_index_new_value;
                                $featureValue = new \stdClass();
                                $featureValue->value = $value;
                                $featureValue->feature_id = $featureId;
                                $featureValue->to_index = $toIndex;
                                $valueId = $this->featuresValuesEntity->add($featureValue);
                            }
                        }
                    }

                    if (!empty($valueId)) {
                        $this->featuresValuesEntity->addProductValue($product->id, $valueId);
                    }
                }
            }
        }

        // Нові характеристики
        if (is_array($newFeaturesNames) && is_array($newFeaturesValues)) {
            foreach ($newFeaturesNames as $i => $name) {
                $value = trim($newFeaturesValues[$i]);
                if (!empty($name) && !empty($value)) {
                    $featuresIds = $this->featuresEntity->cols(['id'])->find([
                        'name' => trim($name),
                        'limit' => 1,
                    ]);

                    $featureId = reset($featuresIds);

                    if (empty($featureId)) {
                        $featureId = $this->featuresEntity->add(['name' => trim($name)]);
                    }

                    $this->featuresEntity->addFeatureCategory($featureId, reset($productsCategories)->id);

                    // Додаємо варіант значення властивості
                    $featureValue = new \stdClass();
                    $featureValue->feature_id = $featureId;
                    $featureValue->value = $value;
                    $valueId = $this->featuresValuesEntity->add($featureValue);

                    // Додаємо значення до товару
                    $this->featuresValuesEntity->addProductValue($product->id, $valueId);
                }
            }
        }

        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function findProductFeaturesValues($product)
    {
        $featuresValues = [];
        if (!empty($product->id)) {
            foreach ($this->featuresValuesEntity->find(['product_id' => $product->id]) as $fv) {
                $featuresValues[$fv->feature_id][] = $fv;
            }
        }

        return ExtenderFacade::execute(__METHOD__, $featuresValues, func_get_args());
    }

    public function findCategoryFeatures(array $productCategories, array $categoriesTree)
    {
        $features = [];

        $category = reset($productCategories);
        if (is_object($category)) {
            $features = $this->featuresEntity->find(['category_id' => $category->id]);
        }

        return ExtenderFacade::execute(__METHOD__, $features, func_get_args());
    }

    public function prepareAdd($feature)
    {
        return ExtenderFacade::execute(__METHOD__, $feature, func_get_args());
    }

    public function add($feature)
    {
        $insertId = $this->featuresEntity->add($feature);
        return ExtenderFacade::execute(__METHOD__, $insertId, func_get_args());
    }

    public function prepareUpdate($feature)
    {
        return ExtenderFacade::execute(__METHOD__, $feature, func_get_args());
    }

    public function update($id, $feature)
    {
        $this->featuresEntity->update($id, $feature);
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function getFeature($id)
    {
        $feature = $this->featuresEntity->findOne(['id' => $id]);

        if (empty($feature->id)) {
            // Одразу активний
            $feature = new \stdClass();
            $feature->visible = 1;
        }
        
        return ExtenderFacade::execute(__METHOD__, $feature, func_get_args());
    }

    public function updateFeatureCategories($featureId, $featureCategories)
    {
        $this->featuresEntity->updateFeatureCategories((int) $featureId, $featureCategories);
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function getFeatureCategories($feature)
    {
        $featureCategories = [];
        if (!empty($feature->id)) {
            $featureCategories = $this->featuresEntity->getFeatureCategories($feature->id);
        } elseif ($category_id = $this->request->get('category_id')) {
            $featureCategories[] = $category_id;
        }

        return ExtenderFacade::execute(__METHOD__, $featureCategories, func_get_args());
    }

    public function buildFeaturesFilter()
    {
        $filter = [];
        $filter['page'] = max(1, $this->request->get('page', 'integer'));

        if ($filter['limit'] = $this->request->get('limit', 'integer')) {
            $filter['limit'] = max(5, $filter['limit']);
            $filter['limit'] = min(100, $filter['limit']);
            $_SESSION['features_num_admin'] = $filter['limit'];
        } elseif (!empty($_SESSION['features_num_admin'])) {
            $filter['limit'] = $_SESSION['features_num_admin'];
        } else {
            $filter['limit'] = 25;
        }

        $keyword = $this->request->get('keyword', 'string');
        if (!empty($keyword)) {
            $filter['keyword'] = $keyword;
        }


        return ExtenderFacade::execute(__METHOD__, $filter, func_get_args());
    }

    public function sortPositions($positions)
    {
        $ids = array_keys($positions);
        sort($positions);
        foreach ($positions as $i=>$position) {
            $this->featuresEntity->update($ids[$i], ['position'=>$position]);
        }

        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function delete($ids)
    {
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
        
        $currentCategoryId = $this->request->get('category_id', 'integer');
        foreach ($ids as $id) {
            // поточні категорії
            $featureCategories = $this->featuresEntity->getFeatureCategories($id);

            // У яких категоріях залишати
            $diffCategoriesIds = array_diff($featureCategories, (array)$currentCategoryId); // todo протестить
            if (!empty($currentCategoryId) && !empty($diffCategoriesIds)) {
                $this->featuresEntity->updateFeatureCategories($id, $diffCategoriesIds);
            } else {
                $this->featuresEntity->delete($id);
            }
        }
    }

    public function unsetInFilter($ids)
    {
        $this->featuresEntity->update($ids, ['in_filter' => 0]);
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function setInFilter($ids)
    {
        $this->featuresEntity->update($ids, ['in_filter' => 1]);
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function enable($ids)
    {
        $this->featuresEntity->update($ids, ['visible' => 1]);
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function disable($ids)
    {
        $this->featuresEntity->update($ids, ['visible' => 0]);
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function moveToPage($ids, $targetPage, $filter)
    {
        // Одразу потім відкриємо цю сторінку
        $filter['page'] = $targetPage;

        // До якої властивості переміщувати
        $limit = $filter['limit']*($targetPage-1);
        if ($targetPage > $this->request->get('page', 'integer')) {
            $limit += count($ids)-1;
        } else {
            $ids = array_reverse($ids, true);
        }

        $tempFilter = $filter;
        $tempFilter['page'] = $limit+1;
        $tempFilter['limit'] = 1;
        $tmp = $this->featuresEntity->find($tempFilter);
        $targetFeature = array_pop($tmp);
        $targetPosition = $targetFeature->position;

        // Якщо вийшли за останню властивість - беремо позицію останньої властивості як ціль переміщення
        if ($targetPage > $this->request->get('page', 'integer') && !$targetPosition) {
            $select = $this->queryFactory->newSelect();
            $select->from('__features')
                ->cols(['distinct position AS target'])
                ->orderBy(['position DESC'])
                ->limit(1);

            $this->db->query($select);
            $targetPosition = $this->db->result('target');
        }

        foreach ($ids as $id) {
            $initialPosition = $this->featuresEntity->cols(['position'])->get((int)$id)->position;

            $update = $this->queryFactory->newUpdate();
            if ($targetPosition > $initialPosition) {
                $update->table('__features')
                    ->set('position', 'position-1')
                    ->where('position > :initial_position')
                    ->where('position <= :target_position')
                    ->bindValues([
                        'initial_position' => $initialPosition,
                        'target_position' => $targetPosition,
                    ]);
            } else {
                $update->table('__features')
                    ->set('position', 'position+1')
                    ->where('position < :initial_position')
                    ->where('position >= :target_position')
                    ->bindValues([
                        'initial_position' => $initialPosition,
                        'target_position' => $targetPosition,
                    ]);
            }
            $this->db->query($update);

            $this->featuresEntity->update($id, ['position' => $targetPosition]);
        }

        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function findFeatures($filter = [], $sort = null)
    {
        if ($sort !== null) {
            $this->featuresEntity->order($sort);
        }
        $features = $this->featuresEntity->order('position')->find($filter);
        foreach ($features as $f) {
            $f->features_categories = $this->featuresEntity->getFeatureCategories($f->id);
        }

        $this->design->assign('products_counts', (array)$this->featuresEntity->getSelect($filter)
            ->resetCols()->cols(['f.id AS feature_id', 'COUNT(DISTINCT pfv.product_id) AS products_count'])
            ->innerJoin('__features_values fv', 'fv.feature_id = f.id')
            ->leftJoin('__products_features_values pfv', 'pfv.value_id = fv.id')
            ->groupBy(['f.id'])
            ->results('products_count', 'feature_id'));

        return ExtenderFacade::execute(__METHOD__, $features, func_get_args());
    }

    public function countPages($filter = [])
    {
        $featuresCount = $this->featuresEntity->count($filter);
        // Показати всі сторінки одразу
        if ($this->request->get('page') == 'all') {
            $filter['limit'] = $featuresCount;
        }

        if ($filter['limit']>0) {
            $pagesCount = ceil($featuresCount/$filter['limit']);
        } else {
            $pagesCount = 0;
        }

        return ExtenderFacade::execute(__METHOD__, $pagesCount, func_get_args());
    }

    public function count($filter = [])
    {
        $featuresCount  = $this->featuresEntity->count($filter);
        return ExtenderFacade::execute(__METHOD__, $featuresCount, func_get_args());
    }
}