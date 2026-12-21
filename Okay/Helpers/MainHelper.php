<?php


namespace Okay\Helpers;


use Okay\Core\StorefrontPaymentMethods;
use Okay\Core\Cart;
use Okay\Core\Comparison;
use Okay\Core\Config;
use Okay\Core\DebugBar\DebugBar;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\FrontTranslations;
use Okay\Core\SocialShare;
use Okay\Core\Languages;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Modules\Module;
use Okay\Core\Phone;
use Okay\Core\Request;
use Okay\Core\Response;
use Okay\Core\Security\SafeRedirect;
use Okay\Core\Router;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;
use Okay\Core\TemplateConfig\FrontTemplateConfig;
use Okay\Core\UserReferer\UserReferer;
use Okay\Core\WishList;
use Okay\Entities\BlogCategoriesEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\LanguagesEntity;
use Okay\Entities\MenuEntity;
use Okay\Entities\MenuItemsEntity;
use Okay\Entities\PagesEntity;
use Okay\Entities\PaymentsEntity;
use Okay\Entities\UserGroupsEntity;
use Okay\Entities\UsersEntity;
use Okay\Helpers\MetadataHelpers\CommonMetadataHelper;
use Okay\Helpers\MetadataHelpers\MetadataInterface;

class MainHelper
{
    private static $initialized = false;
    private $allLanguages;
    private $allCurrencies;
    private $currentLanguage;
    private $currentCurrency;
    private $currentUser;
    private $currentUserGroup;
    private $currentPage;
    private $SL;
    
    public function __construct()
    {
        $this->SL = ServiceLocator::getInstance();
    }

    public function init()
    {
        
        /** @var EntityFactory $entityFactory */
        $entityFactory = $this->SL->getService(EntityFactory::class);
        /** @var Request $request */
        $request = $this->SL->getService(Request::class);
        /** @var Languages $languages */
        $languages = $this->SL->getService(Languages::class);
        /** @var Response $response */
        $response = $this->SL->getService(Response::class);
        
        $languagesEntity = $entityFactory->get(LanguagesEntity::class);
        $langId = $languages->getLangId();
        $this->currentLanguage = $languagesEntity->get($langId);
        $this->allLanguages = $languagesEntity->find();

        /** @var PagesEntity $pagesEntity */
        $pagesEntity = $entityFactory->get(PagesEntity::class);
        $this->currentPage = $pagesEntity->get($request->getPageUrl());

        /** @var CurrenciesEntity $currenciesEntity */
        $currenciesEntity = $entityFactory->get(CurrenciesEntity::class);
        // Усі валюти
        $this->allCurrencies = $currenciesEntity->find(['enabled'=>1]);

        // Вибір поточної валюти
        if ($currencyId = $request->get('currency_id', 'integer')) {
            $_SESSION['currency_id'] = $currencyId;
            $response->redirectTo($request->url(['currency_id'=>null]));
        }
        // Беремо валюту з сесії
        if (isset($_SESSION['currency_id'])) {
            $this->currentCurrency = $currenciesEntity->get((int)$_SESSION['currency_id']);
        } else {
            $this->currentCurrency = reset($this->allCurrencies);
            $_SESSION['currency_id'] = $this->currentCurrency->id;
        }

        // Користувач, якщо залогінений
        if (isset($_SESSION['user_id'])) {
            /** @var UsersEntity $usersEntity */
            $usersEntity = $entityFactory->get(UsersEntity::class);

            /** @var UserGroupsEntity $userGroupsEntity */
            $userGroupsEntity = $entityFactory->get(UserGroupsEntity::class);

            $user = $usersEntity->get((int)$_SESSION['user_id']);
            if (!empty($user)) {
                $this->currentUser = $user;
                $this->currentUserGroup = $userGroupsEntity->get($this->currentUser->group_id);
            } else {
                unset($_SESSION['user_id']);
            }
        }

        // Намагаємося визначити, звідки прийшов користувач, і запам'ятовуємо цю інформацію
        if (!$referer = UserReferer::getUserReferer()) {
            /** @var UserReferer $userReferer */
            $userReferer = $this->SL->getService(UserReferer::class);
            $userReferer->parse();
        }
    }

