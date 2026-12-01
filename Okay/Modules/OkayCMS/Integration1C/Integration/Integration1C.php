<?php

namespace Okay\Modules\OkayCMS\Integration1C\Integration;


use Okay\Core\Config;
use Okay\Core\Request;
use Okay\Core\Managers;
use Okay\Core\Settings;
use Okay\Core\Translit;
use Okay\Core\Database;
use Okay\Core\DataCleaner;
use Okay\Core\QueryFactory;
use Okay\Core\EntityFactory;
use Okay\Entities\OrdersEntity;
use Okay\Entities\ManagersEntity;
use Okay\Entities\PurchasesEntity;

class Integration1C
{
    
    public $fullUpdate = true;     // Оновлювати всі дані при кожній синхронізації
    
    public $deleteAll	= false;    // Очищати всю базу товарів при кожному вивантаженні true:false PLEASE BE CAREFULL
    
    public $brandOptionName = 'Производитель'; // Назва параметра товару, що використовується як бренд
    
    public $onlyEnabledCurrencies = false; // Враховує всі валюти (false) або лише ввімкнені (true)
    
    public $stockFrom1c = true;   // TRUE Враховувати кількість товару з 1с FALSE встановити доступність у нескінченну кількість
    
    public $importProductsOnly = false;   // TRUE Імпортувати лише товари, без послуг та іншого (ВидНоменклатуры == Товар)

    public $exportPurchasesDiscountsSeparate = false;   // TRUE Експортувати знижки товарів у замовленні окремо
    
    public $eraseComparePrice = false;   // TRUE скидати стару ціну, якщо вона не прийшла з 1С
    
    public $eraseComparePriceEqual = false;   // TRUE скидати стару ціну, якщо дорівнює або менша за основну ціну

    public $guidPriceFrom1C = '';  // ID типу ціни в 1С, який потрібно завантажити в товар, якщо не вказати, буде братися перший

    public $guidComparePriceFrom1C = ''; // ID типу ціни в 1С, який потрібно завантажити в товар як стару ціну
    
    public $startTime;             // На початку скрипта засікли час, потрібно для визначення, коли закінчиться max_execution_time
    
    private $dir;                    // Папка для зберігання тимчасових файлів синхронізації
    
    public $maxExecTime;
    
    /**
     * @var array Які розширення файлів можна завантажувати з 1С
     */
    public $allowed_extensions = [
        'xml',
        'jpg',
        'jpeg',
        'png',
        'gif',
        'pdf',
        'zip',
        'rar',
        'xls',
        'doc',
        'xlsx',
        'docx',
    ];

    /** @var Managers*/
    public $managers;
    
    /** @var EntityFactory */
    public $entityFactory;
    
    /** @var DataCleaner */
    public $dataCleaner;
    
    /** @var QueryFactory */
    public $queryFactory;
    
    /** @var Settings */
    public $settings;
    
    /** @var Config */
    public $config;
    
    /** @var Translit */
    public $translit;
    
    /** @var Database */
    public $db;
    
    public function __construct(
        Managers $managers,
        EntityFactory $entityFactory,
        DataCleaner $dataCleaner,
        Database $database,
        QueryFactory $queryFactory,
        Request $request,
        Settings $settings,
        Config $config,
        Translit $translit
    ) {
        $this->managers       = $managers;
        $this->entityFactory  = $entityFactory;
        $this->dataCleaner    = $dataCleaner;
        $this->db             = $database;
        $this->queryFactory   = $queryFactory;
        $this->settings       = $settings;
        $this->config         = $config;
        $this->translit       = $translit;
        $this->startTime      = $request->getStartTime();
        
        $this->dir        = dirname(__DIR__) . '/temp/';

        $this->maxExecTime = min(30, @ini_get("max_execution_time"));
        if (empty($this->maxExecTime)) {
            $this->maxExecTime = 30;
        }
        $this->configureFromSettings();
    }
    
    public function configureFromSettings()
    {
        if ($this->settings->has('integration1cFullUpdate')) {
            $this->fullUpdate = (bool)$this->settings->get('integration1cFullUpdate');
        }
        
        if ($this->settings->has('integration1cBrandOptionName') && ($brandOptionName = $this->settings->get('integration1cBrandOptionName'))) {
            $this->brandOptionName = $brandOptionName;
        }
        
        if ($this->settings->has('integration1cOnlyEnabledCurrencies')) {
            $this->onlyEnabledCurrencies = (bool)$this->settings->get('integration1cOnlyEnabledCurrencies');
        }
        
        if ($this->settings->has('integration1cStockFrom1c')) {
            $this->stockFrom1c = (bool)$this->settings->get('integration1cStockFrom1c');
        }
        
        if ($this->settings->has('integration1cImportProductsOnly')) {
            $this->importProductsOnly = (bool)$this->settings->get('integration1cImportProductsOnly');
        }

        if ($this->settings->has('integration1cExportPurchasesDiscountsSeparate')) {
            $this->exportPurchasesDiscountsSeparate = (bool)$this->settings->get('integration1cExportPurchasesDiscountsSeparate');
        }
        
        if ($this->settings->has('integration1cGuidPriceFrom1C')) {
            $this->guidPriceFrom1C = $this->settings->get('integration1cGuidPriceFrom1C');
        }
        
        if ($this->settings->has('integration1cGuidComparePriceFrom1C')) {
            $this->guidComparePriceFrom1C = $this->settings->get('integration1cGuidComparePriceFrom1C');
        }
        
        if ($this->settings->has('integration1cEraseComparePrice')) {
            $this->eraseComparePrice = (bool)$this->settings->get('integration1cEraseComparePrice');
        }
        
        if ($this->settings->has('integration1cEraseComparePriceEqual')) {
            $this->eraseComparePriceEqual = (bool)$this->settings->get('integration1cEraseComparePriceEqual');
        }
    }

