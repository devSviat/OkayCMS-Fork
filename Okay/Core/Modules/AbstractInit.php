<?php


namespace Okay\Core\Modules;


use Okay\Admin\Controllers\IndexAdmin;
use Okay\Core\DesignBlocks;
use Okay\Core\Discounts;
use Okay\Core\Entity\Entity;
use Okay\Core\EntityFactory;
use Okay\Core\Image;
use Okay\Core\Managers;
use Okay\Core\Scheduler\Schedule;
use Okay\Core\Scheduler\Scheduler;
use Okay\Core\ServiceLocator;
use Okay\Core\TemplateConfig\FrontTemplateConfig;
use Okay\Entities\ModulesEntity;
use Okay\Core\ManagerMenu;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Psr\Log\LoggerInterface;

abstract class AbstractInit
{
    private $allowedTypes = [
        MODULE_TYPE_PAYMENT,
        MODULE_TYPE_DELIVERY,
        MODULE_TYPE_XML,
    ];

    /** @var EntityFactory */
    private $entityFactory;

    /** @var Module */
    private $module;
    
    /** @var Managers */
    private $managers;
    
    /** @var ModulesEntitiesFilters */
    private $entitiesFilters;

    /** @var EntityMigrator */
    private $entityMigrator;

    /** @var UpdateObject */
    private $updateObject;

    /** @var ExtenderFacade */
    private $extenderFacade;

    /** @var ManagerMenu */
    private $managerMenu;

    /** @var Image */
    private $image;

    /** @var FrontTemplateConfig */
    private $frontTemplateConfig;

    /** @var Discounts */
    private $discounts;

    /** @var Scheduler */
    private $scheduler;

    /** @var int id модуля в базі */
    private $moduleId;
    private $vendor;
    private $moduleName;
    
    /** @var array Список зареєстрованих контролерів адмінки */
    private $backendControllers = [];
    
    public function __construct($moduleId, $vendor, $moduleName)
    {
        if (!is_int($moduleId)) {
            throw new \Exception('"$moduleId" must be integer');
        }
        
        $serviceLocator            = ServiceLocator::getInstance();
        $this->entityFactory       = $serviceLocator->getService(EntityFactory::class);
        $this->entityMigrator      = $serviceLocator->getService(EntityMigrator::class);
        $this->module              = $serviceLocator->getService(Module::class);
        $this->managers            = $serviceLocator->getService(Managers::class);
        $this->entitiesFilters     = $serviceLocator->getService(ModulesEntitiesFilters::class);
        $this->updateObject        = $serviceLocator->getService(UpdateObject::class);
        $this->extenderFacade      = $serviceLocator->getService(ExtenderFacade::class);
        $this->managerMenu         = $serviceLocator->getService(ManagerMenu::class);
        $this->image               = $serviceLocator->getService(Image::class);
        $this->frontTemplateConfig = $serviceLocator->getService(FrontTemplateConfig::class);
        $this->discounts           = $serviceLocator->getService(Discounts::class);
        $this->scheduler           = $serviceLocator->getService(Scheduler::class);
        $this->moduleId            = $moduleId;
        $this->vendor              = $vendor;
        $this->moduleName          = $moduleName;
    }

    /**
     * Метод, який викликається під час встановлення модуля
     */
    abstract public function install();

    /**
     * Метод, який викликається для кожного модуля під час кожного запуску системи
     */
    abstract public function init();

    /**
     * Відпрацьовує під час встановлення модуля і задає йому статус системного, що означає відсутність його у списку модулів для менеджерів
     * у яких недостатньо прав на перегляд модулів цього типу
     */
    protected function setSystem()
    {
        /** @var ModulesEntity $modulesEntity */
        $modulesEntity = $this->entityFactory->get(ModulesEntity::class);
        $modulesEntity->update($this->moduleId, ['system' => 1]);
    }
    
