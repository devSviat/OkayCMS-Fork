<?php


namespace Okay\Core\Entity;


use Okay\Core\QueryFactory\Select;
use Okay\Core\Modules\Extender\ExtenderFacade;

trait CRUD
{

    /**
     * @param array $filter
     * @return false|string|object
     */
    public function findOne(array $filter = [])
    {
        $filter['limit'] = 1;
        
        if (!$results = $this->find($filter)) {
            return false;
        }

        $result = reset($results);
        return ExtenderFacade::execute([static::class, __FUNCTION__], $result, func_get_args());
    }

    /**
     * Цей метод краще не використовувати, у майбутньому він буде визначений як DEPRECATED
     * Замість нього використовуйте метод findOne()
     * 
     * @param $id
     * @return mixed|void|null
     */
    public function get($id)
    {
        if (empty($id)) {
            $this->flush();
            return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
        }
        
        $this->setUp();
        
        if (!is_int($id) && $this->getAlternativeIdField()) {
            $filter[$this->getAlternativeIdField()] = $id;
        } else {
            $filter['id'] = $id;
        }

        $this->buildFilter($filter);
        $this->select->cols($this->getAllFields());
        
        $this->db->query($this->select, $this->debug);

        $result = $this->getResult();
        return ExtenderFacade::execute([static::class, __FUNCTION__], $result, func_get_args());
    }

    /**
     * @param array $filter
     * @return Select
     */
    public function getSelect(array $filter = [])
    {
        $this->setUp();
        if ($this->noLimit === false) {
            $this->buildPagination($filter);
        }
        $this->buildFilter($filter);
        $this->select->cols($this->getAllFields());
        $this->select->distinct(true);

        $select = clone $this->select;
        $this->flush();
        return $select; // No ExtenderFacade
    }

    /**
     * @param array $filter
     * @return false|array
     */
    public function find(array $filter = [])
    {
        $this->setUp();
        if ($this->noLimit === false) {
            $this->buildPagination($filter);
        }
        
        $this->buildFilter($filter);
        $this->select->distinct(true);
        $this->select->cols($this->getAllFields());
        
        $this->db->query($this->customChangeSelect($this->select), $this->debug);
        
        // Отримуємо результуючі поля сутності
        $resultFields = $this->getAllFieldsWithoutAlias();
        $field = null;
        // Якщо запитували одну колонку, віддамо масив рядків, а не об'єктів
        if (count($resultFields) == 1) {
            $field = reset($resultFields);
        }

        $results = $this->getResults($field, $this->mappedBy);
        return ExtenderFacade::execute([static::class, __FUNCTION__], $results, func_get_args());
    }

    public function customChangeSelect(Select $select)
    {
        return ExtenderFacade::execute([static::class, __FUNCTION__], $select, func_get_args());
    }

    /**
     * @param array $filter
     * @return false|string
     */
    public function count(array $filter = [])
    {
        $this->setUp();
        $this->buildFilter($filter);
        $this->select->distinct(true);
        $this->select->cols(["COUNT( DISTINCT " . $this->getTableAlias() . ".id) as count"]);
        
        // Приберемо групування і сортування під час підрахунку за замовчуванням
        $this->select->resetGroupBy();
        $this->select->resetOrderBy();

        $this->db->query($this->customChangeSelect($this->select), $this->debug);

        $count = $this->getResult('count');
        return ExtenderFacade::execute([static::class, __FUNCTION__], $count, func_get_args());
    }

    public function add($object)
    {
        $object = (array)$object;
        unset($object['id']);
        
        $object = (object)$object;

        // Перевіряємо, чи є мультимовність, і забираємо описи для перекладу
        // Під час додавання запису мультимовні поля мають додатися і в основну таблицю
        $result = $this->getDescription($object, false);

        $insert = $this->queryFactory->newInsert();

        foreach ($object as $field=>$value) {
            if (strtolower((string)$value) == 'now()') {
                $insert->set($field, $value);
                unset($object->$field);
            }
        }

        // todo додавати лише колонки, які є в entity
        $insert->into($this->getTable())
            ->cols((array)$object); // todo тут потрібно зробити через bindValues

        // insertId() після невдалої вставки віддає id попередньої вставки з'єднання.
        if (!$this->db->query($insert) || !$id = $this->db->insertId()) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
        }