    public function getTmpDir()
    {
        return $this->dir;
    }
    
    public function checkAuth()
    {
        /** @var ManagersEntity $managersEntity */
        $managersEntity = $this->entityFactory->get(ManagersEntity::class);

        if (!isset($_SERVER['PHP_AUTH_USER']) && (!empty($_SERVER["REMOTE_USER"]) || !empty($_SERVER['REDIRECT_REMOTE_USER']))) {

            $remoteUser = !empty($_SERVER["REMOTE_USER"]) ? $_SERVER["REMOTE_USER"] : $_SERVER['REDIRECT_REMOTE_USER'];
            
            $remoteUser = base64_decode(substr($remoteUser,6)) ;
            if ((strlen($remoteUser) > 0) || ( strcasecmp($remoteUser, ":" ) > 0)) {
                [$name, $password] = explode(':', $remoteUser);
                $_SERVER['PHP_AUTH_USER'] = $name;
                $_SERVER['PHP_AUTH_PW']   = $password;
            }
        }
        
        if (!isset($_SERVER['PHP_AUTH_USER']) || empty($_SERVER['PHP_AUTH_USER']) || empty($_SERVER['PHP_AUTH_PW'])) {
            return false;
        }

        $login = $_SERVER['PHP_AUTH_USER'];
        $pass  = $_SERVER['PHP_AUTH_PW'];
        
        if (!$manager1c = $managersEntity->get((string)$login)) {
            return false;
        }
        
        if (!$this->managers->checkPassword($pass, $manager1c->password)) {
            return false;
        }
        
        if (!$this->managers->access('integration_1c', $manager1c)) {
            return false;
        }
        
        return true;
    }
    
    public function uploadFile($xml_file)
    {
        
        // Створюємо дерево категорій для файлу
        $file_path = pathinfo(str_replace($this->dir, '', $xml_file), PATHINFO_DIRNAME);
        if ($file_path !== false && $file_path != '.') {
            $path = explode('/', $file_path);
            $temp_path = '';
            foreach($path as $p) {
                if (!is_dir($this->dir . $temp_path . $p)) {
                    mkdir($this->dir . $temp_path . $p);
                }
                $temp_path .= $p.'/';
            }
        }
        
        $f = fopen($xml_file, 'ab');
        fwrite($f, file_get_contents('php://input'));
        fclose($f);
    }
    
    public function getFullPath($filename)
    {
        // Одного проходу preg_replace недостатньо: "....//" після заміни
        // знову дає "../". Небезпечне ім'я не перетворюємо на шлях узагалі.
        if (!\Okay\Core\Security\Filemanager\PathResolver::isSafeRelativePath($filename)) {
            return '';
        }

        return $this->dir . $filename;
    }
    
    public function validateFile($xml_file)
    {
        $is_valid = true;
        $ext = pathinfo($xml_file, PATHINFO_EXTENSION);

        if (empty($ext) || !in_array($ext, $this->allowed_extensions)) {
            $is_valid = false;
        }

        if ($is_valid === true && filesize($xml_file) == 0) {
            $is_valid = false;
        }
        
        // Видалимо файл, якщо він не валідний, щоб не вантажили все підряд
        if ($is_valid === false) {
            unlink($xml_file);
        }
        
        return $is_valid;
    }

    public function setToStorage($param, $value)
    {
        $_SESSION["integration_1c"][$param] = $value;
    }
    
    public function getFromStorage($param)
    {
        return $_SESSION["integration_1c"][$param] ?? null;
    }
    
    public function clearStorage()
    {
        unset($_SESSION["integration_1c"]);
    }
    
    public function flushDatabase()
    {
        $this->dataCleaner->clearCatalogData();

        $sql = $this->queryFactory->newSqlQuery();
        $sql->setStatement("TRUNCATE TABLE `".OrdersEntity::getTable()."`");
        $this->db->query($sql);

        $sql = $this->queryFactory->newSqlQuery();
        $sql->setStatement("TRUNCATE TABLE `".PurchasesEntity::getTable()."`");
        $this->db->query($sql);
    }

    public function rrmdir($dir, $level = 0)
    {
        if (!is_dir($dir)) {
            return false;
        }

        $objects = scandir($dir);
        foreach ($objects as $object) {
            if ($object == "." || $object == "..") {
                continue;
            }

            if (is_dir($dir."/".$object)) {
                $this->rrmdir($dir . "/" . $object, $level+1);
            } else {
                unlink($dir . "/" . $object);
            }
        }

        if ($level > 0) {
            rmdir($dir);
        }
    }
}
