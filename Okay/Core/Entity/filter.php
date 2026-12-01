<?php


namespace Okay\Core\Entity;


use Okay\Core\Modules\AbstractModuleEntityFilter;
use ReflectionClass;

trait filter
{

    /**
     * @var int
     * Кількість сутностей у списку за замовчуванням
     */
    private $entitiesLimit = 100;

    /**
     * @param array $filter
     * @return void
     * @throws \ReflectionException
     * Щоб застосувати кастомний фільтр (напр. $filter['price']),
     * потрібно в класі сутності оголосити метод filter__price($price) {...}
     * Усередині методу фільтра працюємо з екземпляром класу Aura\SqlQuery\Common\Select
     * https://github.com/auraphp/Aura.SqlQuery/blob/3.x/docs/select.md
     * @example: https://github.com/OkayCMS/Okay3/tree/example_custom_entity_filter
     */
    final protected function buildFilter($filter)
    {
        // Сортуємо фільтр відповідно до пріоритету (які індекси використовувати в першу чергу)
        $filter = $this->orderFilterByPriority($filter);
        $entityClass = new ReflectionClass(static::class);
        foreach ($filter as $filterName => $value) {
            $filterMethod = 'filter__' . $filterName;
            if ($this->modulesFilters->hasFilter(static::class, $filterName)) {
                
                // Застосовуємо фільтр із модуля
                $filterClass = $this->modulesFilters->getFilterClassName(static::class, $filterName);
                $filterMethod = $this->modulesFilters->getFilterMethod(static::class, $filterName);
                /** @var AbstractModuleEntityFilter $filterObject */
                $filterObject = new $filterClass();
                $filterObject->setSelect($this->select);
                $filterObject->$filterMethod($value, $filter);
                unset($filterObject);
                
            } elseif ($entityClass->hasMethod($filterMethod)) {
                // Застосовуємо фільтр
                $this->$filterMethod($value, $filter);
            } else {
                $this->autoFilter($filterName, $value);
            }
        }
    }

    protected function buildPagination($filter = [])
    {
        $this->select->setPaging($this->entitiesLimit);

        if (isset($filter['limit'])) {
            $this->select->setPaging(max(1, (int)$filter['limit']));
            if (empty($filter['page'])) {
                $filter['page'] = 1;
            }
        }

        if (isset($filter['page'])) {
            $this->select->page(max(1, (int)$filter['page']));
        }
    }

    /**
     * @param string $filterName
     * @param string|array $value
     * @return void
     * "Магический" фильтр, если передали $filterName и у сущности зарегистрировано такое поле, по нему пройдет фильтрация автоматически
     */
    private function autoFilter($filterName, $value)
    {
        
        if ($value === []) {
            return;
        }
        
        $langFields = $this->getLangFields();
        $fields = $this->getFields();
        $allFields = array_merge($langFields, $fields);
        
        // Якщо є фільтр за полем, додамо такий фільтр автоматично
        if (array_search($filterName, $allFields) !== false) {

            $tableAlias = $this->getTableAlias();

            // Якщо застосували фільтр за полем, яке оголошене як мультимовне, встановимо відповідний аліас
            if (in_array($filterName, $langFields)) {
                $tableAlias = $this->lang->getLangAlias(
                    $this->getTableAlias()
                );
            }
            
            if (is_array($value)) {
                $this->select->where("{$tableAlias}.{$filterName} IN (:magic_filter_{$filterName})");
            } else if ($value === null) {
                $this->select->where("{$tableAlias}.{$filterName} IS :magic_filter_{$filterName}");
            } else {
                $this->select->where("{$tableAlias}.{$filterName} = :magic_filter_{$filterName}");
            }

            $this->select->bindValue("magic_filter_" . $filterName, $value);
        }
    }
}