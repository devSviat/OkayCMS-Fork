<?php


namespace Okay\Controllers;


use Okay\Core\Cart;
use Okay\Core\Comparison;
use Okay\Core\Config;
use Okay\Core\Router;
use Okay\Core\ServiceLocator;
use Okay\Core\WishList;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Request;
use Okay\Core\Response;
use Okay\Core\Security\CustomerCsrfToken;
use Okay\Core\Security\StorefrontGuard;
use Okay\Core\Settings;
use Okay\Helpers\MainHelper;
use Okay\Helpers\MetadataHelpers\MetadataInterface;
use Okay\Helpers\CommonHelper;
use Okay\Helpers\UserHelper;

class AbstractController
{
    
    /* Сенс класу в доступності наступних змінних у будь-якому контролері */
    public $currency;
    public $currencies;
    public $user;
    public $group;
    public $page;
    public $language;

    /** @var Design */
    protected $design;
    
    /** @var Request */
    protected $request;

    /** @var Response */
    protected $response;

    /** @var Settings */
    protected $settings;

    /** @var Config */
    protected $config;

    /** @var EntityFactory */
    protected $entityFactory;
    
    /** @var Router */
    protected $router;

    /** @var Cart */
    protected $cart;

    /** @var Comparison */
    protected $comparison;

    /** @var WishList */
    protected $wishList;

    /** @var ServiceLocator */
    protected $serviceLocator;
    
    private $metadataHelper;

    protected $languages;

    protected function setMetadataHelper(MetadataInterface $metadataHelper)
    {
        $this->metadataHelper = $metadataHelper;
    }

    /*
     * Метод, який викликається завжди перед викликом методів контролера.
     * У методі можна приймати аргументи із зазначенням типу даних, вони автоматично через DI сюди передадуться
     */
    final public function beforeController(MainHelper $mainHelper)
    {
        $mainHelper->commonBeforeControllerProcedure();
    }
    
    /*
     * Метод, який викликається завжди перед викликом методу контролера.
     * У методі можна приймати аргументи із зазначенням типу даних, вони автоматично через DI сюди передадуться
     * УВАГА! У конструкторі ці змінні ще не доступні!
     */
    final public function onInit(
        Design $design,
        Request $request,
        Response $response,
        Settings $settings,
        Config $config,
        EntityFactory $entityFactory,
        Router $router,
        Cart $cart,
        Comparison $comparison,
        WishList $wishList,
        MainHelper $mainHelper,
        CommonHelper $commonHelper,
        UserHelper $userHelper
    ) {
        $this->design       = $design;
        $this->request      = $request;
        $this->response     = $response;
        $this->settings     = $settings;
        $this->config       = $config;
        $this->router       = $router;
        $this->entityFactory  = $entityFactory;
        $this->cart           = $cart;
        $this->comparison     = $comparison;
        $this->wishList       = $wishList;
        $this->serviceLocator = ServiceLocator::getInstance();

        $mainHelper->activatePRG();
        $mainHelper->init();
        $mainHelper->activateDynamicJs();// метод має бути на початку

        $userHelper->mergeCart(true);
        $userHelper->mergeWishlist(true);
        $userHelper->mergeComparison(true);
        $userHelper->mergeBrowsedProducts(true);
        
        // Передаємо на фронт усе, що може там знадобитися
        $mainHelper->setDesignDataProcedure();
        
        $this->languages    = $mainHelper->getAllLanguages();
        $this->language     = $mainHelper->getCurrentLanguage();
        $this->page         = $mainHelper->getCurrentPage();
        $this->currencies   = $mainHelper->getAllCurrencies();
        $this->currency     = $mainHelper->getCurrentCurrency();
        $this->user         = $mainHelper->getCurrentUser();
        $this->group        = $mainHelper->getCurrentUserGroup();

        $mainHelper->configureTemplateDirProcedure();

        // Токен для форм вітрини: шаблони друкують його як
        // <input type="hidden" name="customer_csrf_token" value="{$customer_csrf_token|escape}">
        $this->design->assign('customer_csrf_token', CustomerCsrfToken::get());

        $commonHelper->rootPostProcedure();
    }

    /**
     * Токен для форм вітрини.
     *
     * @return string
     */
    protected function customerCsrfToken()
    {
        return CustomerCsrfToken::get();
    }

    /**
     * Пропускає лише POST із коректним токеном.
     * Мутуючі ендпоінти вітрини зобов'язані викликати цей метод першим.
     *
     * @return void
     */
    protected function requireCustomerCsrf($asJson = false)
    {
        $this->serviceLocator->getService(StorefrontGuard::class)->requireCustomerCsrf($asJson);
    }

    /**
     * Пропускає лише POST зі сторінки цього ж магазину.
     * Рубіж, який не залежить від того, чи друкує тема токен.
     *
     * @return void
     */
    protected function requireSameOrigin($asJson = false)
    {
        $this->serviceLocator->getService(StorefrontGuard::class)->requireSameOrigin($asJson);
    }
    
    /*
     * Метод, який викликається завжди після виклику методу контролера.
     * У методі можна приймати аргументи із зазначенням типу даних, вони автоматично через DI сюди передадуться
     */
    final public function afterController(MainHelper $mainHelper)
    {
        $mainHelper->commonAfterControllerProcedure($this->metadataHelper);
    }
    
}
