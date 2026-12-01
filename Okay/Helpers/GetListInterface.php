<?php


namespace Okay\Helpers;


interface GetListInterface
{
    /**
     * @param array $filter фільтр, який передасться в Entity
     * @param null $sortName назва сортування
     * @param null|false|array $excludedFields поля, які варто виключити з вибірки. null - використовувати стандартний
     * набір, false - не виключати (діставати взагалі всі поля), array - свій набір полів, які варто виключити.
     * @return array
     * @throws \Exception
     */
    
    public function getList($filter = [], $sortName = null, $excludedFields = null);

    public function getExcludeFields();
    
}