        $update = $this->queryFactory->newUpdate();
        if (in_array('position', $this->getFields()) && (!isset($object->position) || empty($object->position))) {
            $update->table($this->getTable())
                ->set('position', $id)
                ->where('id=:id')
                ->bindValue('id', $id);
            $this->db->query($update);
        }
        
        // todo last modify
        // Додаємо мультимовні дані
        if (!empty($result->description)) {
            $this->actionDescription($id, $result->description);
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], (int) $id, func_get_args());
    }

    public function update($ids, $object)
    {
        $ids = (array)$ids;
        // todo last modify

        $object = (array)$object;
        unset($object['id']);
        
        $object = (object)$object;
        $update = $this->queryFactory->newUpdate();

        // Перевіряємо, чи є мультимовність, і забираємо описи для перекладу
        $result = $this->getDescription($object);

        $funcAsData = false;
        foreach ($object as $field=>$value) {
            if (is_array($value) || is_object($value)) {
                unset($object->$field);
                continue;
            }

            if (strtolower((string)$value) == 'now()') {
                $update->set($field, $value);
                unset($object->$field);
                $funcAsData = true;
            }
        }

        $props = get_object_vars($object);
        if ($funcAsData === false && empty($props) && empty($result->description)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
        }

        // Раптом оновлюють лише мультимовні поля
        if ((!empty((array)$object) || $funcAsData === true) && !empty($ids)) {
            $update->table($this->getTable() . ' AS ' . $this->getTableAlias())
                ->cols((array)$object)// todo тут потрібно зробити через bindValues
                ->where($this->getTableAlias() . '.id IN (:update_entity_id)');
            $update->bindValue('update_entity_id', $ids);

            if (!$this->db->query($update)) {
                return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
            }
        }

        // Якщо є опис для перекладу. Вказуємо мову для оновлення
        if (!empty($result->description)) {
            $this->actionDescription($ids, $result->description, $this->lang->getLangId());
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    public function delete($ids)
    {
        if (empty($ids)) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], false, func_get_args());
        }
        $ids = (array)$ids;
        
        $delete = $this->queryFactory->newDelete();
        $delete->from($this->getTable())->where('id IN (:ids)');
        $delete->bindValue('ids', $ids);
        $this->db->query($delete);

        if (!empty($this->getLangTable()) && !empty($this->getLangObject())) {
            $delete = $this->queryFactory->newDelete();
            $delete->from($this->getLangTable())->where($this->getLangObject() . '_id IN (:lang_object_ids)');
            $delete->bindValue('lang_object_ids', $ids);
            $this->db->query($delete);
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], true, func_get_args());
    }

    /**
     * Метод реєструє список колонок, які потрібно дістати
     * 
     * @param array $cols
     * @return $this
     */
    public function cols(array $cols)
    {
        $this->setSelectFields($cols);
        return $this;
    }

    /**
     * Метод реєструє одну колонку, яку потрібно дістати
     * 
     * @param $colName
     * @return $this
     */
    final public function col($colName)
    {
        $defaultFields = $this->getAllDefaultFields();
        if (in_array($colName, $defaultFields)) {
            $this->setSelectFields([$colName]);
        }
        
        return $this;
    }
    
    public function getResult($field = null)
    {
        $results = $this->db->result($field);
        $this->flush();
        return $results;
    }

    public function getResults($field = null, $mapped = null)
    {
        $results = $this->db->results($field, $mapped);
        $this->flush();
        return $results;
    }

    protected function setUp()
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
    }
    
}