    /**
     * Реєстрація блоку в адмінці. Щоб дізнатися ім'я блоку, до якого хочете зачепитися,
     * потрібно в конфігу ввімкнути директиву dev_mode = true,
     * зайти в адмінку на потрібну сторінку, і можна буде побачити червоні лейбли, при наведенні на них мишкою
     * вони підсвічують область дії блоку.
     * Усі дані з вашого tpl файлу підставлятимуться в кінець виділеного блоку.
     *
     * @param string $blockName назва блоку
     * @param string $blockTplFile ім'я tpl файлу блоку з директорії /backend/design/html модуля
     * @param callable $callback ф-ція, яку потрібно викликати перед відмальовуванням шортблоку. Може використовуватися для 
     * передачі в дизайн даних, потрібних для відмальовування шортблоку. Можна вказувати як аргументи із зазначенням 
     * type hint Services, Entities etc.
     * @throws \Exception
     */
    protected function addBackendBlock($blockName, $blockTplFile, $callback = null)
    {
        $blockTplFile = pathinfo($blockTplFile, PATHINFO_BASENAME);
        $blockTplFile = $this->module->getModuleDirectory($this->vendor, $this->moduleName) . 'Backend/design/html/' . $blockTplFile;
        $this->addDesignBlock($blockName, $blockTplFile, $callback);
    }

    /**
     * Реєстрація блоку в дизайні клієнтського шаблону. Щоб дізнатися ім'я блоку, до якого хочете зачепитися,
     * потрібно в конфігу ввімкнути директиву dev_mode = true,
     * зайти в клієнтську частину сайту на потрібну сторінку, і можна буде побачити червоні лейбли, при наведенні на них мишкою
     * вони підсвічують область дії блоку.
     * Усі дані з вашого tpl файлу підставлятимуться в кінець виділеного блоку.
     *
     * @param string $blockName назва блоку
     * @param string $blockTplFile ім'я tpl файлу блоку з директорії /design/html модуля
     * @param callable $callback ф-ція, яку потрібно викликати перед відмальовуванням шортблоку. Може використовуватися для
     * передачі в дизайн даних, потрібних для відмальовування шортблоку. Можна вказувати як аргументи із зазначенням
     * type hint Services, Entities etc.
     * @throws \Exception
     */
    protected function addFrontBlock($blockName, $blockTplFile, $callback = null)
    {
        $blockTplFile = pathinfo($blockTplFile, PATHINFO_BASENAME);
        $themeModuleHtmlDir = __DIR__.'/../../../design/'.$this->frontTemplateConfig->getTheme().'/modules/'.$this->vendor.'/'.$this->moduleName.'/html/';
        if (file_exists($themeModuleHtmlDir.$blockTplFile)) {
            $blockTplFile = $themeModuleHtmlDir.$blockTplFile;
        } else {
            $blockTplFile = $this->module->getModuleDirectory($this->vendor, $this->moduleName) . 'design/html/' . $blockTplFile;
        }

        $this->addDesignBlock($blockName, $blockTplFile, $callback);
    }
    
    /**
     * Метод розширює колекцію об'єктів, доступну для використання у файлі ajax/update_object.php,
     * який оновлює визначену за аліасом сутність за допомогою AJAX запиту з адмін-панелі сайту
     *
     * @param $alias - унікальний псевдонім, який ідентифікує сутність (вказується в атрибуті data-controller="аліас" тегу в адмін-панелі)
     * @param $permission - права доступу до псевдоніма для менеджера
     * @param $entityClassName - повне ім'я сутності, яка буде оновлюватися
     * @throws \Exception
     */
    protected function extendUpdateObject($alias, $permission, $entityClassName)
    {
        $this->updateObject->register($alias, $permission, $entityClassName);
    }

    /**
     * @param string $originalImgDirDirective назва директиви конфігу, яка містить шлях до директорії оригіналів зображень
     * @param string $resizedImgDirDirective назва директиви конфігу, яка містить шлях до директорії нарізок зображень
     * @throws \Exception
     */
    protected function addResizeObject($originalImgDirDirective, $resizedImgDirDirective)
    {
        $this->image->addResizeObject($originalImgDirDirective, $resizedImgDirDirective);
    }
    
