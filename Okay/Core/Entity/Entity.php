<?php


namespace Okay\Core\Entity;


use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Modules\ModulesEntitiesFilters;
use Okay\Core\QueryFactory;
use Okay\Core\QueryFactory\Select;
use Okay\Core\Config;
use Okay\Core\Database;
use Okay\Core\Languages;
use Okay\Core\EntityFactory;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;

abstract class Entity implements EntityInterface, FilterPriorityInterface
{
    
    use CRUD, lang, order, filter, entityInfo, filterPriority;

    /**
     * @var array
     * Масив полів сутності
     */
    protected static $fields;

    /**
     * @var array
     * Масив мультимовних полів сутності
     */
    protected static $langFields;

    /**
     * @var array
     * Масив додаткових полів сутності, з інших таблиць або таких, що йдуть як підзапити.
     * До них префікс таблиці не додається
     */
    protected static $additionalFields;

    /**
     * @var array
     * Масив полів, за якими відбувається текстовий пошук
     */
    protected static $searchFields;

    /**
     * @var string
     * Назва таблиці сутності, починаючи з __
     */
    protected static $table;

    /**
     * @var string
     * Використовується для зв'язку з мультимовними даними (у мовних таблицях blog_id, product_id)
     */
    protected static $langObject;

    /**
     * @var string
     * Назва мовної таблиці без __lang_
     */
    protected static $langTable;

    /**
     * @var string
     * Аліас основної таблиці
     */
    protected static $tableAlias;

    /**
     * @var array
     * Масив полів, за якими відбувається сортування за замовчуванням
     */
    protected static $defaultOrderFields;

    /**
     * @var string
     * поле, за яким може відбуватися get(), якщо id передали рядком (url, code etc...)
     */
    protected static $alternativeIdField;

    /**
     * @var array
     * Масив назв фільтрів, які потрібно виконувати в першу чергу (для використання індексів)
     */
    private $highPriorityFilters;

    /**
     * @var array
     * Масив назв фільтрів, які потрібно виконувати в останню чергу (для НЕ використання індексів)
     */
    private $lowPriorityFilters;
    
    /**
     * @var array
     * Коли потрібно діставати не всі поля сутності, можна через setSelectFields() передати масив назв колонок
     */
    private $selectFields;
    
    /** 
     * @var ServiceLocator
     */
    protected $serviceLocator;

    /**
     * @var QueryFactory
     */
    protected $queryFactory;
    
    /**
     * @var Database
     */
    protected $db;
    
    /**
     * @var Languages
     */
    protected $lang;
    
    /**
     * @var EntityFactory
     */
    protected $entity;
    
    /**
     * @var Config
     */
    protected $config;
    
    /**
     * @var Settings
     */
    protected $settings;

    /**
     * @var integer
     */
    protected $langId;
    
    /**
     * @var Select
     */
    protected $select;
    
    /**
     * @var ModulesEntitiesFilters
     */
    protected $modulesFilters;

    /**
     * @var string
     */
    protected $mappedBy = null;

    /**
     * @var bool
     */
    protected $debug = false;

    /**
     * @var bool
     */
    protected $noLimit = false;

    public function __construct()
    {
        $this->serviceLocator = ServiceLocator::getInstance();
        $this->queryFactory   = $this->serviceLocator->getService(QueryFactory::class);
        $this->db             = $this->serviceLocator->getService(Database::class);
        $this->lang           = $this->serviceLocator->getService(Languages::class);
        $this->entity         = $this->serviceLocator->getService(EntityFactory::class);
        $this->config         = $this->serviceLocator->getService(Config::class);
        $this->settings       = $this->serviceLocator->getService(Settings::class);
        $this->modulesFilters = $this->serviceLocator->getService(ModulesEntitiesFilters::class);
        $this->flush();
    }

    /**
     * @param string $order
     * @param array $orderFields масив полів, який визначило автоматичне сортування.
     * Метод може його перевизначити, і його обов'язково потрібно повернути
     * @param array $additionalData просто кастомний масив даних, який може знадобитися
     * @return array
     * Тут це метод-заглушка, якщо потрібно застосувати кастомне сортування,
     * перевизначаємо цей метод у потрібному Entity класі.
     * Там через switch case описуємо кастомні сортування
     */
    protected function customOrder($order = null, array $orderFields = [], array $additionalData = [])
    {
        // Приклад, як реалізувати кастомне сортування.
        /*switch ($order) {
            case 'some_custom_order' :
                $orderFields = [
                    'visible',
                    'name',
                ];
                break;
        }*/

        return ExtenderFacade::execute([static::class, __FUNCTION__], $orderFields, func_get_args());
    }

    public function debug()
    {
        $this->debug = true;
        return $this;
    }

    public function noLimit()
    {
        $this->noLimit = true;
        return $this;
    }
    
    public function flush()
    {
        $this->select = $this->queryFactory->newSelect();
        // Встановимо сортування за замовчуванням
        $this->order();
        $this->resetPriority();
        $this->mappedBy = null;
        $this->debug = false;
        $this->noLimit = false;
        $this->selectFields = [];
    }
    
    protected function filter__keyword($keywords)
    {
        $keywords = explode(' ', $keywords);

        $tableAlias = $this->getTableAlias();
        $langAlias = $this->lang->getLangAlias(
            $this->getTableAlias()
        );
        
        $fields = $this->getFields();
        $langFields = $this->getLangFields();
        
        $searchFields = $this->getSearchFields();
        foreach ($keywords as $keyNum=>$keyword) {
            $keywordFilter = [];
            foreach ($searchFields as $searchField) {
                $searchFieldWithAlias = $searchField;
                
                if (in_array($searchField, $fields)) {
                    $searchFieldWithAlias = $tableAlias . "." . $searchField;
                } elseif (in_array($searchField, $langFields)) {
                    $searchFieldWithAlias = $langAlias . "." . $searchField;
                }
                
                $keywordFilter[] = $searchFieldWithAlias . " LIKE :auto_keyword_{$searchField}_{$keyNum}";
                $this->select->bindValue("auto_keyword_{$searchField}_{$keyNum}", '%' . $keyword . '%');
            }
            $this->select->where('(' . implode(' OR ', $keywordFilter) . ')');
            
        }
    }

    final public function mappedBy($columnName)
    {
        if (!in_array($columnName, $this->getFields())) {
            throw new \Exception('Incorrect column name in mappedBy');
        }

        $this->mappedBy = $columnName;
        return $this;
    }
}
