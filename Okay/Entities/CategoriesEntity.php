<?php


namespace Okay\Entities;


use Okay\Core\Entity\Entity;
use Okay\Core\Image;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Translit;

class CategoriesEntity extends Entity
{
    private $allCategories;
    private $categoriesTree;
    private $filteredCategoryIds = [];

    protected static $fields = [
        'id',
        'parent_id',
        'url',
        'image',
        'position',
        'visible',
        'show_table_content',
        'external_id',
        'level_depth',
        'last_modify',
        'created',
        'on_main',
    ];

    protected static $langFields = [
        'name',
        'name_h1',
        'auto_h1',
        'meta_title',
        'meta_keywords',
        'meta_description',
        'annotation',
        'description',
        'auto_meta_title',
        'auto_meta_keywords',
        'auto_meta_desc',
        'auto_description',
        'auto_annotation',
    ];

    protected static $additionalFields = [
        'r.slug_url',
    ];

    protected static $searchFields = [];

    protected static $defaultOrderFields = [
        'parent_id',
        'position',
    ];

    protected static $table = '__categories';
    protected static $langObject = 'category';
    protected static $langTable = 'categories';
    protected static $tableAlias = 'c';

    public function flush()
    {
        $this->filteredCategoryIds = [];
        parent::flush();
    }