    /**
     * Цей метод дозволяє розширювати меню адмін-панелі шляхом додавання нових пунктів меню в нього
     *
     * @param $firstLevelName - лейбл кореневого пункту меню. Якщо вказати наявний, то пункти меню другого рівня додаватимуться в кінець списку всередині наявного пункту меню
     * @param $menuItemsByControllers - асоціативний масив з лейблами пунктів меню як ключем і відповідними їм контролерами як значеннями
     * @param $icon - шлях до файлу відносно папки Backend модуля або текст svg картинки
     * @throws \Exception
     *
     * @example $this->extendBackendMenu('first_level_menu_name', [
            'lang_name_menu_item_1' => ['SomeOneAdmin'],
            'lang_name_menu_item_2' => ['SomeTwoAdmin', 'SomeThreeAdmin'],
        ], 'icon');
     */
    protected function extendBackendMenu($firstLevelName, array $menuItemsByControllers, $icon = null)
    {
        $moduleDirectory = $this->module->getModuleDirectory($this->vendor, $this->moduleName);

        foreach($menuItemsByControllers as $item => $controllers) {
            foreach($controllers as $key => $controller) {
                $menuItemsByControllers[$item][$key] = $this->module->getBackendControllerName($this->vendor, $this->moduleName, $controller);
            }
        }

        if (!empty($icon) && is_file($moduleDirectory.$icon)) {
            $icon = $moduleDirectory.$icon;
        }

        $this->managerMenu->extendMenu($firstLevelName, $menuItemsByControllers, $icon);
    }

    /**
     * Додавання елемента меню швидкого редагування для адміністратора.
     * 
     * @param string $dataProperty data атрибут, який має бути в html елемента, і при наведенні на який буде
     * відкриватися це меню
     * @param array ...$menuItems масив описів посилань меню
     * 
     * @example $this->extendBackendMenu('property', [
            'controller' => 'Vendor.Module.Controller',
            'translation' => 'translation_var_add',
        ], [
            'controller' => 'Vendor.Module.Controller',
            'translation' => 'translation_var_edit',
            'params' => [
                'id' => 'id',
            ],
            'action' => 'edit',
        ]);
     * При наведенні на елемент з атрибутом data-property="1" будуть побудовані посилання на додавання сутності через 
     * контролер Vendor.Module.Controller і на редагування з GET параметром id=1 (указаним у data-property).
     */
    protected function addFastMenuItem($dataProperty, ...$menuItems)
    {
        call_user_func_array([$this->managerMenu, 'addFastMenuItem'], array_merge([$dataProperty], $menuItems));
    }

    /**
     * Цей метод реєструє новий обробник для розширення класів ядра.
     * Підхоплює результат роботи вказаного методу класу системи
     * і навішує на нього постобробку. Якщо ж на цей метод ядра вже навішені
     * подібні обробки, то вони виконаються в порядку реєстрації модулів,
     * і кожен наступний працює з результатами, отриманими від попереднього обробника.
     *
     * Рекомендується в цьому методі реєструвати виключно чисті функції, у яких
     * відсутня інтеграційна логіка.
     *
     * Для процедур слід використовувати метод AbstractInit::registerQueueHandler
     *
     * @param $expandable - ['class' => Ім'я_Класу_Що_Розширюється, 'method' => Метод_Класу_Що_Розширюється]
     * @param $extension - ['class' => Ім'я_Класу_Розширення, 'method' => Метод_Розширення]
     * @throws \Exception
     */
    protected function registerChainExtension($expandable, $extension)
    {
        $this->extenderFacade->newChainExtension($expandable, $extension);
    }

