<?php


namespace Okay\Admin\Controllers;

use Okay\Core\Security\SessionNames;
use Okay\Core\Security\ManagerProfilePolicy;


use Okay\Admin\Helpers\BackendMainHelper;
use Okay\Core\Config;
use Okay\Core\Database;
use Okay\Core\Managers;
use Okay\Core\Design;
use Okay\Core\Modules\Module;
use Okay\Core\BackendPostRedirectGet;
use Okay\Core\Router;
use Okay\Core\EntityFactory;
use Okay\Core\Languages;
use Okay\Core\Request;
use Okay\Core\Response;
use Okay\Core\Settings;
use Okay\Core\ManagerMenu;
use Okay\Core\TemplateConfig\BackendTemplateConfig;
use Okay\Core\TemplateConfig\FrontTemplateConfig;
use Okay\Core\Translit;
use Okay\Core\Update\UpdateCheckHelper;
use Okay\Entities\ManagersEntity;
use Okay\Entities\LanguagesEntity;
use Okay\Entities\CurrenciesEntity;

class IndexAdmin
{

    protected $manager;
    protected $backendController;
    protected $controllerMethod;
    
    /**
     * @var EntityFactory
     */
    protected $entity;

    /**
     * @var Design
     */
    protected $design;
    /**
     * @var Request
     */
    protected $request;

    /**
     * @var Response
     */
    protected $response;

    /**
     * @var Settings
     */
    protected $settings;

    /**
     * @var Config
     */
    protected $config;

    /**
     * @var Languages
     */
    protected $languages;

    /**
     * @var EntityFactory
     */
    protected $entityFactory;

    /**
     * @var Database
     */
    protected $db;

    /**
     * @var Managers
     */
    protected $managers;

    /**
     * @var BackendPostRedirectGet
     */
    protected $postRedirectGet;

