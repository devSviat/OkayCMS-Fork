<?php


namespace Okay\Entities;


use Okay\Core\Entity\Entity;
use Okay\Core\Translit;
use Okay\Core\Modules\Extender\ExtenderFacade;

class FeaturesValuesEntity extends Entity
{

    protected static $fields = [
        'id',
        'feature_id',
        'position',
        'to_index',
        'external_id',
    ];

    protected static $langFields = [
        'value',
        'translit',
        'position',
    ];

    protected static $defaultOrderFields = [
        'position ASC',
        'value ASC',
        'id ASC',
    ];
    
    protected static $searchFields = [
        'value',
    ];

    protected static $table = '__features_values';
    protected static $langObject = 'feature_value';
    protected static $langTable = 'features_values';
    protected static $tableAlias = 'fv';

    /** Умови на товар, які режим існування переносить у підзапит. */
    private const array EXISTENCE_CONDITIONS = ['visible', 'in_stock', 'have_products_in_categories'];

    /** Фільтри, що читають pf/p або звужують по товарах власним SQL: з ними лишається старий шлях. */
    private const array EXISTENCE_BLOCKERS = ['features', 'product_id', 'brand_id', 'other_filter', 'price', 'product_keyword', 'brand'];

    /**
     * Підзапит існування перебирає кожне значення-кандидат, і для значення без видимих
     * товарів у категорії проходить усі його зв'язки. Старий план малої категорії
     * натомість починає з її товарів, тож нижче цієї кількості видимих товарів він дешевший.
     * Приховані товари не рахуються: категорія з них ціною й поводиться як мала.
     */
    private const int EXISTENCE_MIN_VISIBLE_PRODUCTS = 300;

    /** @var bool Чи роздув поточний find() вибірку джойном pf. Поза find() — консервативне true. */
    private $productsValuesJoined = true;

    public function add($featureValue) {

        $featureValue = (object)$featureValue;

        if ($featureValue->value === null || $featureValue->value === '' || empty($featureValue->feature_id)) {
            return false;
        }

        $featureValue->value = trim($featureValue->value);

        if (empty($featureValue->translit)) {
            $featureValue->translit = Translit::translitAlpha($featureValue->value);
        }
        $featureValue->translit = Translit::translitAlpha($featureValue->translit);

        return parent::add($featureValue);
    }

    public function update($ids, $featureValue)
    {
        $featureValue = (object)$featureValue;

        if (!empty($featureValue->value)) {
            $featureValue->value = trim($featureValue->value);
        }

        if (empty($featureValue->translit)) {
            // Трансліту не передали: беремо наявний із бази, інакше складаємо з назви.
            if ($translit = $this->cols(['translit'])->findOne(['id' => $ids])) {
                $featureValue->translit = $translit;
            } elseif (!empty($featureValue->value)) {
                $featureValue->translit = Translit::translitAlpha($featureValue->value);
            }
        }

        if (!empty($featureValue->translit)) {
            $featureValue->translit = Translit::translitAlpha($featureValue->translit);
        }

        return parent::update($ids, $featureValue);
    }

    public function find(array $filter = [])
    {
        $this->select->groupBy([$this->getTableAlias().'.id']);

        [$existenceFilter, $productsConditions] = $this->extractProductsExistence($filter);
        if ($productsConditions !== [] && !$this->categoriesTooSmallForExistence($productsConditions)) {
            $filter = $existenceFilter;
            $this->whereProductsExist($productsConditions);
        }

        [$joinProductsValues, $joinFeatures, $joinProducts] = $this->resolveFindJoins($filter);
        $this->productsValuesJoined = $joinProductsValues;

        if ($joinProductsValues) {
            $this->select->join('LEFT', '__products_features_values AS pf', 'pf.value_id=fv.id');
        }

        // Фільтр по властивостях має відпрацювати до всіх джойнів, тому він тут.
        if (isset($filter['features'])) {
            $this->filter__features($filter['features']);
            unset($filter['features']);
        }

        if ($joinFeatures) {
            $this->select->join('LEFT', '__features AS f', 'f.id=fv.feature_id');
        }
        //$this->select->groupBy(['l.value']); // TODO: розібратися, схоже, непотрібне групування
        //$this->select->groupBy(['l.translit']);

        if ($joinProducts) {
            $this->select->join('LEFT', '__products AS p', 'p.id=pf.product_id');
        }

        try {
            return parent::find($filter);
        } finally {
            $this->productsValuesJoined = true;
        }
    }