    /**
     * Метод працює аналогічно AbstractInit::registerChainHandler, за винятком того, що
     * зареєстровані в ньому обробники не модифікують вхідні дані, а лише працюють
     * з даними, які були перетворені всіма виконавцями AbstractInit::registerChainHandler,
     * прив'язаними до вказаного методу класу ядра; якщо ж таких обробників немає, то як
     * дані приймається неперетворене значення, яке повертає метод
     *
     * Рекомендується в цьому методі реєструвати процедури, для функцій із поверненими значеннями
     * слід використовувати AbstractInit::registerChainHandler
     *
     * @param $expandable ['class' => Ім'я_Класу_Що_Розширюється, 'method' => Метод_Класу_Що_Розширюється]
     * @param $extension ['class' => Ім'я_Класу_Розширення, 'method' => Метод_Розширення]
     * @throws \Exception
     */
    protected function registerQueueExtension($expandable, $extension)
    {
        $this->extenderFacade->newQueueExtension($expandable, $extension);
    }

    /**
     * Реєстрація фільтра для вже наявних у системі сутностей, розташованих у директорії Okay\Entities
     *
     * @param $entityClassName - ім'я класу, для якого реєструється новий фільтр
     * @param $filterName - ім'я нового фільтра, яке використовуватиметься в масиві разом з рештою фільтрів
     * @param $filterClassName - клас, у якому описана реалізація нового фільтра
     * @param $filterMethod - метод, що описує реалізацію нового фільтра
     * @throws \Exception
     */
    protected function registerEntityFilter($entityClassName, $filterName, $filterClassName, $filterMethod)
    {
        $this->entitiesFilters->registerFilter($entityClassName, $filterName, $filterClassName, $filterMethod);
    }

    /**
     * Створення таблиці нової сутності. Саму сутність реєструвати ніде не потрібно,
     * просто викликаємо за неймспейсом з EntityFactory
     *
     * @var string $entityClassName Ім'я класу сутності, яка створюється модулем
     * @var array $fields масив об'єктів Okay\Core\Modules\EntityField, що описують поля таблиці
     * @throws \Exception
     * 
     * @example $this->migrateEntityTable(MyEntityClass::class, [
            (new EntityField('id'))->setIndexPrimaryKey()->setTypeInt(11, false)->setAutoIncrement(),
            (new EntityField('name'))->setTypeVarchar(255)->setIsLang(),
            (new EntityField('visible'))->setTypeTinyInt(1),
            (new EntityField('position'))->setTypeInt(11),
        ])
     */
    protected function migrateEntityTable($entityClassName, array $fields)
    {
        $this->entityMigrator->migrateEntityTable($entityClassName, $fields);
    }

    /**
     * @param string $tableName назва таблиці
     * @param array $fields масив об'єктів Okay\Core\Modules\EntityField, що описують поля таблиці
     * 
     * Створення таблиці в БД. Здебільшого використовується для створення таблиць зв'язків.
     * Таблиці сутностей краще створювати через migrateEntityTable()
     */
    protected function migrateCustomTable($tableName, array $fields)
    {
        $this->entityMigrator->migrateCustomTable($tableName, $fields);
    }

    /**
     * Реєстрація додаткових полів до наявних сутностей
     * (у базу не додаються, лише беруть участь у селекті та фільтрації)
     * Викликати метод потрібно в методі init()
     *
     * @param string $entityClassName
     * @param string $fieldName
     * @param bool $isLang чи є це поле мовним
     * @throws \Exception
     */
    protected function registerEntityField($entityClassName, $fieldName, $isLang = false)
    {
        /** @var Entity $entityClassName */
        if ($isLang === true) {
            $entityClassName::addLangField($fieldName);
            return;
        }

        $entityClassName::addField($fieldName);
    }

    /**
     * @param $entityClassName
     * @param $fieldName
     * 
     * Реєстрація додаткових полів до наявних сутностей.
     * Це поле не обов'язково має бути в таблиці сутності, це може бути додатковий запит і результат як колонка сутності
     */
    protected function registerEntityAdditionalField($entityClassName, $fieldName)
    {
        $entityClassName::addAdditionalField($fieldName);
    }