    public function onInit(
        Design $design,
        Request $request,
        Response $response,
        Settings $settings,
        Config $config,
        Languages $languages,
        EntityFactory $entityFactory,
        ManagerMenu $managerMenu,
        Database $db,
        Translit $translit,
        LanguagesEntity $languagesEntity,
        Managers $managers,
        ManagersEntity $managersEntity,
        Router $router,
        BackendMainHelper $backendMainHelper,
        Module $module,
        BackendPostRedirectGet $postRedirectGet,
        FrontTemplateConfig $frontTemplateConfig,
        BackendTemplateConfig $backendTemplateConfig,
        UpdateCheckHelper $updateCheckHelper
    ) {
        $this->design        = $design;
        $this->request       = $request;
        $this->response      = $response;
        $this->settings      = $settings;
        $this->config        = $config;
        $this->languages     = $languages;
        $this->entityFactory = $entityFactory;
        $this->db            = $db;
        $this->managers      = $managers;
        $this->postRedirectGet   = $postRedirectGet;
        
        $design->assign('is_mobile', $design->isMobile());
        $design->assign('is_tablet', $design->isTablet());
        $design->assign('is_module', $module->isBackendControllerName($this->backendController));

        $design->assign('ok_head', $backendTemplateConfig->head());
        $design->assign('ok_footer', $backendTemplateConfig->footer());
        
        $design->assign('settings',  $this->settings);
        $design->assign('config',    $this->config);

        $this->design->assign('rootUrl', $this->request->getRootUrl());

        // Індикатор версії в шапці показує стан ФОРКУ, а не апстріму.
        // Раніше тут був щоденний запит на сайт апстріму: він порівнював
        // апстрімні релізи OkayCMS з $config->version і, коли апстрім
        // випускав новішу, кликав оновитись — а цей код оновлюється лише
        // релізами okaycms-fork/*, і апстрімна версія сюди не приїде.
        // Тобто заклик вів у нікуди. Тепер дані беруться з готового снапшота
        // самооновлення: без мережі (його наповнює планова задача) і без
        // додаткової затримки в чужому запиті.
        $forkSnapshot = $updateCheckHelper->getSnapshot();
        if (!empty($forkSnapshot['updateAvailable'])
            && !empty($forkSnapshot['latest']['forkVersion'])) {
            $design->assign('has_new_version', [
                'version' => $forkSnapshot['latest']['forkVersion'],
                // Посилання лише тим, хто справді може оновити: інакше клік
                // привів би на сторінку, яку доступ не пустить.
                'info_href' => !empty($this->manager) && $managers->access('core_updater', $this->manager)
                    ? $this->request->getRootUrl() . '/backend/index.php?controller=CoreUpdaterAdmin'
                    : null,
            ]);
        }
        
        $design->assign('manager', $this->manager);
        $design->assign('registered_front_css', $frontTemplateConfig->getRegisteredCss());

        $this->design->assign('front_routes', $router->getFrontRoutes());

        if ($this->backendController != "AuthAdmin") {
            $menu = $managerMenu->getMenu($this->manager);
            $activeControllerName = $managerMenu->getActiveControllerName($this->manager, $this->backendController);
            $design->assign('left_menu', $menu);
            $design->assign('menu_selected', $activeControllerName);
            
            if (!empty($menu)) {
                $subMenu = reset($menu);
                $backendControllerName = reset($subMenu);
                $design->assign('manager_main_controller', $backendControllerName['controller']);
            }
            
            $activeController = $this->backendController;
            
            if ($this->controllerMethod != 'fetch') {
                $activeController = $this->backendController . '@' . $this->controllerMethod;
            }
            $design->assign('controller_selected', $activeController);
        }

        $design->assign('translit_pairs', $translit->getTranslitPairs());

        /** @var CurrenciesEntity $currenciesEntity */
        $currenciesEntity = $this->entityFactory->get(CurrenciesEntity::class);
        $this->design->assign("currency", $currenciesEntity->getMainCurrency());
        $backendMainHelper->evensCounters();
        
        // Мова
        $languagesList = $languagesEntity->mappedBy('id')->find();
        $design->assign('languages', $languagesList);
        
        if (count($languagesList)) {
            $this->design->assign('current_language', $languagesList[$languages->getLangId()]);
        }

        $langId = $languages->getLangId();
        $design->assign('lang_id', $langId);
        
        $mainLanguage = $languages->getMainLanguage();
        if (!empty($mainLanguage->id)) {
            $design->assign('main_lang_id', $mainLanguage->id);
        }

        if ($request->method('post') && !empty($this->manager->id)) {
            $managersEntity->updateLastActivityDate($this->manager->id);
        }

        $additionalSectionIcons = $managerMenu->getAdditionalSectionItems();
        $this->design->assign('additional_section_icons', $additionalSectionIcons);

        $menuCounters = $managerMenu->getCounters();
        $this->design->assign('menu_counters', $menuCounters);

        $allowed = $this->mayOpenController($managers, $request);

        $backendMainHelper->commonBeforeControllerProcedure();
        // Розширення модулів на fetch() контролера виконують і дії з POST (масові дії над
        // замовленнями тощо), тож без права на сторінку вони не запускаються.
        if ($allowed) {
            $backendMainHelper->beforeControllerProcedure(static::class);
        }

        if ($messageSuccess = $this->postRedirectGet->matchMessageSuccess()) {
            $this->design->assign('message_success', $messageSuccess);
        }

        if ($messageError = $this->postRedirectGet->matchMessageError()) {
            $this->design->assign('message_error', $messageError);
        }

        // Запам'ятовуємо логін менеджера для роботи теми під адміном
        if (!empty($this->manager->login)) {
            setcookie('admin_login', $this->manager->login, [
                'expires'  => time() + 60 * 60 * 24 * 3,
                'path'     => '/',
                'secure'   => SessionNames::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        // Сторінка входу не має менеджера, тож мову для неї лишаємо тут.
        if (!empty($this->manager->lang)) {
            setcookie(SessionNames::ADMIN_LANG_COOKIE, $this->manager->lang, [
                'expires'  => time() + 60 * 60 * 24 * 365,
                'path'     => '/',
                'secure'   => SessionNames::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        if (isset($_SESSION['show_learn'])) {
            unset($_SESSION['show_learn']);
            $response->redirectTo($this->request->getRootUrl() . '/backend/index.php?controller=LearningAdmin');
        }

        return $allowed;
    }

    private function mayOpenController(Managers $managers, Request $request): bool
    {
        // Вибирач файлів обслуговує редактор на всіх сторінках контенту, тож окремого
        // дозволу не має: досить бути менеджером, як і в попереднього менеджера файлів.
        // Свій профіль (сесії, 2FA) відкриває кожен менеджер; чужі — лише з правом
        // managers (ManagerProfilePolicy). ManagerAdmin сам тримає ціль на своєму id.
        if ($this->backendController === 'AuthAdmin'
            || $this->backendController === 'FilePickerAdmin'
            || ($this->backendController === 'ManagerAdmin' && !empty($this->manager)
                && new ManagerProfilePolicy($managers)->mayOpen($this->manager, $request->get('id', 'integer') ?: null))
            || $this->managers->access($this->managers->getPermissionByController($this->backendController), $this->manager)) {
            return true;
        }

        return false;
    }

    public function __construct($manager, $backendController, $controllerMethod)
    {
        $this->manager = $manager;
        $this->backendController  = $backendController;
        $this->controllerMethod  = $controllerMethod;
    }
}
