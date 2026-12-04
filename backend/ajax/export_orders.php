<?php


use Okay\Core\Export\CsvWriter;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\ManagersEntity;
use Okay\Entities\OrdersEntity;
use Okay\Core\QueryFactory;
use Okay\Core\Managers;
use Okay\Core\Response;
use Okay\Core\Database;

require_once 'configure.php';

/** @var \Okay\Core\Request $request з configure.php */

$columnsNames = [
    'id'=>           'Order ID',
    'date'=>         'Order date',
    'name'=>         'User name',
    'last_name'=>    'User last name',
    'phone'=>        'User phone',
    'email'=>        'User email',
    'comment'=>      'User comment',
    'total_price'=>  'Total price',
    'currency'=>     'Currency'
];

$columnDelimiter = ';';
$ordersCount = 100;
$exportFilesDir = 'backend/files/export/';
$filename = 'export_orders.csv';

/** @var Database $db */
$db = $DI->get(Database::class);

/** @var QueryFactory $queryFactory */
$queryFactory = $DI->get(QueryFactory::class);

/** @var Managers $managers */
$managers = $DI->get(Managers::class);

/** @var Response $response */
$response = $DI->get(Response::class);

/** @var OrdersEntity $ordersEntity */
$ordersEntity = $entityFactory->get(OrdersEntity::class);

/** @var ManagersEntity $managersEntity */
$managersEntity = $entityFactory->get(ManagersEntity::class);

/** @var CurrenciesEntity $currenciesEntity */
$currenciesEntity = $entityFactory->get(CurrenciesEntity::class);

// Тут дані покупців, тож права на експорт товарів мало: потрібне й право на замовлення.
if (!$managers->access('export', $manager) || !$managers->access('orders', $manager)) {
    exit();
}

session_write_close();
unset($_SESSION['lang_id']);
unset($_SESSION['admin_lang_id']);

$page = $request->get('page');
if(empty($page) || $page==1) {
    $page = 1;
    if(is_writable($exportFilesDir.$filename)) {
        unlink($exportFilesDir.$filename);
    }
}

$f = fopen($exportFilesDir.$filename, 'ab');

$filter          = [];
$filter['page']  = $page;
$filter['limit'] = $ordersCount;

$statusId = $request->get('status', 'integer');
if (!empty($statusId)) {
    $filter['status_id'] = $statusId;
}

$labelId = $request->get('label', 'integer');
if(!empty($labelId)) {
    $filter['label'] = $labelId;
}

$userId = $request->get('user_id', 'integer');
if (!empty($userId)) {
    $filter['user_id'] = $userId;
}

$fromDate = $request->get('from_date');
$toDate = $request->get('to_date');

if (!empty($fromDate)) {
    $filter['from_date'] = $fromDate;
}
if (!empty($toDate)) {
    $filter['to_date'] = $toDate;
}

if($page == 1) {
    CsvWriter::putHeader($f, $columnsNames, $columnDelimiter);
}

$mainCurrency =  $currenciesEntity->getMainCurrency();

$orders = $ordersEntity->find($filter);
if (!empty($orders)) {
    foreach($orders as $o) {
        $str = [];
        $o->currency = $mainCurrency->code;
        foreach($columnsNames as $n=>$c) {
            $str[] = $o->$n;
        }
        CsvWriter::putRow($f, $str, $columnDelimiter);
    }
}

fclose($f);

$totalOrders = $ordersEntity->count($filter);

if($ordersCount*$page < $totalOrders) {
    $data = ['end'=>false, 'page'=>$page, 'totalpages'=>$totalOrders/$ordersCount];
} else {
    $data = ['end'=>true, 'page'=>$page, 'totalpages'=>$totalOrders/$ordersCount];

}

if($data) {
    $response->setContent(json_encode($data), RESPONSE_JSON)->sendContent();
}