    /**
     * Без фільтра pf роздуває вибірку, яку GROUP BY тут же схлопує назад, тож
     * джойни ставимо лише тим фільтрам, що їх читають. Фільтр із модуля може
     * спиратись на будь-який аліас, тому для нього лишаємо всі три.
     *
     * Забутий джойн не падає: Database::query() пише помилку в лог і повертає
     * false, тобто фільтр просто зникає зі сторінки.
     *
     * @param array $filter
     * @return bool[] [pf, f, p]
     */
    private function resolveFindJoins(array $filter)
    {
        foreach (array_keys($filter) as $filterName) {
            if ($this->modulesFilters->hasFilter(static::class, $filterName)) {
                return [true, true, true];
            }
        }

        // filter__price сюди не входить: він джойнить власний підзапит по fv.id
        $products = isset($filter['visible'])
            || isset($filter['in_stock'])
            || isset($filter['features']);

        // p приєднується через pf, тому товари завжди тягнуть за собою й значення
        $productsValues = $products
            || isset($filter['product_id'])
            || isset($filter['brand_id'])
            || isset($filter['have_products_in_categories'])
            || isset($filter['other_filter']);

        return [$productsValues, isset($filter['category_id']), $products];
    }

    /**
     * Старий шлях джойнить pf ⋈ p до кожного зв'язку значення й схлопує їх GROUP BY.
     * Коли у фільтрі лише умови на товар, досить знайти один підхожий товар на
     * значення, тож їх переносимо в один підзапит (whereProductsExist()).
     *
     * Модульний фільтр вимикає режим за будь-якого імені, навіть з іменем умови:
     * його SQL ядру невідомий.
     *
     * @param array $filter
     * @return array{0: array, 1: array} [решта фільтра, умови для підзапиту]
     */
    private function extractProductsExistence(array $filter): array
    {
        $legacy = [$filter, []];

        foreach (array_keys($filter) as $filterName) {
            if ($this->modulesFilters->hasFilter(static::class, $filterName)) {
                return $legacy;
            }
        }

        foreach (self::EXISTENCE_BLOCKERS as $blocker) {
            if (isset($filter[$blocker])) {
                return $legacy;
            }
        }

        $conditions = [];
        foreach (self::EXISTENCE_CONDITIONS as $condition) {
            if (!isset($filter[$condition])) {
                continue;
            }
            $conditions[$condition] = $filter[$condition];
            unset($filter[$condition]);
        }

        return [$filter, $conditions];
    }

    /**
     * Рахує видимі товари категорій фільтра: pc за індексом category_id, p за первинним ключем.
     *
     * @param array $conditions умови з extractProductsExistence()
     */
    private function categoriesTooSmallForExistence(array $conditions): bool
    {
        if (!isset($conditions['have_products_in_categories'])) {
            return false;
        }

        $select = $this->queryFactory->newSelect();
        $select->cols(['COUNT(DISTINCT sp.id) AS count'])
            ->from('__products_categories AS spc')
            ->join('INNER', '__products AS sp', 'sp.id = spc.product_id AND sp.visible = 1')
            ->where('spc.category_id IN (:size_categories)', ['size_categories' => (array)$conditions['have_products_in_categories']]);

        $this->db->query($select);

        return (int)$this->db->result('count') < self::EXISTENCE_MIN_VISIBLE_PRODUCTS;
    }

    /**
     * Усі умови стоять в одному підзапиті, бо старий шлях вимагає, щоб їх виконував
     * той самий товар. Скаляр із LIMIT, а не EXISTS: MariaDB не робить із нього
     * semi-join і лишає залежний підзапит по pfe.value_id.
     *
     * Аліаси й bind-імена не перетинаються з зовнішнім запитом: bind-и підзапиту
     * зливаються з зовнішніми, і однакове ім'я перезаписало б значення. Префікс
     * важить лише для масивів, переданих у where(): їх Aura.SqlQuery getCond()
     * підставляє через str_replace.
     *
     * @param array $conditions умови з extractProductsExistence()
     */
    private function whereProductsExist(array $conditions): void
    {
        $exists = $this->queryFactory->newSelect();
        $exists->cols(['1'])
            ->from('__products_features_values AS pfe')
            ->where('pfe.value_id = fv.id')
            ->limit(1);

        // pe лише там, де старий шлях джойнив p: інакше осиротілий pf без товару
        // поводився б не так, як раніше.
        if (isset($conditions['visible']) || isset($conditions['in_stock'])) {
            $productsCond = 'pe.id = pfe.product_id';
            if (isset($conditions['visible'])) {
                $productsCond .= ' AND pe.visible = :exv_visible';
                $exists->bindValue('exv_visible', (int)$conditions['visible']);
            }
            $exists->join('INNER', '__products AS pe', $productsCond);
        }

        if (isset($conditions['have_products_in_categories'])) {
            $exists->join('INNER', '__products_categories AS pce', 'pce.product_id = pfe.product_id AND pce.category_id IN (:exc_categories)')
                ->bindValue('exc_categories', (array)$conditions['have_products_in_categories']);
        }

        // Як і filter__in_stock, умова діє за самою присутністю ключа, значення не важить.
        if (isset($conditions['in_stock'])) {
            $exists->where('(SELECT 1 FROM __variants pve WHERE pve.product_id = pe.id AND (pve.stock IS NULL OR pve.stock > 0) LIMIT 1) = 1');
        }

        $this->select->where('(:products_exist_subquery) = 1', ['products_exist_subquery' => $exists]);
    }