    public function getCategoriesTree()
    {
        if (empty($this->categoriesTree)) {
            $this->initCategories();
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], $this->categoriesTree, func_get_args());
    }

    public function get($id)
    {
        if (empty($this->categoriesTree)) {
            $this->initCategories();
        }

        if (is_int($id) && array_key_exists(intval($id), $this->allCategories)) {
            $category = $this->allCategories[intval($id)];
            return ExtenderFacade::execute([static::class, __FUNCTION__], $category, func_get_args());
        }

        // Нечутливо до регістру — як у решти сутностей, які шукають SQL-ом у
        // utf8mb4_general_ci. mb_strtolower, а не strcasecmp: url буває кириличним.
        if (is_string($id)) {
            $needle = mb_strtolower($id, 'UTF-8');
            foreach ($this->allCategories as $category) {
                if (mb_strtolower((string)$category->url, 'UTF-8') === $needle) {
                    return ExtenderFacade::execute([static::class, __FUNCTION__], $this->get((int)$category->id), func_get_args());
                }
            }
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

    public function add($category)
    {
        $category = (object) $category;
        $category->level_depth = $this->determineLevelDepth($category);

        /** @var Translit $translit */
        $translit = $this->serviceLocator->getService(Translit::class);
        if (empty($category->url)) {
            $category->url = $translit->translit($category->name);
            $category->url = str_replace('.', '', $category->url);
        }

        $category->url = preg_replace("/[\s]+/ui", '', $category->url);

        while ($this->get((string)$category->url)) {
            if (preg_match('/(.+)([0-9]+)$/', $category->url, $parts)) {
                $category->url = $parts[1].''.($parts[2]+1);
            } else {
                $category->url = $category->url.'2';
            }
        }

        $id = parent::add($category);
        unset($this->categoriesTree);
        unset($this->allCategories);
        return $id;
    }

    public function update($ids, $category)
    {
        $category = (object) $category;

        // Під час оновлення категорії не оновлюємо рівень вкладеності, якщо його неможливо коректно визначити
        if (($levelDepth = $this->determineLevelDepth($category)) !== false) {
            $category->level_depth = $levelDepth;
        }

        parent::update($ids, $category);
        unset($this->categoriesTree);
        unset($this->allCategories);

        /** @var RouterCacheEntity $routerCacheEntity */
        $routerCacheEntity = $this->entity->get(RouterCacheEntity::class);
        $routerCacheEntity->deleteWrongCache();

        return true;
    }

    public function find(array $filter = [])
    {
        if (empty($this->categoriesTree)) {
            $this->initCategories();
        }

        if (empty($filter)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], $this->allCategories, func_get_args());
        }

        $this->buildFilter($filter);
        $matchedCategories = [];
        foreach ($this->filteredCategoryIds as $id) {
            if (isset($this->allCategories[$id])) {
                $matchedCategories[$id] = $this->allCategories[$id];
            }
        }

        $this->flush();
        return ExtenderFacade::execute([static::class, __FUNCTION__], $matchedCategories, func_get_args());
    }

    public function findOne(array $filter = [])
    {
        if (empty($this->categoriesTree)) {
            $this->initCategories();
        }

        if (empty($filter)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], reset($this->allCategories), func_get_args());
        }

        $this->buildFilter($filter);
        foreach ($this->filteredCategoryIds as $id) {
            if (isset($this->allCategories[$id])) {
                $this->flush();
                return ExtenderFacade::execute([static::class, __FUNCTION__], $this->allCategories[$id], func_get_args());
            }
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
    }

    public function delete($ids)
    {
        /** @var Image $imageCore */
        $imageCore = $this->serviceLocator->getService(Image::class);

        $ids = (array)$ids;
        foreach ($ids as $id) {
            $category = $this->get((int)$id);
            if ($category === false && empty($category->children)) {
                continue;
            }

            foreach ($category->children as $cId) {
                $imageCore->deleteImage(
                    $cId,
                    'image',
                    self::class,
                    $this->config->original_categories_dir,
                    $this->config->resized_categories_dir
                );
            }

            $select = $this->queryFactory->newSelect();
            $select->from('__products_categories')
                ->cols(['product_id'])
                ->where('category_id IN (:category_id)')
                ->bindValue('category_id', $category->children);

            $this->db->query($select);
            //Отримаємо товари, для яких потрібно буде оновити інформацію про головні категорії
            $productIds = $this->db->results('product_id');

            $delete = $this->queryFactory->newDelete();
            $delete->from('__products_categories')
                ->where('category_id IN (:category_id)')
                ->bindValue('category_id', $category->children);

            $this->db->query($delete);
            //Оновимо інформацію про головну категорію
            $this->updateMainProductsCategory($productIds);

            $SEOFilterPatternsEntity = $this->entity->get(SEOFilterPatternsEntity::class);

            $patternsIds = $SEOFilterPatternsEntity->cols(['id'])->find(['category_id' => $category->children]);
            $SEOFilterPatternsEntity->delete($patternsIds);

            parent::delete($category->children);
        }

        unset($this->categoriesTree);
        unset($this->allCategories);

        /** @var RouterCacheEntity $routerCacheEntity */
        $routerCacheEntity = $this->entity->get(RouterCacheEntity::class);
        $routerCacheEntity->deleteWrongCache();

        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    //Оновлення інформації про головну категорію товару
    public function updateMainProductsCategory($productsIds)
    {
        $productsIds = (array)$productsIds;
        if (empty($productsIds)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
        }

        $sql = $this->queryFactory->newSqlQuery();
        $sql->setStatement("UPDATE __products p
                          LEFT JOIN __products_categories pc ON p.id = pc.product_id AND pc.position=(SELECT MIN(position) FROM __products_categories WHERE product_id=p.id LIMIT 1)
                          SET p.main_category_id = pc.category_id
                          WHERE p.id IN (:products_ids)");
        $sql->bindValue('products_ids', $productsIds);
        $this->db->query($sql);

        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    public function addProductCategory($productId, $categoryId, $position = 0)
    {
        $this->update($categoryId, ['last_modify' => 'now()']);

        $insert = $this->queryFactory->newInsert();
        $insert->into('__products_categories')
            ->cols([
                'product_id',
                'category_id',
                'position',
            ])
            ->bindValues([
                'product_id' => $productId,
                'category_id' => $categoryId,
                'position' => $position,
            ])
            ->ignore();

        $this->db->query($insert);

        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    public function deleteProductCategory($productsIds, $categoriesIds = [])
    {
        if (empty($productsIds)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
        }

        $productsIds = (array) $productsIds;
        $categoriesIds = (array) $categoriesIds;

        $delete = $this->queryFactory->newDelete()
            ->from('__products_categories')
            ->where('product_id IN(:products_ids)')
            ->bindValue('products_ids', $productsIds);

        if (empty($categoriesIds)) {
            $this->db->query($delete);
            return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
        }

        $delete->where('category_id IN(:categories_ids)')
            ->bindValue('categories_ids', $categoriesIds);

        $this->db->query($delete);
        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    /*Вибираємо категорії певного товару*/
    public function getProductCategories($productsIds = [])
    {
        $select = $this->queryFactory->newSelect();
        $select->from('__products_categories')
            ->cols([
                'product_id',
                'category_id',
                'position',
            ])
            ->orderBy(['position']);

        if (!empty($productsIds)) {
            $select->where('product_id IN (:product_id)')
                ->bindValue('product_id', (array)$productsIds);
        }

        $this->db->query($select);
        $results = $this->db->results();
        return ExtenderFacade::execute([static::class, __FUNCTION__], $results, func_get_args());
    }

    /*Вибірка категорій яндекс маркету*/
    public function getMarket($query = '')
    {
        $query = mb_strtolower($query);
        $marketCats = [];
        $file = 'files/downloads/market_categories.csv';
        if (file_exists($file)) {
            $f = fopen($file, 'r');
            fgetcsv($f, 0, '^', '"', '');
            while (!feof($f)) {
                $line = fgetcsv($f, 0, '^', '"', '');
                if (empty($query) || str_contains(mb_strtolower($line[0]), $query)) {
                    $marketCats[] = $line[0];
                }
            }
            fclose($f);
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], $marketCats, func_get_args());
    }

    protected function filter__id($ids)
    {
        $ids = (array)$ids;
        $this->filteredCategoryIds = array_merge($this->filteredCategoryIds, $ids);
        $this->filteredCategoryIds = array_unique($this->filteredCategoryIds);
    }

    protected function filter__product_id($ids)
    {
        $ids = (array)$ids;
        $select = $this->queryFactory->newSelect();
        $select->cols(['category_id'])
            ->from('__products_categories')
            ->where('product_id IN (:products_ids)');
        $select->bindValue('products_ids', $ids);

        if (!empty($this->filteredCategoryIds)) {
            $select->where('category_id IN (:category_id)')->bindValue('category_id', $this->filteredCategoryIds);
        }

        $this->db->query($select);

        $categoriesIds = $this->db->results('category_id');
        $this->filteredCategoryIds = array_merge($this->filteredCategoryIds, $categoriesIds);
        $this->filteredCategoryIds = array_unique($this->filteredCategoryIds);
    }

    protected function filter__brand_id($brandsIds, &$filter)
    {
        $brandsIds = (array)$brandsIds;
        $select = $this->queryFactory->newSelect();
        $select->cols(['pc.category_id'])
            ->from('__products_categories AS pc')
            ->join('INNER', '__products p', 'p.id=pc.product_id AND p.brand_id in (:brands_ids) AND p.visible=1')
            ->join('LEFT', '__categories c', 'c.id=pc.category_id')
            ->groupBy(['pc.category_id'])
            ->orderBy([
                'c.parent_id',
                'c.position',
            ]);
        $select->bindValue('brands_ids', $brandsIds);

        if (!empty($this->filteredCategoryIds)) {
            $select->where('pc.category_id IN (:category_id)')->bindValue('category_id', $this->filteredCategoryIds);
        }

        if (isset($filter['category_visible'])) {
            $select->where('c.visible=:visible')
                ->bindValue('visible', (int)$filter['category_visible']);
            unset($filter['category_visible']);
        }

        $this->db->query($select);

        $categoriesIds = $this->db->results('category_id');

        $this->filteredCategoryIds = array_merge($this->filteredCategoryIds, $categoriesIds);
        $this->filteredCategoryIds = array_unique($this->filteredCategoryIds);
    }

    public function initCategories()
    {
        $categories = $this->getAllCategoriesFromDb();

        $tree = new \stdClass();
        $tree->subcategories = [];

        // Вказівники на вузли дерева
        $pointers = [];
        $pointers[0] = &$tree;
        $pointers[0]->path = [];
        $pointers[0]->level = 0;

        $finish = false;
        // Не закінчуємо, поки не закінчаться категорії або поки жодну з тих, що залишилися, нікуди приткнути
        while (!empty($categories) && !$finish) {
            $flag = false;
            // Проходимо всі вибрані категорії
            foreach ($categories as $k => $category) {
                if (isset($pointers[$category->parent_id])) {
                    // У дерево категорій (через вказівник) додаємо поточну категорію
                    $pointers[$category->id] = $pointers[$category->parent_id]->subcategories[$category->id] = $category;

                    // Шлях до поточної категорії
                    $curr = $pointers[$category->id];
                    $pointers[$category->id]->path = array_merge((array)$pointers[$category->parent_id]->path, [$curr]);

                    // Шлях до поточної категорії у вигляді рядка
                    $pathUrl = [];
                    foreach ((array)$pointers[$category->id]->path as $singleCategoryInPath) {
                        $pathUrl[] = $singleCategoryInPath->url;
                    }
                    $pointers[$category->id]->path_url = implode('/', $pathUrl);

                    // Рівень вкладеності категорії
                    $pointers[$category->id]->level = 1+$pointers[$category->parent_id]->level;

                    // Прибираємо використану категорію з масиву категорій
                    unset($categories[$k]);
                    $flag = true;
                }
            }
            if (!$flag) $finish = true;
        }

        // Для кожної категорії дізнаємося id усіх її діток
        $ids = array_reverse(array_keys($pointers));
        foreach ($ids as $id) {
            if ($id>0) {
                $pointers[$id]->children[] = $id;

                if (isset($pointers[$pointers[$id]->parent_id]->children)) {
                    $pointers[$pointers[$id]->parent_id]->children = array_merge($pointers[$id]->children, $pointers[$pointers[$id]->parent_id]->children);
                } else {
                    $pointers[$pointers[$id]->parent_id]->children = $pointers[$id]->children;
                }
            }
        }
        unset($pointers[0]);
        unset($ids);

        $categoriesIdsWithProducts = [];

        // EXISTS зупиняється на першому товарі категорії, а не матеріалізує
        // рядок на кожну пару (категорія × товар) по всьому каталогу.
        // Підзапит без AS/ON навмисно: Aura квотує вміст where() і на
        // "AS alias ON" ламає лапки, віддаючи невалідний SQL без помилки.
        $select = $this->queryFactory->newSelect()
            ->cols(['c.id AS category_id'])
            ->from(CategoriesEntity::getTable() . ' AS c')
            ->where('c.visible = 1')
            ->where(
                'EXISTS (SELECT 1 FROM __products_categories pc, '
                . ProductsEntity::getTable() . ' p'
                . ' WHERE p.id = pc.product_id AND p.visible = 1'
                . ' AND pc.category_id = c.id)'
            );

        foreach ($select->results('category_id') as $result) {
            $categoriesIdsWithProducts[$result] = $result;
        }

        $hasProductsCategoriesIds = [];
        foreach ($pointers as &$pointer) {

            if (isset($categoriesIdsWithProducts[$pointer->id])) {
                $hasProductsCategoriesIds[] = $pointer->id;
            }
            $pointer->has_products = false;
        }
        unset($pointer);

        foreach ($hasProductsCategoriesIds as $id) {
            foreach ($pointers[$id]->path as &$c) {
                $c->has_products = true;
            }
        }
        unset($c);

        $this->categoriesTree = $tree->subcategories;
        $this->allCategories = $pointers;
    }

    private function getAllCategoriesFromDb()
    {
        // Підключаємо мовну таблицю
        $langQuery = $this->lang->getQuery(
            $this->getTableAlias(),
            $this->getLangTable(),
            $this->getLangObject()
        );

        $this->select->from($this->getTable() . ' AS ' . $this->getTableAlias());
        if (!empty($langQuery['join'])) {
            $this->select->join('LEFT', $langQuery['join'], $langQuery['cond']);
        }

        $this->select->leftJoin(RouterCacheEntity::getTable() . ' AS r', 'r.url=c.url AND r.type="category"');

        $this->select->cols($this->getAllFields());
        $this->db->query($this->select);

        $resultFields = $this->getAllFieldsWithoutAlias();
        $field = null;

        if (count($resultFields) == 1) {
            $field = reset($resultFields);
        }

        $categories = $this->db->results($field);
        $this->flush();
        return ExtenderFacade::execute([static::class, __FUNCTION__], $categories, func_get_args());
    }

    private function determineLevelDepth($category)
    {
        if (!property_exists($category, 'parent_id')) {
            return false;
        }

        if (empty($this->categoriesTree)) {
            $this->initCategories();
        }

        if (empty($category->parent_id)) {
            return 1;
        }

        $parentCategory = $this->allCategories[$category->parent_id];
        return $parentCategory->level + 1;
    }

    public function duplicate($categoryId, $parentId)
    {
        $categoryId = (int)$categoryId;
        $category = $this->get((int)$categoryId);

        //Запам'ятовуємо поточну позицію, на неї стане новий запис
        $position = $category->position;

        $newCategory = new \stdClass();

        $fields = array_merge($this->getFields(), $this->getLangFields());

        foreach ($fields as $field) {
            if (property_exists($category, $field)) {
                $newCategory->$field = $category->$field;
            }
        }
        unset($newCategory->id);
        unset($newCategory->url);

        $newCategory->parent_id = $parentId;
        $newCategoryId = $this->add($newCategory);

        // Зсуваємо категорії вперед і вставляємо копію на сусідню позицію
        $update = $this->queryFactory->newUpdate();
        $update->table('__categories')
            ->set('position', 'position+1')
            ->where('position>=:position')
            ->bindValue('position', $category->position);
        $this->db->query($update);

        $update = $this->queryFactory->newUpdate();
        $update->table('__categories')
            ->set('position', ':position')
            ->where('id=:id')
            ->bindValues([
                'position' => $position,
                'id' => $newCategoryId,
            ]);
        $this->db->query($update);

        if (!empty($category->subcategories)) {
            foreach ($category->subcategories as $subcategory) {
                $this->duplicate($subcategory->id, $newCategoryId);
            }
        }

        $this->multiDuplicateCategory($categoryId, $newCategoryId);
        return $newCategoryId;
    }

    private function multiDuplicateCategory($categoryId, $newCategoryId)
    {
        $langId = $this->lang->getLangId();
        if (!empty($langId)) {

            /** @var LanguagesEntity $langEntity */
            $langEntity = $this->entity->get(LanguagesEntity::class);

            $languages = $langEntity->find();
            $categoryLangFields = $this->getLangFields();

            foreach ($languages as $language) {
                if ($language->id != $langId) {
                    $this->lang->setLangId($language->id);

                    if (!empty($categoryLangFields)) {
                        $sourceCategory = $this->get((int)$categoryId);
                        $destinationCategory = new \stdClass();
                        foreach ($categoryLangFields as $field) {
                            $destinationCategory->{$field} = $sourceCategory->{$field};
                        }
                        $this->update($newCategoryId, $destinationCategory);
                    }

                    $this->lang->setLangId($langId);
                }
            }
        }
    }

    public function filter__product_keyword($keyword)
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entity->get(ProductsEntity::class);

        $productsSelect = $productsEntity->getSelect(['keyword' => $keyword, 'visible' => 1]);
        $categoryIds = $productsSelect
            ->join('LEFT', '__products_categories AS pc', 'pc.product_id = p.id')
            ->resetCols()
            ->resetOrderBy()
            ->cols(['pc.category_id'])
            ->results('category_id');

        $this->filteredCategoryIds = array_merge($this->filteredCategoryIds, $categoryIds);
    }
}