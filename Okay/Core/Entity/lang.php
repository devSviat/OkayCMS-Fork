<?php


namespace Okay\Core\Entity;


trait lang
{

    /**
     * @param array $langParams
     * @return array
     * Повертає масив колонок сутності з аліасами.
     * Якщо через setSelectFields() встановили кастомний список колонок, метод поверне їх у форматі неасоціативного масиву
     */
    final public function getAllFields($langParams = [])
    {
        return array_values($this->getAllFieldsKeyLabel($langParams));
    }

    /**
     * @param array $langParams
     * @return array
     * Повертає масив колонок сутності з аліасами.
     * Якщо через setSelectFields() встановили кастомний список колонок, метод поверне їх у форматі асоціативного масиву
     * де ключем будуть імена полів без аліасів таблиць
     */
    final public function getAllFieldsKeyLabel($langParams = [])
    {
        if (!empty($this->selectFields)) {

            $fields = [];
            $langFields = [];
            $customFields = [];
            foreach ($this->selectFields as $f) {
                preg_match('~^([\w`\.]*\.)?`?(.+?)`?(:? as (.+))?$~i', $f, $matches);
                $fieldName = $matches[2];

                if (in_array($fieldName, $this->getLangFields())) {
                    $langFields[] = $f;
                } elseif (in_array($fieldName, $this->getFields())) {
                    $fields[] = $f;
                } else {
                    $customFields[] = $f;
                }
            }

            $fields = $this->getFieldsWithAlias($fields, $langParams);
            $langFields = $this->getFieldsWithAlias($langFields, $langParams);

            $fields = array_merge($fields, $customFields);

        } else {
            $fields = $this->getFieldsWithAlias($this->getFields(), $langParams);
            $langFields = $this->getFieldsWithAlias($this->getLangFields(), $langParams);
            $additional = $this->getAdditionalFields();
            $fields = array_merge($fields, $additional);
        }

        return array_merge($fields, $langFields);
    }

    /**
     * @return array
     * Метод повертає список полів сутності без аліасів таблиць, які вказуються перед ім'ям поля (Приклад: l.name => name)
     */
    final public function getAllFieldsWithoutAlias()
    {
        $allFields = $this->getAllFields();

        foreach ($allFields as &$f) {
            preg_match('~^([\w`\.]*\.)?`?(.+?)`?(:? as (.+))?$~i', $f, $matches);
            $f = $matches[4] ?? $matches[2];
        }
        unset($f);

        return $allFields;
    }

    protected function getDescription($object, $clear = true)
    {
        return $this->lang->getDescription(
            $object,
            $this->getLangFields(),
            $clear
        );
    }

    protected function actionDescription($objectId, $description, $updateLangId = null)
    {
        $this->lang->actionDescription(
            $objectId,
            $description,
            $this->getLangFields(),
            $this->getLangObject(),
            $this->getLangTable(),
            $updateLangId
        );
    }

    /**
     * @param array $fields
     * @param array $params
     * @return array
     * Метод додає аліаси для основних колонок сутності (якщо їх ще не задали)
     */
    protected function getFieldsWithAlias(array $fields, $params = [])
    {
        $result = [];

        if (is_array($fields)) {
            foreach ($fields as $field) {

                if (in_array($field, $this->getLangFields())) {
                    $tableAlias = $this->lang->getLangAlias($this->getTableAlias(), $params);
                } else {
                    $tableAlias = $this->getTableAlias();
                }

                $label = $this->removeAlias($field);
                if ($this->hasTableAlias($field)) {
                    $result[$label] = $field;
                } else {
                    $result[$label] = $tableAlias . '.' . $field;
                }
            }
        }

        return $result;
    }

    protected function removeAlias($field)
    {
        if (!preg_match('~^\w{1,5}\..+$~', $field)) {
            return $field;
        }

        return explode('.', $field)[1];
    }

    private function hasTableAlias($field) 
    {
        if (preg_match('~^\w{1,5}\..+$~', $field)) {
            return true;
        }

        return false;
    }

}