    protected function filter__in_stock()
    {
        $this->select->where("(SELECT count(*)>0 FROM __variants pv WHERE pv.product_id=p.id AND (pv.stock IS NULL OR pv.stock>0) LIMIT 1) = 1");
    }
    
    public function delete($ids = null)
    {
        if (parent::delete($ids)) {
            $ids = (array)$ids;

            $this->deleteProductValue(null, $ids);
            $this->deleteAliases($ids);
        }

        return parent::delete($ids);
    }

    public function countProductsByValueId(array $valuesIds)
    {
        if (empty($valuesIds)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], [], func_get_args());
        }

        $select = $this->queryFactory->newSelect();
        $select->cols([
            'COUNT(product_id) AS count',
            'value_id',
        ])
            ->from('__products_features_values')
            ->where('value_id IN (:values_ids)', ['values_ids' => $valuesIds])
            ->groupBy(['value_id']);
        
        $this->db->query($select);
        $count = $this->db->results(null, 'value_id');

        return ExtenderFacade::execute([static::class, __FUNCTION__], $count, func_get_args());
    }

    protected function filter__product_id($productsIds)
    {
        $this->select->where('pf.product_id IN (:products_ids)')
            ->bindValue('products_ids', (array)$productsIds);
    }
    
    protected function filter__brand_id($brandsIds)
    {
        $this->select->where('pf.product_id IN (SELECT id FROM __products WHERE brand_id IN (:brands_ids))')
            ->bindValue('brands_ids', (array)$brandsIds);
    }
    
    protected function filter__features($features)
    {
        foreach ($features as $featureId=>$value) {

            $subQuery = $this->queryFactory->newSelect();
            $subQuery->from('__products_features_values AS pf')
                ->cols(['DISTINCT(pf.product_id)'])
                ->join('LEFT', '__features_values AS fv', 'fv.id=pf.value_id');

            // Аліас таблиці без мов
            $optionsPx = 'fv';
            
            if (!empty($this->lang->getLangId())) {
                $subQuery->where('lfv.lang_id=' . (int)$this->lang->getLangId())
                    ->join('LEFT', '__lang_features_values AS lfv', 'fv.id=lfv.feature_value_id');
                // Аліас таблиці з мовами
                $optionsPx = 'lfv';
            }
            
            $subQuery->where("({$optionsPx}.translit IN (:translit_features_subquery_{$featureId}) AND fv.feature_id=:feature_id_features_subquery_{$featureId})");

            $subQuery->bindValues([
                "translit_features_subquery_{$featureId}" => (array)$value,
                "feature_id_features_subquery_{$featureId}" => $featureId,
            ]);
            
            $this->select->where(
                "(fv.feature_id =:feature_id_{$featureId} OR p.id IN (:products_subquery_{$featureId}))",
                ["products_subquery_{$featureId}" => $subQuery]
            );
            $this->select->bindValue("feature_id_{$featureId}", $featureId);
        }
    }

    protected function filter__price(array $price)
    {
        $productsEntity = $this->entity->get(ProductsEntity::class);

        $productsSelect = $productsEntity->getSelect(['price' => $price, 'visible' => 1]);

        $productsSelect
            ->resetCols()
            ->resetOrderBy();

        $productsSelect
            ->join(
                'LEFT',
                '__products_features_values AS pfv',
                'pfv.product_id = '.ProductsEntity::getTableAlias().'.id'
            )
            ->cols(['pfv.value_id as product_value_id']);

        $this->select->joinSubSelect(
            'INNER',
            $productsSelect,
            __FUNCTION__.'__'.ProductsEntity::getTableAlias(),
            __FUNCTION__.'__'.ProductsEntity::getTableAlias().'.product_value_id = fv.id');

    }
    
    protected function filter__category_id($categoriesIds)
    {
        // Беремо значення тих властивостей, що призначені вказаним категоріям
        $this->select->join('INNER', '__categories_features AS cf', 'cf.feature_id=f.id AND cf.category_id IN (:category_id)')
            ->bindValue('category_id', (array)$categoriesIds);
    }

    protected function filter__have_products_in_categories($categoriesIds)
    {
        // Окреме ім'я: :category_id уже зайняв filter__category_id, і другий bind перезаписав би перший.
        $this->select->join('INNER', '__products_categories AS pc', 'pc.product_id=pf.product_id AND pc.category_id IN (:hpc_categories)')
            ->bindValue('hpc_categories', (array)$categoriesIds);
    }
    
    protected function filter__visible($visible)
    {
        $this->select->where('p.visible=:visible')
            ->bindValue('visible', (int)$visible);
    }
    
    protected function filter__other_filter($filters)
    {
        if (empty($filters)) {
            return;
        }

        if ($otherFilter = $this->executeOtherFilter($filters)) {
            $this->select->where("(" . implode(' OR ', $otherFilter) . ")");
        }
    }

    private function executeOtherFilter($filters)
    {
        $otherFilter = [];
        if (in_array("featured", $filters)) {
            $otherFilter[] = 'pf.product_id IN (SELECT id FROM __products WHERE featured=1)';
        }

        if (in_array("discounted", $filters)) {
            $otherFilter[] = '(SELECT 1 FROM __variants pv WHERE pv.product_id=pf.product_id AND pv.compare_price>pv.price LIMIT 1) = 1';
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], $otherFilter, func_get_args());
    }
    
    
    /**
     * @param array $features
     * example $features[feature_id] = [value1_id, value2_id ...]
     * Повертає лише мультимовні поля значень властивостей — для alternate на сторінці фільтра
     * @return array
     * result [
     *  lang_id => [
     *          feature1_id => [
     *              value1_id => $value1,
     *              value2_id => $value2
     *          ],
     *          feature2_id => [
     *              value3_id => $value3,
     *              value4_id => $value4
     *          ]
     *      ]
     *  ]
     */
    public function getFeaturesValuesAllLang($features = []) {
        
        if (empty($features)) {
            return [];
        }
        
        $select = $this->queryFactory->newSelect();
        $select->from('__lang_features_values AS lv')
            ->cols([
                'lv.lang_id',
                'lv.feature_value_id',
                'lv.value',
                'lv.translit',
                'fv.feature_id',
            ])
            ->join('left', '__features_values AS fv', 'fv.id = lv.feature_value_id');
        
        foreach ($features as $featureId=>$valuesIds) {
            if (!empty($valuesIds)) {
                $select->orWhere("(fv.feature_id=:feature_id_{$featureId} AND feature_value_id IN (:values_ids_{$featureId}))")
                    ->bindValues([
                        "feature_id_{$featureId}" => $featureId,
                        "values_ids_{$featureId}" => $valuesIds,
                    ]);
            }
        }
        
        $result = [];
        $this->db->query($select);
        foreach ($this->db->results() as $res) {
            $result[$res->lang_id][$res->feature_id][$res->feature_value_id] = $res;
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], $result, func_get_args());
    }
    
    public function addProductValue($productId, $valueId)
    {

        if (empty($productId) || empty($valueId)) {
            return false;
        }

        $insert = $this->queryFactory->newInsert();
        $insert->into('__products_features_values')
            ->cols([
                'product_id',
                'value_id',
            ])
            ->bindValues([
                'product_id' => $productId,
                'value_id' => $valueId,
            ])
            ->ignore();

        if ($this->db->query($insert)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
    }

    /**
     * @param array $productIds
     * @return array
     * @throws \Exception
     */
    public function getProductValuesIds(array $productIds)
    {

        if (empty($productIds)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], [], func_get_args());
        }
        
        $select = $this->queryFactory->newSelect();
        $select->from('__products_features_values')
            ->cols([
                'product_id',
                'value_id',
            ])
            ->where('product_id IN (:product_id)')
            ->bindValue('product_id', $productIds);
        
        if ($this->db->query($select)) {
            $results = $this->db->results();
            return ExtenderFacade::execute([static::class, __FUNCTION__], $results, func_get_args());
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], [], func_get_args());
    }

    public function deleteProductValue($productsIds, $valuesIds = null, $featuresIds = null)
    {
        $productIdFilter  = '';
        $valueIdFilter    = '';
        $featureIdFilter  = '';
        $featureIdJoin    = '';

        // Без жодного аргументу запит лишився б без WHERE і зніс би всі зв'язки.
        if (empty($productsIds) && empty($valuesIds) && empty($featuresIds)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
        }

        if (!empty($productsIds)) {
            $productIdFilter = "AND `pf`.`product_id` in (" . implode(',', (array)$productsIds) . ")";
        }

        if (!empty($valuesIds)) {
            $valueIdFilter = "AND `pf`.`value_id` in (" . implode(',', (array)$valuesIds) . ")";
        }

        if (!empty($featuresIds)) {
            $featureIdFilter = "AND `fv`.`feature_id` in (" . implode(',', (array)$featuresIds) . ")";
            $featureIdJoin   = "INNER JOIN `__features_values` as `fv` ON `pf`.`value_id`=`fv`.`id`";
        }

        $sql = $this->queryFactory->newSqlQuery();
        $sql->setStatement("DELETE `pf`
                                FROM `__products_features_values` as `pf`
                                    $featureIdJoin 
                                WHERE 1 
                                    $productIdFilter
                                    $valueIdFilter
                                    $featureIdFilter
                                    ");
        $this->db->query($sql);

        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    /**
     * @param array $ids
     * @throws \Exception
     */
    public function deleteAliases(array $ids): void
    {
        if (!empty($ids)) {
            $this->queryFactory->newDelete()
                ->from(FeaturesValuesAliasesValuesEntity::getTable())
                ->where('feature_value_id IN (:ids)')
                ->bindValues(['ids' => $ids])
                ->execute();
        }
    }

    protected function filter__product_keyword($keyword)
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entity->get(ProductsEntity::class);

        $productsSelect = $productsEntity->getSelect(['keyword' => $keyword, 'visible' => 1]);

        $productsSelect
            ->resetCols()
            ->resetOrderBy();

        $productsSelect
            ->join(
                'LEFT',
                '__products_features_values AS pfv',
                'pfv.product_id = '.ProductsEntity::getTableAlias().'.id'
            )
            ->cols(['pfv.value_id as product_value_id']);

        $this->select->joinSubSelect(
            'INNER',
            $productsSelect,
            __FUNCTION__.'__'.ProductsEntity::getTableAlias(),
            __FUNCTION__.'__'.ProductsEntity::getTableAlias().'.product_value_id = fv.id');
    }

    protected function filter__brand($value)
    {
        $productsEntity = $this->entity->get(ProductsEntity::class);

        $productsSelect = $productsEntity->getSelect(['brand' => $value, 'visible' => 1]);

        $productsSelect
            ->resetCols()
            ->resetOrderBy();

        // DISTINCT блокує derived merge, але дедуплікує підзапит: знімати його
        // безпечно лише поки джойн pf не роздув зовнішню вибірку.
        if (!$this->productsValuesJoined) {
            $productsSelect->distinct(false);
        }

        $productsSelect
            ->join(
                'LEFT',
                '__products_features_values AS pfv',
                'pfv.product_id = '.ProductsEntity::getTableAlias().'.id'
            )
            ->cols(['pfv.value_id as product_value_id']);

        $this->select->joinSubSelect(
            'INNER',
            $productsSelect,
            __FUNCTION__.'__'.ProductsEntity::getTableAlias(),
            __FUNCTION__.'__'.ProductsEntity::getTableAlias().'.product_value_id = fv.id');
    }

    protected function filter__selected_features($selectedFeatures)
    {
        $statements = [];
        $binds = [];

        foreach ($selectedFeatures as $featureId => $featureValuesTranslits) {
            // Номер усередині імені, а не в кінці: масиви aura підставляє через str_replace,
            // і :sel_4_translits інакше зіпсував би :sel_43_translits.
            $statements[] = "fv.feature_id = :sel_{$featureId}_id AND l.translit IN (:sel_{$featureId}_translits)";
            $binds["sel_{$featureId}_id"] = $featureId;
            $binds["sel_{$featureId}_translits"] = (array)$featureValuesTranslits;
        }

        $statement = '((' . implode(') OR (', $statements) . '))';

        $this->select->where($statement, $binds);
    }
}
