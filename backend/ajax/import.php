<?php


use Okay\Entities\ManagersEntity;
use Okay\Core\QueryFactory;
use Okay\Core\Import;
use Okay\Admin\Helpers\BackendImportHelper;

require_once 'configure.php';

/** @var ManagersEntity $managersEntity */
$managersEntity = $entityFactory->get(ManagersEntity::class);

/** @var QueryFactory $queryBuilder */
$queryBuilder = $DI->get(QueryFactory::class);

/** @var Import $import */
$import = $DI->get(Import::class);

/** @var BackendImportHelper $importHelper */
$importHelper = $DI->get(BackendImportHelper::class);

$productsCount = 100;

if (!$managers->access('import', $managersEntity->get($_SESSION['admin']))) {
    exit;
}

$fields = $_SESSION['csv_fields'];
session_write_close();
unset($_SESSION['lang_id']);
unset($_SESSION['admin_lang_id']);

// Для коректної роботи встановимо локаль UTF-8
setlocale(LC_ALL, $import->getLocale());

$result = new \stdClass();

// Визначаємо колонки з першого рядка файлу
$f = fopen($import->getImportFilesDir() . $import->getImportFile(), 'r');
$import->setColumns(fgetcsv($f, null, $import->getColumnDelimiter(), '"', ''));
$import->initInternalColumns($fields);

// Якщо немає назви товару - не імпортуватимемо
if (empty($fields) || !in_array('sku', $fields) && !in_array('name', $fields)) {
    exit;
}

$sql = $queryBuilder->newSqlQuery();
$sql->setStatement('START TRANSACTION');
$sql->execute();

// Переходимо на задану позицію, якщо імпортуємо не спочатку
if($from = $request->get('from')) {
    fseek($f, $from);
} else {
    $sql = $queryBuilder->newSqlQuery()->setStatement("TRUNCATE __import_log")->execute();
}

// Масив імпортованих товарів
$importedItems = [];

// Проходимо по рядках, поки не кінець файлу
// або поки не імпортовано достатньо рядків для одного запиту
for($k=0; !feof($f) && $k < $productsCount; $k++) {
    // Читаємо рядок
    $line = fgetcsv($f, 0, $import->getColumnDelimiter(), '"', '');

    $product = null;
    if(is_array($line) && !empty($line)) {
        $i = 0;
        // Проходимо по колонках рядка
        foreach ($fields as $csv=>$inner) {
            // Створюємо масив item[назва_колонки]=значення
            if (isset($line[$i]) && !empty($inner)) {
                $product[$inner] = $line[$i];
            }
            $i++;
        }
    }
    
    // Імпортуємо цей товар
    if($importedItem = $importHelper->importItem($product)) {
        $importedItems[] = $importedItem;
    }
}

// Запам'ятовуємо, на якому місці закінчили імпорт
$from = ftell($f);
// І чи закінчили повністю весь файл
$result->end = feof($f);

fclose($f);
$size = filesize($import->getImportFilesDir() . $import->getImportFile());

// Створюємо об'єкт результату
$result->from = $from;          // На якому місці зупинилися
$result->totalsize = $size;     // Розмір усього файлу

foreach ($importedItems as $item) {
    $productId    = (int)$item->product->id;
    $status       = (string)$item->status;
    $productName  = (string)$item->product->name;
    $variantName  = (string)$item->variant->name;

    $insert = $queryBuilder->newInsert();
    $insert->into('__import_log')
        ->cols([
            'product_id' => $productId,
            'status' => $status,
            'product_name' => $productName,
            'variant_name' => $variantName,
        ])
        ->execute();
}

$sql = $queryBuilder->newSqlQuery();
$sql->setStatement('COMMIT');
$sql->execute();

if ($result) {
    $response->setContent(json_encode($result), RESPONSE_JSON)->sendContent();
}