    /**
     * Метод потрібен для ініціалізації логіки додавання нових стовпців у змінну для сортування за замовчуванням або перевизначення змінної типових полів сортування у потрібної сутності.
     *
     * @param $entityClassName робоча сутність
     * @param array $newOrderFields масив зі значеннями полів сортування
     * @param bool $redefine ознака необхідності повного перевизначення значення змінної
     *
     * @example $this->setDefaultOrderFields(
                    ProductsEntity::class,
                    [
                      'p.priority_sort ASC',
                      'p.position DESC'
                    ],
                    true
                 );
     */
    protected function setDefaultOrderFields($entityClassName, $newOrderFields, $redefine)
    {
        /** @var Entity $entityClassName */
        $entityClassName::setDefaultOrderFields($newOrderFields, $redefine);
    }

    /**
     * Реєстрація мовної таблиці для вказаного Entity. Потрібно, якщо стандартний Entity був не мультимовним, 
     * а потрібно, щоб він став мультимовним.
     * 
     * @param $entityClassName
     * @param $langTable
     * @param $langObject
     */
    protected function registerEntityLangInfo($entityClassName, $langTable, $langObject)
    {
        /** @var Entity $entityClassName */
        $entityClassName::setLangTable($langTable);
        $entityClassName::setLangObject($langObject);
    }

    /**
     * Додавання додаткових полів у БД до наявних сутностей
     * Викликати метод варто в методі install()
     *
     * @param string $entityClassName
     * @param EntityField $field
     * @throws \Exception
     *
     * @example $field = new EntityField('field_name');
        $field->setTypeTinyInt(1);
        $this->migrateEntityField(CategoriesEntity::class, $field);
     */
    protected function migrateEntityField($entityClassName, EntityField $field)
    {
        $this->entityMigrator->migrateField($entityClassName, $field);
    }
    
    /**
     * Ім'я контролера, який в адмінці оброблятиметься як основний.
     * Коли зі списку модулів переходимо всередину модуля, потрапляємо на цей контролер
     *
     * @param $className 
     * @throws \Exception
     */
    protected function setBackendMainController($className)
    {
        if ($this->validateBackendController($className)) {

            /** @var ModulesEntity $modulesEntity */
            $modulesEntity = $this->entityFactory->get(ModulesEntity::class);
            $modulesEntity->update($this->moduleId, ['backend_main_controller' => $className]);
        }
    }

    /**
     * Додавання дозволу до загального масиву дозволів для менеджерів.
     * Потрібно використовувати, якщо потрібен дозвіл, але контролера для нього немає.
     *
     * @param string $permission назва дозволу
     * @throws \Exception
     */
    protected function addPermission($permission)
    {
        $this->managers->addModulePermission((string)$permission, $this->vendor . '/' . $this->moduleName);
    }

    /**
     * Додавання зв'язки дозволу та контролера адмінки.
     * Окремо реєструвати дозвіл через addPermission() не потрібно
     *
     * @param string $controllerClass ім'я класу контролера
     * @param string $permission назва дозволу
     * @throws \Exception
     */
    protected function addBackendControllerPermission($controllerClass, $permission)
    {
        if ($this->validateBackendController($controllerClass)) {
            $this->addPermission($permission);
            $controllerClass = $this->module->getBackendControllerName($this->vendor, $this->moduleName, $controllerClass);
            $this->managers->addModuleControllerPermission($controllerClass, (string)$permission);
        }
    }

