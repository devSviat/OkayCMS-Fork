<?php


namespace Okay\Core\Entity;


interface EntityInterface
{
    
    /**
     * @param $id
     * @return object|false
     * Отримати одну конкретну сутність за id або url
     */
    public function get($id);

    /**
     * @param array $filter
     * @return array
     * Пошук сутностей відповідно до фільтра
     */
    public function find(array $filter = []);
    
    /**
     * @param array $filter
     * @return object|false
     * Пошук однієї сутності відповідно до фільтра.
     * Метод повертає один кортеж даних
     */
    public function findOne(array $filter = []);

    /**
     * @param string $order
     * @param array $additionalData кастомний масив даних, який може знадобитися в методі
     * @return self
     * 
     */
    public function order($order, array $additionalData = []);

    /**
     * @param array $cols
     * @return self
     * Метод приймає масив колонок, які потрібно дістати.
     * Може згодитися, коли потрібні не всі колонки
     */
    public function cols(array $cols);

    /**
     * @param array $filter
     * @return int
     * Підрахунок сутностей відповідно до фільтра
     */
    public function count(array $filter = []);

    /**
     * @param object|array $object
     * @return int|false
     * Додавання сутності
     */
    public function add($object);

    /**
     * @param int|array $ids
     * @param object|array $object
     * @return bool
     * Оновлення сутності
     */
    public function update($ids, $object);

    /**
     * @param array $ids
     * @return bool
     * Видалення сутності
     */
    public function delete($ids);

    /**
     * @return void
     * Скидання стану пошуку сутності
     */
    public function flush();

    /**
     * @return self
     * @param $columnName
     * Встановлення колонки, за якою потрібно робити мапінг
     */
    public function mappedBy($columnName);
}
