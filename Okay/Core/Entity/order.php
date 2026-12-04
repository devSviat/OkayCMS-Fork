<?php


namespace Okay\Core\Entity;


trait order
{

    /**
     * @param string $order
     * @param array $additionalData просто кастомний масив даних, який може знадобитися
     * @return $this
     */
    final public function order($order = null, array $additionalData = [])
    {
        $this->select->resetOrderBy();

        $orderFields = $this->autoOrder($order);

        // Якщо не визначили сортування, тоді застосуємо за замовчуванням
        if (empty($orderFields)) {
            $orderFields = $this->getDefaultOrderFields();
        }
        
        $orderFields = $this->customOrder($order, $orderFields, $additionalData);

        if (!empty($orderFields)) {

            $langFields = $this->getLangFields();
            $fields = $this->getFields();
            foreach ($orderFields as $k => $orderField) {
                $orderFieldName = preg_replace('~^([\w\.\-]+)?.*$~', '$1', $orderField);

                // Якщо аліас не задали раніше, додамо його зараз
                if (!str_contains($orderFieldName, '.')) {
                    $tableAlias = $this->getTableAlias();

                    // Якщо сортують за полем, яке оголошене як мультимовне, встановимо відповідний аліас
                    if (in_array($orderFieldName, $langFields)) {
                        $tableAlias = $this->lang->getLangAlias(
                            $this->getTableAlias()
                        );
                    }
                    
                    // додаємо аліас, лише якщо поле є у списку $fields або $langFields сутності
                    if (in_array($orderFieldName, $langFields) || in_array($orderFieldName, $fields)) {
                        $orderField = $tableAlias . '.' . $orderField;
                    }
                    
                    $orderFields[$k] = $orderField;
                }
            }

            $this->select->orderBy($orderFields);
        }

        return $this;
    }

    /**
     * @param string $order
     * @return array
     * "Магічне" сортування: якщо $order = 'field' або 'field_asc' або 'field_desc', то застосовується сортування за вказаним полем у вказаному напрямку
     */
    private function autoOrder($order = null)
    {
        $orderFields = [];
        $langFields = $this->getLangFields();
        $fields = $this->getFields();
        $allFields = array_merge($langFields, $fields);

        foreach ((array) $order as $orderFiled) {
            if (preg_match('~^([\w\.\-]+)(:?_(asc|desc))?$~iU', $orderFiled, $matches)
                && in_array(strtolower($matches[1]), $allFields)) {
                $field = $matches[1];
                $rotation = !empty($matches[3]) ? strtoupper($matches[3]) : 'ASC';
                $orderFields[] = $field . ' ' . $rotation;
            }
        }
        
        return $orderFields;
    }
}