    /**
     * Додавання контролера адмінки до загального масиву контролерів.
     * Контролер має знаходитися в Okay\Modules\Vendor\Module\Backend\Controllers\ControllerName
     * має успадковуватися від Okay\Admin\Controllers\IndexAdmin
     * і містити метод fetch(), як стандартний контролер адмінки
     *
     * @param string $controllerClass ім'я класу контролера
     * @throws \Exception
     */
    protected function registerBackendController($controllerClass)
    {
        if (is_dir($this->module->getBackendControllersDirectory($this->vendor, $this->moduleName))) {

            // Вирізаємо namespace з назви контролера
            $controllerClass = str_replace(
                $this->module->getBackendControllersNamespace($this->vendor, $this->moduleName) . '\\',
                '',
                $controllerClass
            );

            if ($this->validateBackendController($controllerClass)) {
                $this->backendControllers[] = $controllerClass;
            }
        }
    }

    /**
     * Встановлення типу модуля. Типи впливають на групування модулів (категоризація).
     * Також модулі потрібного типу виводяться в певних частинах системи, наприклад:
     * Модулі типу MODULE_TYPE_DELIVERY виводяться в адмінці в способі доставки, як вибір модуля доставки
     * Модулі типу MODULE_TYPE_PAYMENT виводяться в адмінці в способі оплати, як вибір платіжного модуля.
     * У системі є константи, що починаються на MODULE_TYPE_*, потрібно використовувати лише їх!
     *
     * @param string $type
     * @throws \Exception
     */
    protected function setModuleType($type)
    {
        if (!in_array($type, $this->allowedTypes)) {
            throw new \Exception("Type \"$type\" not supported");
        }

        /** @var ModulesEntity $modulesEntity */
        $modulesEntity = $this->entityFactory->get(ModulesEntity::class);
        
        $modulesEntity->update($this->moduleId, ['type' => $type]);
    }

    /**
     * Метод повертає масив контролерів модулів для адмінки
     *
     * @return array
     */
    public function getBackendControllers()
    {
        return $this->backendControllers;
    }

    /**
     * Валідація контролера адмінки
     *
     * @param $className
     * @return bool
     * @throws \Exception
     */
    private function validateBackendController($className)
    {
        $fullControllerName = $this->module->getBackendControllersDirectory($this->vendor, $this->moduleName) . $className . '.php';
        if (!is_file($fullControllerName)) {
            throw new \Exception("Controller \"$fullControllerName\" not exists");
        }

        $backendControllersNamespace = $this->module->getBackendControllersNamespace($this->vendor, $this->moduleName);
        if (!is_subclass_of($backendControllersNamespace . '\\' . $className, IndexAdmin::class)) {
            throw new \Exception("Controller \"$fullControllerName\" must be a subclass of \"". IndexAdmin::class . "\"");
        }
        
        if (!method_exists($backendControllersNamespace . '\\' . $className, 'fetch')) {
            throw new \Exception("Controller \"$fullControllerName\" must have a method \"fetch()\"");
        }
        
        return true;
    }

    /**
     * Метод реєструє блок для потрібної частини дизайну
     *
     * @param $blockName
     * @param $blockTplFile
     * @param $callback
     * @throws \Exception
     */
    private function addDesignBlock($blockName, $blockTplFile, $callback = null)
    {
        $serviceLocator = ServiceLocator::getInstance();

        /** @var DesignBlocks $designBlocks */
        $designBlocks = $serviceLocator->getService(DesignBlocks::class);
        $designBlocks->registerBlock($blockName, $blockTplFile, $callback);
    }

    /**
     * Реєстрація знижки для товару в замовленні
     *
     * @param string $sign
     * @param string $name
     * @param string $description
     * @throws \Exception
     */
    public function registerPurchaseDiscountSign(string $sign, string $name, string $description)
    {
        $this->discounts->registerPurchaseSign($sign, $name, $description);
    }

    /**
     * Реєстрація знижки для всього замовлення
     *
     * @param string $sign
     * @param string $name
     * @param string $description
     * @throws \Exception
     */
    public function registerCartDiscountSign(string $sign, string $name, string $description)
    {
        $this->discounts->registerCartSign($sign, $name, $description);
    }

    public function registerSchedule(Schedule $schedule): void
    {
        $this->scheduler->registerSchedule($schedule);
    }
}