    /**
     * Посилання на соцмережі для шаблонів: обрізані, без порожніх.
     *
     * Обрізаємо і на читанні, бо у вже збережених налаштуваннях лишився
     * хвостовий \r від CRLF, а він робить JSON-LD Organization невалідним.
     *
     * @param mixed $storedLinks
     * @return array<int, array{domain: string, url: string}>
     */
    public function buildSocialLinks($storedLinks)
    {
        // Не array-хінт: налаштування може виявитись рядком, і тоді фаталила б
        // кожна сторінка вітрини замість одного warning, як було раніше.
        if (!is_array($storedLinks)) {
            return ExtenderFacade::execute(__METHOD__, [], func_get_args());
        }

        $socials = [];
        foreach ($storedLinks as $socialUrl) {
            $socialUrl = trim((string)$socialUrl);
            if ($socialUrl === '') {
                continue;
            }

            $socials[] = [
                'domain' => SocialShare::getSocialDomain($socialUrl),
                'url'    => $socialUrl,
            ];
        }

        return ExtenderFacade::execute(__METHOD__, $socials, func_get_args());
    }

    /**
     * Метод, який можна розширювати модулями. Виконується перед роботою контролера
     */
    public function commonBeforeControllerProcedure()
    {
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * Метод, який можна розширювати модулями. Виконується він після роботи контролера
     * 
     * @var MetadataInterface|null $metadataHelper
     * @throws \Exception
     */
    public function commonAfterControllerProcedure($metadataHelper)
    {
        /** @var Design $design */
        $design = $this->SL->getService(Design::class);

        // Якщо в контролері не передали хелпер метаданих, встановимо стандартний
        /** @var MetadataInterface $metadataHelper */
        $metadataHelper ??= $this->SL->getService(CommonMetadataHelper::class);
        
        if ($design->getVar('h1') === null) {
            $design->assign('h1', $metadataHelper->getH1());
        }
        
        if ($design->getVar('meta_title') === null) {
            $design->assign('meta_title', $metadataHelper->getMetaTitle());
        }
        
        if ($design->getVar('meta_keywords') === null) {
            $design->assign('meta_keywords', $metadataHelper->getMetaKeywords());
        }
        
        if ($design->getVar('meta_description') === null) {
            $design->assign('meta_description', $metadataHelper->getMetaDescription());
        }
        
        if ($design->getVar('annotation') === null) {
            $design->assign('annotation', $metadataHelper->getAnnotation());
        }
        
        if ($design->getVar('description') === null) {
            $design->assign('description', $metadataHelper->getDescription());
        }

        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
    
    /**
     * Метод передає в дизайн усі змінні, які можуть там знадобитися
     * 
     * @throws \Exception
     */
    public function setDesignDataProcedure()
    {
        if (self::$initialized === true) {
            return;
        }
        
        /** @var Design $design */
        $design = $this->SL->getService(Design::class);
        /** @var Request $request */
        $request = $this->SL->getService(Request::class);
        /** @var Settings $settings */
        $settings = $this->SL->getService(Settings::class);
        /** @var Router $router */
        $router = $this->SL->getService(Router::class);
        /** @var Phone $phone */
        $phone = $this->SL->getService(Phone::class);
        /** @var FilterHelper $filterHelper */
        $filterHelper = $this->SL->getService(FilterHelper::class);
        /** @var EntityFactory $entityFactory */
        $entityFactory = $this->SL->getService(EntityFactory::class);
        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $entityFactory->get(CategoriesEntity::class);
        /** @var BlogCategoriesEntity $blogCategoriesEntity */
        $blogCategoriesEntity = $entityFactory->get(BlogCategoriesEntity::class);
        /** @var PagesEntity $pagesEntity */
        $pagesEntity = $entityFactory->get(PagesEntity::class);

        $pages = $pagesEntity->find(['visible'=>1]);
        $design->assign('pages', $pages);

        // Передаємо в дизайн DebugBarRenderer
        $design->assign('debug_bar_renderer', DebugBar::getRenderer());
        $design->assign('debug_bar_inline_assets', DebugBar::getInlineAssets());

        // Передаємо стилі та скрипти в шаблон
        /** @var FrontTemplateConfig $frontTemplateConfig */
        $frontTemplateConfig = $this->SL->getService(FrontTemplateConfig::class);
        
        $frontTemplateConfig->compileFiles();
        $design->assign('ok_head', $frontTemplateConfig->head());
        $design->assign('ok_footer', $frontTemplateConfig->footer());

        // Передаємо в дизайн назву поточного роута
        $design->assign('route_name', $router->getCurrentRouteName());
        $design->assign('current_page', $request->get('page'));

        // Передаємо переклади
        $design->assign('lang',       $this->SL->getService(FrontTranslations::class));

        $design->assign('settings',   $this->SL->getService(Settings::class));
        $design->assign('config',     $this->SL->getService(Config::class));
        $design->assign('rootUrl',    $request->getRootUrl());

        $design->assign('is_mobile',  $design->isMobile());
        $design->assign('is_tablet',  $design->isTablet());

        $design->assign('language',   $this->getCurrentLanguage());
        $design->assign('languages',  $this->getAllLanguages());

        $design->assign('base',       $request->getRootUrl());

        $design->assign('cart',       $this->SL->getService(Cart::class)->get());
        $design->assign('wishlist',   $this->SL->getService(WishList::class)->get());
        $design->assign('comparison', $this->SL->getService(Comparison::class)->get());

        $design->assign('page',       $this->getCurrentPage());
        
        $design->assign('currencies', $this->getAllCurrencies());
        $design->assign('currency',   $this->getCurrentCurrency());
        $design->assignJsVar('currency_cents', $this->getCurrentCurrency()->cents);

        $design->assign('user',       $this->getCurrentUser());
        $design->assign('group',      $this->getCurrentUserGroup());

        $design->assign('payment_methods', $this->getPaymentMethods());
        $design->assign('phone_example', $phone->getPhoneExample());

        // У знімок не кладемо: footer() пересилає весь $_GET в адресу скрипта, а
        // getKeyword() читає саме звідти. Копія лише плодила знімок на кожному
        // ajax-запиті, витісняючи знімки справжніх сторінок.
        $design->assign('keyword', $filterHelper->getKeyword());

        if (!empty($settings->get('site_social_links'))) {
            $design->assign('site_social', $this->buildSocialLinks($settings->get('site_social_links')));
        }
        
        // Категорії товарів
        $allCategories = $categoriesEntity->find();
        $this->countVisible($categoriesEntity->getCategoriesTree(), $allCategories);
        $design->assign('categories', $categoriesEntity->getCategoriesTree());
        
        // Категорії блогу
        $allBlogCategories = $blogCategoriesEntity->find();
        $this->countVisible($blogCategoriesEntity->getCategoriesTree(), $allBlogCategories);
        $design->assign('blog_categories', $blogCategoriesEntity->getCategoriesTree());

        // Передаємо лічильники
        $counters = [];
        if (!empty($settings->get('counters'))) {
            foreach ($settings->get('counters') as $c) {
                $counters[$c->position][] = $c;
            }
        }
        $design->assign('counters', $counters);
        
        // Передаємо менюшки
        $menuEntity = $entityFactory->get(MenuEntity::class);
        $menuItemsEntity = $entityFactory->get(MenuItemsEntity::class);
        $menus = $menuEntity->find(['visible' => 1]);
        if (!empty($menus)) {
            foreach ($menus as $menu) {
                $design->assign("menu", $menu);
                $all_menu_items = $menuItemsEntity->getMenuItems();
                $this->countVisible($menuItemsEntity->getMenuItemsTree((int)$menu->id), $all_menu_items, 'submenus');
                $design->assign("menu_items", $menuItemsEntity->getMenuItemsTree((int)$menu->id));
                $design->assign(MenuEntity::MENU_VAR_PREFIX . $menu->group_id, $design->fetch("menu.tpl"));
            }
        }

        // Передаємо поточний контролер
        if ($route = $router->getRouteByName($router->getCurrentRouteName())) {
            $design->assign('controller', $route['params']['controller']);
        }

        // Передаємо все, що нам прийшло постом, назад у дизайн, будемо з нього зчитувати.
        if (!empty($_POST)) {
            $requestData = [];
            foreach (array_keys($_POST) as $field) {
                $requestData[$field] = $request->post($field);
            }
            $design->assign('request_data', $requestData);
        }

        self::$initialized = true;
        
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * Метод повертає всі мови сайту з урлами
     * 
     * @return array
     * @throws \Exception
     */
    public function getAllLanguages()
    {
        foreach ($this->allLanguages as $l) {
            if ($url = $this->getLangUrl($l->id)) {
                $l->url = $url;
            }
        }
        return ExtenderFacade::execute(__METHOD__, $this->allLanguages, func_get_args());
    }

    /**
     * Метод повертає поточну мову сайту з урлом
     * 
     * @return object|null
     * @throws \Exception
     */
    public function getCurrentLanguage()
    {
        if ($url = $this->getLangUrl($this->currentLanguage->id)) {
            $this->currentLanguage->url = $url;
        }
        return ExtenderFacade::execute(__METHOD__, $this->currentLanguage, func_get_args());
    }

    /**
     * Метод повертає всі активні валюти сайту
     * 
     * @return array
     */
    public function getAllCurrencies()
    {
        return ExtenderFacade::execute(__METHOD__, $this->allCurrencies, func_get_args());
    }

    /**
     * Метод повертає поточну валюту користувача
     * 
     * @return mixed|void|null
     */
    public function getCurrentCurrency()
    {
        return ExtenderFacade::execute(__METHOD__, $this->currentCurrency, func_get_args());
    }

    /**
     * Метод повертає поточну сторінку сайту
     * 
     * @return object|null
     */
    public function getCurrentPage()
    {
        return ExtenderFacade::execute(__METHOD__, $this->currentPage, func_get_args());
    }

    /**
     * Метод повертає поточного користувача, якщо він залогінений
     * 
     * @return object|null
     */
    public function getCurrentUser()
    {
        return ExtenderFacade::execute(__METHOD__, $this->currentUser, func_get_args());
    }

    /**
     * Метод повертає групу поточного користувача, якщо він залогінений і належить якійсь групі
     *
     * @return object|null
     */
    public function getCurrentUserGroup()
    {
        return ExtenderFacade::execute(__METHOD__, $this->currentUserGroup, func_get_args());
    }

    /**
     * Метод повертає урл поточної сторінки для іншої мови, указаної як $langId
     * 
     * @param int $langId ID мови, для якої генеруємо урл
     * @return string
     * @throws \Exception
     */
    private function getLangUrl(int $langId) : string
    {
        /** @var Router $router */
        $router = $this->SL->getService(Router::class);
        if (empty($router->getCurrentRouteName())) {
            return false;
        }
        $routeParams = $router->getCurrentRouteRequiredParams();
        $route = $router->generateUrl($router->getCurrentRouteName(), $routeParams, true, $langId);
        return ExtenderFacade::execute(__METHOD__, $route, func_get_args());
    }

    /**
     * Імʼя контролера для scripts.tpl і common_js.tpl. Коли роутер замість контролера маршруту
     * віддає 404 (чи інший екран) через ErrorController, шаблони мають бачити саме його: інакше
     * scripts.tpl іде в гілку сторінки, змінних якої контролер так і не присвоїв.
     */
    public static function dynamicJsController(string $routeController, ?string $runningController): string
    {
        if ($runningController !== null && ltrim($runningController, '\\') === ltrim(Router::DEFAULT_CONTROLLER_NAMESPACE, '\\') . 'ErrorController') {
            return 'ErrorController';
        }

        return $routeController;
    }

    /**
     * Метод підготовлює дані для відображення їх у динамічних js файлах
     * Це результати компіляції файлів scripts.tpl і common_js.tpl
     */
    public function activateDynamicJs()
    {

        /** @var Router $router */
        $router = $this->SL->getService(Router::class);
        
        // Якщо прийшли не за скриптом, очищаємо всі змінні для динамічного JS
        if (($routeName = $router->getCurrentRouteName()) != 'dynamic_js' && $routeName != 'common_js' && $routeName != 'resize') {
            unset($_SESSION['dynamic_js']);
            $route = $router->getRouteByName($routeName);
            $_SESSION['dynamic_js']['controller'] = self::dynamicJsController($route['params']['controller'], Router::getCurrentControllerName());

            /** @var FrontTemplateConfig $frontTemplateConfig */
            $frontTemplateConfig = $this->SL->getService(FrontTemplateConfig::class);
            $pageKey = $frontTemplateConfig->getDynamicJsPageKey(Request::getRequestUri());

            $this->resetDynamicJsPage($pageKey);

            // Скриптові маршрути ключа не отримують: вони знімок лише читають.
            $this->SL->getService(Design::class)->setDynamicJsPageKey($pageKey);

            $this->forgetStaleDynamicJsPages();
        }

        if (($routeName = $router->getCurrentRouteName()) != 'common_js') {
            $route = $router->getRouteByName($routeName);
            $_SESSION['common_js']['controller'] = self::dynamicJsController($route['params']['controller'], Router::getCurrentControllerName());
        }
        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    /**
     * Знімок сторінки складається наново, як і спільний слот: інакше змінні
     * минулого візиту - передусім прапорці форм - лишались би в ньому назавжди.
     * Заразом запис повертається в кінець черги витіснення.
     *
     * @param string $pageKey
     * @return void
     */
    private function resetDynamicJsPage($pageKey)
    {
        unset($_SESSION[Design::DYNAMIC_JS_PAGES][$pageKey]);
    }

    /**
     * Тримає знімки в межах стелі, лишаючи найсвіжіші.
     *
     * @return void
     */
    private function forgetStaleDynamicJsPages()
    {
        if (empty($_SESSION[Design::DYNAMIC_JS_PAGES])) {
            return;
        }

        $_SESSION[Design::DYNAMIC_JS_PAGES] = array_slice(
            $_SESSION[Design::DYNAMIC_JS_PAGES],
            -Design::DYNAMIC_JS_PAGES_LIMIT,
            null,
            true
        );
    }

    /**
     * Метод перевіряє, чи є запит prg_seo_hide (це поле постом)
     * Якщо є, метод редіректить нас на вказаний урл
     *
     * PRG (Post/Redirect/Get) використовується в даному випадку для закриття деяких посилань на сайті.
     * Це досягається тим, що на сайті замість посилання на потрібну сторінку можна поставити форму
     * з типом POST і одним інпутом name="prg_seo_hide", де в значенні можна вказати АБСОЛЮТНИЙ шлях
     * куди потрібно перенаправити користувача
     *
     * @throws \Exception
     */
    public function activatePRG()
    {
        
        /** @var Request $request */
        $request = $this->SL->getService(Request::class);

        if ($prgSeoHide = $request->post("prg_seo_hide")) {
            // Адреса приходить із POST, тому вести з поточного домену не можна.
            if (SafeRedirect::isSameOrigin($prgSeoHide, Request::getDomainWithProtocol())) {
                Response::redirectTo($prgSeoHide);
                exit;
            }
        }
        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
    
    /**
     * Метод встановлює директорію, з якої потрібно брати файли шаблону (модуль або стандартний шлях)
     *
     * @throws \Exception
     */
    public function configureTemplateDirProcedure()
    {
        /** @var Module $module */
        $module = $this->SL->getService(Module::class);
        /** @var Design $design */
        $design = $this->SL->getService(Design::class);
        /** @var Router $router */
        $router = $this->SL->getService(Router::class);

        if ($route = $router->getRouteByName($router->getCurrentRouteName())) {
            //$reflector = new \ReflectionClass($route['params']['controller']);

            // Змінимо директорію шаблонів на директорію модуля
            if ($module->isModuleController($route['params']['controller'])) {
                $moduleTemplateDir = $module->generateModuleTemplateDir(
                    $module->getVendorName($route['params']['controller']),
                    $module->getModuleName($route['params']['controller'])
                );

                if (!empty($moduleTemplateDir)) {
                    $design->setModuleTemplatesDir($moduleTemplateDir);
                    $design->useModuleDir();
                }
            }
        }
        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function getPaymentMethods()
    {
        $entityFactory  = $this->SL->getService(EntityFactory::class);

        /** @var PaymentsEntity $paymentsEntity */
        $paymentsEntity = $entityFactory->get(PaymentsEntity::class);
        $paymentMethodImages = StorefrontPaymentMethods::withoutSettings($paymentsEntity->find(['enabled' => 1]));
        return ExtenderFacade::execute(__METHOD__, $paymentMethodImages, func_get_args());
    }

    /**
     * Підрахунок кількості видимих дочірніх елементів
     * 
     * @param array $items
     * @param array $allItems
     * @param string [$subItemsName = subcategories]
     */
    public function countVisible(array $items, array $allItems, $subItemsName = 'subcategories')
    {
        foreach ($items as $item) {
            if (isset($allItems[$item->parent_id]) && !isset($allItems[$item->parent_id]->count_children_visible)) {
                $allItems[$item->parent_id]->count_children_visible = 0;
            }
            if ($item->parent_id && $item->visible) {
                $allItems[$item->parent_id]->count_children_visible++;
            }
            if (isset($item->{$subItemsName})) {
                $this->countVisible($item->{$subItemsName}, $allItems, $subItemsName);
            }
        }
    }
    
}