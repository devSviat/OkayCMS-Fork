<?php


namespace Okay\Modules\OkayCMS\Integration1C\Controllers;


use Okay\Controllers\AbstractController;
use Okay\Core\Security\Filemanager\PathResolver;
use Okay\Modules\OkayCMS\Integration1C\Integration\Export\ExportFactory\ExportFactory;
use Okay\Modules\OkayCMS\Integration1C\Integration\Import\AbstractImport;
use Okay\Modules\OkayCMS\Integration1C\Integration\Import\ImportFactory\ImportFactory;
use Okay\Modules\OkayCMS\Integration1C\Integration\Integration1C;

class Integration1cController extends AbstractController
{

    public function runIntegration(
        Integration1C $integration1C,
        ImportFactory $importFactory,
        ExportFactory $exportFactory
    ) {
        
        $this->response->setContentType(RESPONSE_TEXT);
        
        // Автентифікація (логінимося під менеджером з адмінки)
        if ($integration1C->checkAuth() === false) {
            $this->response->addHeader("WWW-Authenticate: Basic realm=\"1C integration for OkayCMS {$this->config->version} {$this->config->version_type}\"");
            $this->response->setStatusCode(401);
            $this->response->sendHeaders();
            return;
        }
        
        // filename приходить із запиту й іде у шлях на диску.
        // getFullPath() вирізає "../" одним проходом, що обходиться
        // послідовністю виду "....//".
        $requestedFilename = $this->request->get('filename');
        if ($requestedFilename !== null && $requestedFilename !== ''
            && !PathResolver::isSafeRelativePath($requestedFilename)
        ) {
            $this->response->setContent("error filename\n");
            $this->response->setStatusCode(400);
            $this->response->sendContent();
            return;
        }

        if ($this->request->get('mode') == 'checkauth') {
            $this->response->setContent("success\n");
            $this->response->setContent(session_name()."\n");
            $this->response->setContent(session_id()."\n");
        }

        // Ініціалізація обміну
        if ($this->request->get('mode') == 'init') {

            $integration1C->rrmdir($integration1C->getTmpDir());

            // Очищаємо всі тимчасові дані
            $integration1C->clearStorage();

            // Якщо потрібно, очищаємо базу
            if ($integration1C->deleteAll === true) {
                $integration1C->flushDatabase();
            }

            $this->response->setContent("zip=no\n");
            $this->response->setContent("file_limit=1000000\n");
        }

        if ($this->request->get('mode') == 'file' && in_array($this->request->get('type'), ['catalog', 'sale'])) {

            $filename = $this->request->get('filename');
            $xmlFileName = $integration1C->getFullPath($filename);

            // Завантажуємо файл
            $integration1C->uploadFile($xmlFileName);

            // Якщо файл не валідний, припиняємо все
            if ($integration1C->validateFile($xmlFileName) === false) {
                $this->response->setContent("error import file\n");
                $this->response->sendContent();
                return;
            }

            // Тут "success" відповідаємо лише коли імпортується каталог, у випадку із замовленнями відповідь віддасть клас імпорту замовлень
            if ($this->request->get('type') == 'catalog') {
                $this->response->setContent("success\n");
            }
        }

        if ($this->request->get('type') == 'sale') {

            if ($this->request->get('mode') == 'success') {
                $this->settings->last_1c_orders_export_date = date("Y-m-d H:i:s");
                $this->response->setContent("success\n");
                $this->response->sendContent();
                return;
            } elseif ($this->request->get('mode') == 'query') {
                
                $export = $exportFactory->create('orders');

                if ($xml = $export->export()) {
                    $this->settings->last_1c_orders_export_date = date("Y-m-d H:i:s");
                    $this->response->setContent("\xEF\xBB\xBF", RESPONSE_XML); // Добавим BOM
                    $this->response->setContent($xml, RESPONSE_XML);
                    $this->response->addHeader("Content-type: text/xml; charset=utf-8");
                }
            }

            if ($this->request->get('mode') == 'file') {
                $import = $importFactory->create('orders');
                $this->settings->last_1c_orders_export_date = date("Y-m-d H:i:s");
            }

            if ($this->request->get('mode') == 'success') {
                $this->settings->last_1c_orders_export_date = date("Y-m-d H:i:s");
            }

        } elseif ($this->request->get('type') == 'catalog') {

            if ($this->request->get('mode') == 'import') {
                $filename = $this->request->get('filename');
                // Визначаємо, яку фабрику імпорту створити: імпорту товарів чи пропозицій
                if (preg_match('~^.*import.*\.xml$~', $filename)) {
                    $import = $importFactory->create('products');
                } elseif (preg_match('~^.*(offers|prices|rests).*\.xml$~', $filename)) {
                    $import = $importFactory->create('offers');
                } else {
                    throw new \Exception('Wrong filename "' . $filename . '"');
                }
            }
        }
        
        // Якщо визначили імпорт, тоді запустимо його
        if (!empty($import) && $import instanceof AbstractImport) {

            $filename = $this->request->get('filename');
            $xmlFile = $integration1C->getFullPath($filename);

            // Запускаємо імпорт і встановлюємо результат як контент відповіді
            $result = $import->import($xmlFile);
            $this->response->setContent($result);
        }
    }
}