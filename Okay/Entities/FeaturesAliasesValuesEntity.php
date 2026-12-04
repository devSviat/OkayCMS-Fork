<?php


namespace Okay\Entities;


use Okay\Core\Entity\Entity;

/**
 * клас працює зі значеннями синонімів властивостей
 * Клас \Okay\Entities\FeaturesAliases працює з аліасами, він задає "Давальний відмінок", "множина"...
 * Клас FeaturesAliasesValues працює зі значеннями синонімів для властивостей "кольору", "кольори"...
 */
class FeaturesAliasesValuesEntity extends Entity
{
    protected static $fields = [
        'id',
        'feature_alias_id',
        'feature_id'
    ];

    protected static $langFields = [
        'value',
    ];
    
    protected static $additionalFields = [
        'fa.variable',
    ];

    protected static $table = '__features_aliases_values';
    protected static $langObject = 'feature_alias_value';
    protected static $langTable = 'features_aliases_values';
    protected static $tableAlias = 'f';

    public function find(array $filter = [])
    {
        $this->select->join('LEFT', '__features_aliases AS fa', 'fa.id=f.feature_alias_id');
        return parent::find($filter);
    }

}