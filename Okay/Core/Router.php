<?php


namespace Okay\Core;

use Okay\Core\DebugBar\DebugBar;
use Okay\Core\Entity\Entity;
use Bramus\Router\Router as BRouter;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Modules\Modules;
use Okay\Core\Routes\RouteFactory;
use Okay\Entities\LanguagesEntity;
use Okay\Entities\RouterCacheEntity;
use Okay\Entities\PagesEntity;
use Psr\Log\LoggerInterface;

class Router {

    const DEFAULT_CONTROLLER_NAMESPACE = '\\Okay\\Controllers\\';

    private static $currentRouteName;

    /** Клас контролера, який роутер створив останнім; при 404 це ErrorController, а не контролер маршруту. */
    private static ?string $currentControllerName = null;
    private $routeParams;
    private $routeRequiredParams;
    
    private static $routes;
    private static $modulesRoutes;

    /** @var BRouter */
    private $router;

    /** @var Request */
    private $request;

    /** @var Response */
    private $response;

    /** @var EntityFactory */
    private static $entityFactory;

    /** @var ServiceLocator */
    private $serviceLocator;

    /** @var Modules */
    private $modules;

    /** @var LoggerInterface */
    private $logger;

    /** @var Config */
    private $config;

    /** @var Languages */
    private static $languages;

    /** @var Languages */
    private static $routeFactory;

    public function __construct(
        BRouter         $router,
        Request         $request,
        Response        $response,
        EntityFactory   $entityFactory,
        Languages       $languages,
        RouteFactory    $routeFactory,
        Modules         $modules,
        LoggerInterface $logger,
        Config          $config
    ) {
        
        // SL будемо використовувати лише для отримання сервісів, які запросили для контролера
        $this->serviceLocator = ServiceLocator::getInstance();
        
        $this->router        = $router;
        $this->request       = $request;
        $this->response      = $response;
        self::$entityFactory = $entityFactory;
        $this->modules       = $modules;
        self::$routeFactory  = $routeFactory;
        self::$languages     = $languages;
        $this->logger        = $logger;
        $this->config        = $config;
    }

    public static function getFrontRoutes()
    {
        self::initializeRoutes();
        $result = [];
        foreach (self::$routes as $name=>$route) {
            if (isset($route['to_front']) && $route['to_front'] === true) {
                $result[$name] = $route;
            }
        }
        
        return $result;
    }
    
    public static function getRouteByName($name)
    {
        self::initializeRoutes();
        return self::$routes[$name] ?? false;
    }

    private function getFullControllerClassName($controllerName)
    {
        if ($this->classNameHasNoNamespace($controllerName)) {
            return self::DEFAULT_CONTROLLER_NAMESPACE.$controllerName;
        }

        return $controllerName;
    }

    private function methodExists($className, $methodName)
    {
        $allClassMethods = get_class_methods($className);
        return in_array($methodName, $allClassMethods);
    }

    /**
     * Запуск роутера. Тут відбувається реєстрація всіх роутів і подальше визначення поточного роута.
     * Поточний роут визначається за полем slug із роута
     * @throws \Exception
     */
    public function run()
    {
        DebugBar::startMeasure('router', 'Router');
        self::initializeRoutes();
        $router = $this->router;
        $routes = self::$routes;
        $request = $this->request;
        
        /** @var LanguagesEntity $languagesEntity */
        $languagesEntity = self::$entityFactory->get(LanguagesEntity::class);
        
        $language = $languagesEntity->get(self::$languages->getLangId());
        
        $baseRoute = '';
        $label = self::$languages->getLangLink($language->id);

        if (!empty(trim($label, '/'))) {
            $baseRoute = '/' . trim($label, '/');
        }

        foreach ($routes as $routeName => $route) {
            if (empty($route['params']['controller']) || empty($route['params']['method'])) {
                throw new \Exception('Route "'.$routeName.'" must contain two arguments named "controller" and "method" in "params" block');
            }

            $controllerClassName = $this->getFullControllerClassName($route['params']['controller']);
            if (!class_exists($controllerClassName)) {
                throw new \Exception('Class "'.$controllerClassName.'" uses in route "'.$routeName.'" is not exists');
            }

            if (!$this->methodExists($controllerClassName, $route['params']['method'])) {
                throw new \Exception('Method "'.$route['params']['method'].'" of "'.$controllerClassName.'" class uses in route "'.$routeName.'" is not exists');
            }

            if (!empty($route['mock'])) {
                continue;
            }
            
            $pattern = $baseRoute . $this->getPattern($route, $routeName);
            
            $router->all($pattern, function(...$params) use ($router, $route, $request, $language, $baseRoute, $routeName) {

                $flexibleRoute = self::$routeFactory->create($routeName, $params);
                if ($flexibleRoute) {
                    $currentUri           = Request::getCurrentQueryPath();
                    $lastSymbolCurrentUrl = mb_substr($currentUri, -1, 1);

                    if ($flexibleRoute->hasSlashAtEnd() && $lastSymbolCurrentUrl !== "/") {
                        $this->response->redirectTo($currentUri.'/'.Request::getCurrentQueryString(), 301);
                        return;
                    }

                    if (! $flexibleRoute->hasSlashAtEnd() && $lastSymbolCurrentUrl === "/") {
                        $this->response->redirectTo(mb_substr($currentUri, 0, -1).Request::getCurrentQueryString(), 301);
                        return;
                    }
                }

                self::$currentRouteName = $routeName;
                $request->setBasePath($router->getBasePath());

                $request->setPageUrl($this->getCurrentUri(
                    $router->getCurrentUri(),
                    $baseRoute
                ));

                $routeVars = [];
                $controllerName = $route['params']['controller'];

                if ($this->classNameHasNoNamespace($controllerName)) {
                    $controllerName = self::DEFAULT_CONTROLLER_NAMESPACE . $controllerName;
                }
                $method = $route['params']['method'];

                $this->modules->registerSmartyPlugins();
                $this->modules->indexingNotInstalledModules();

                // Якщо мову вимкнено, віддамо 404
                if (!$language->enabled && !\Okay\Core\Security\SessionNames::isAdmin()) {
                    $controllerName = self::DEFAULT_CONTROLLER_NAMESPACE . 'ErrorController';
                    $method = 'pageNotFound';
                }

                // If main page after slash has a space(s), like a %20
                if (preg_match('/^[ ]+$/', $request->getPageUrl(), $matchesSpaces)) {
                    $controllerName = self::DEFAULT_CONTROLLER_NAMESPACE . 'ErrorController';
                    $method = 'pageNotFound';
                }

                /** @var PagesEntity $pagesEntity */
                $pagesEntity = self::$entityFactory->get(PagesEntity::class);
                $page = $pagesEntity->get((string) $this->request->getPageUrl());
                if (!empty($page) && empty($page->visible)) {
                    $controllerName = self::DEFAULT_CONTROLLER_NAMESPACE . 'ErrorController';
                    $method = 'pageNotFound';
                }

                $defaults = $route['defaults'] ?? [];

                preg_match_all('~{\$(.+?)}~', $route['slug'], $matches);
                $routeVars = array_merge($routeVars, $matches[1]);

                $settings = $this->serviceLocator->getService(Settings::class);
                if ((!isset($route['always_active']) || $route['always_active'] !== true) && $settings->get('site_work') === 'off' && !\Okay\Core\Security\SessionNames::isAdmin()) {
                    $controllerName = self::DEFAULT_CONTROLLER_NAMESPACE . 'ErrorController';
                    $method = 'siteDisabled';
                }

                include_once 'Okay/Core/SmartyPlugins/SmartyPlugins.php';

                DebugBar::stopMeasure('router');
                // Якщо контролер повернув false, кидаємо 404

                if ($this->config->get('debug_mode')) {
                    $result = $this->createControllerInstance($controllerName, $method, $params, $routeVars, $defaults);
                } else {
                    try {
                        $result = $this->createControllerInstance($controllerName, $method, $params, $routeVars, $defaults);
                    } catch (\Exception $exception) {
                        $this->logger->critical($exception->getMessage());
                        $result = false;
                    }
                }

                if ($result === false) {
                    $this->createControllerInstance(self::DEFAULT_CONTROLLER_NAMESPACE . 'ErrorController', 'pageNotFound', $params, $routeVars, $defaults);
                }
            });
        }

        $response = $this->response;

        $router->run(function() use ($response) {
            $response->sendContent();
        });
    }

    /**
     * Метод визначає поточну мову і встановлює її в клас Languages
     */
    public function resolveCurrentLanguage()
    {
        $languages = self::$languages->getAllLanguages();

        $languages = array_reverse($languages);
        $router = clone $this->router;

        // Якщо в урлі є префікс основної мови, редиректимо на урл без нього 
        $mainLanguage = self::$languages->getMainLanguage();
        $pattern = '/' . $mainLanguage->label . '(\/.*)?';
        $router->all($pattern, function() use ($mainLanguage) {
            $uri = preg_replace('~^/?'.$mainLanguage->label.'/?~', '', Request::getRequestUri());
            Response::redirectTo(Request::getRootUrl() . '/' . $uri, 301);
        });
        
        foreach ($languages as $language) {
            $label = self::$languages->getLangLink($language->id);
            if (!empty(trim($label, '/'))) {
                $pattern = '/' . trim($label, '/') . '(\/.*)?';
            } else {
                $pattern = '/.*';
            }

            $router->all($pattern, function() use ($language) {
                self::$languages->setLangId((int)$language->id);
            });
        }
        $router->run();
    }

    private function classNameHasNoNamespace($className)
    {
        return !str_contains($className, '\\');
    }

    private function createControllerInstance($controllerName, $methodName, $params = [], $routeVars = [], $defaults = [])
    {
        self::$currentControllerName = $controllerName;
        $controller = new $controllerName();

        $requiredParametersNames = [];
        $reflectionMethod = new \ReflectionMethod($controller, $methodName);
        foreach ($reflectionMethod->getParameters() as $parameter) {
            if ($parameter->isDefaultValueAvailable() === false) {     // Якщо параметр не має значення за замовчуванням у методі контролера
                $requiredParametersNames[] = $parameter->name;
            }
        }

        foreach ($this->getMethodParams($controller, $methodName, $params, $routeVars, $defaults, true) as $name=>$paramValue) {
            if (in_array($name, $requiredParametersNames)) {
                $this->routeRequiredParams[$name] = $paramValue;
            }
            $this->routeParams[$name] = $paramValue;
        }

        if ($this->methodExists($controller, 'beforeController')) {
            DebugBar::startMeasure("$controllerName::beforeController", "$controllerName::beforeController");
            call_user_func_array([$controller, 'beforeController'], $this->getMethodParams($controller, 'beforeController', $params, $routeVars, $defaults));
            DebugBar::stopMeasure("$controllerName::beforeController");
        }

        // Передаємо контролеру все, що запросили
        if ($this->methodExists($controller, 'onInit')) {
            DebugBar::startMeasure("$controllerName::onInit", "$controllerName::onInit");
            call_user_func_array([$controller, 'onInit'], $this->getMethodParams($controller, 'onInit', $params, $routeVars, $defaults));
            DebugBar::stopMeasure("$controllerName::onInit");
        }

        DebugBar::startMeasure("$controllerName::$methodName", "$controllerName::$methodName");
        $controllerResult = call_user_func_array([$controller, $methodName], $this->getMethodParams($controller, $methodName, $params, $routeVars, $defaults));
        DebugBar::stopMeasure("$controllerName::$methodName");

        // На 404 не викликаємо afterController
        if ($controllerResult !== false){
            if ($this->methodExists($controller, 'afterController')) {
                DebugBar::startMeasure("$controllerName::afterController", "$controllerName::afterController");
                call_user_func_array([$controller, 'afterController'], $this->getMethodParams($controller, 'afterController', $params, $routeVars, $defaults));
                DebugBar::stopMeasure("$controllerName::afterController");
            }
        }
        return $controllerResult;
    }
    
    /**
     * @return array
     * Метод повертає всі параметри, для яких не заданий type hint (текстові)
     * у вигляді асоціативного масиву, які вказані в полі slug роута
     */
    public function getCurrentRouteParams()
    {
        return $this->routeParams;
    }
    
    /**
     * @return array
     * Метод повертає всі обов'язкові параметри, для яких не заданий type hint (текстові)
     * у вигляді асоціативного масиву, які вказані в полі slug роута
     */
    public function getCurrentRouteRequiredParams()
    {
        return $this->routeRequiredParams;
    }

    /**
     * Метод додає в кеш роутів ті, яких там ще немає. У кеш потрапляють урли, для формування 
     * яких потрібно виконати додаткові дії (для товарів дістаються категорії тощо)
     * 
     * @throws \Exception
     */
    public static function generateRouterCache()
    {
        /** @var RouterCacheEntity $routerCacheEntity */
        $routerCacheEntity = self::$entityFactory->get(RouterCacheEntity::class);

        // Якщо в генерації можуть використовуватися sql запити, згенеруємо кеш для таких сторінок
        
        $categoryRoute = self::$routeFactory->create('category');
        if ($categoryRoute->getIsUsesSqlToGenerate()) {
            $urls = $routerCacheEntity->getCategoriesUrlsWithoutCache();
            foreach ($urls as $url) {
                $categoryRoute->generateSlugUrl($url);
            }
        }

        $productRoute = self::$routeFactory->create('product');
        if ($productRoute->getIsUsesSqlToGenerate()) {
            $urls = $routerCacheEntity->getProductsUrlsWithoutCache();
            foreach ($urls as $url) {
                $productRoute->generateSlugUrl($url);
            }
        }

        $blogCategoryRoute = self::$routeFactory->create('blog_category');
        if ($blogCategoryRoute->getIsUsesSqlToGenerate()) {
            $urls = $routerCacheEntity->getBlogCategoriesUrlsWithoutCache();
            foreach ($urls as $url) {
                $blogCategoryRoute->generateSlugUrl($url);
            }
        }

        $postRoute = self::$routeFactory->create('post');
        if ($postRoute->getIsUsesSqlToGenerate()) {
            $urls = $routerCacheEntity->getBlogUrlsWithoutCache();
            foreach ($urls as $url) {
                $postRoute->generateSlugUrl($url);
            }
        }
    }
    
    public static function generateUrl($routeName, $params = [], $isAbsolute = false, $langId = null)
    {
        $route = self::$routeFactory->create($routeName);
        if ($route !== false && !empty($params['url'])) {
            $params['url'] = $route->generateSlugUrl($params['url']);
        }

        if (empty($routeName)) {
            throw new \Exception('Empty param "route"');
        }

        if (!$routeInfo = self::getRouteByName($routeName)) {
            throw new \Exception("Route \"{$routeName}\" not found");
        }

        unset($params['route']);

        // Отримаємо список усіх змінних роута. Todo Винести в окремий метод
        preg_match_all('~{\$([^$]*)}~', $routeInfo['slug'], $matches);
        $routeVariables = $matches[1];

        // Перебираємо передані параметри, щоб підставити їх як елементи роута
        $urlData = [];
        $query = [];
        if (!empty($params)) {
            foreach ($params as $var => $param) {
                if (in_array($var, $routeVariables)) {
                    if (is_array($param)) {
                        $res = [];
                        foreach ($param as $paramName => $paramValue) {
                            if (!empty($paramValue)) {
                                if (is_array($paramValue)) {
                                    $res[] = $paramName . '-' . implode('_', $paramValue);
                                } else if (is_string($paramName)) {
                                    $res[] = $paramName.'-'.$paramValue;
                                } else {
                                    $res[] = $paramValue;
                                }
                            }
                        }
                        $res = implode('/', $res);
                    } else {
                        $res = $param;
                    }
                    $urlData['{$' . $var . '}'] = $res;
                } else if ($param) {
                    $query[$var] = $param;
                }
            }
        }

        $slug = $routeInfo['slug'];
        $slug = str_replace('/?', '/', $slug);
        
        $result = trim(strtr($slug, $urlData), '/');

        // Якщо це не зовнішній урл, додамо мовний префікс
        if (!preg_match('~^https?://~', $result)) {
            $result = self::$languages->getLangLink($langId) . $result;
        }

        $result = preg_replace('~{\$[^$]*}~', '', $result);
        $result = trim($result, '/');
        
        if ($isAbsolute === true) {
            $result = Request::getRootUrl() . '/' . $result;
        } else {
            // Усі урли будуємо абсолютними, відносно домену, навіть якщо сайт у підпапці, додамо і підпапку
            $result = Request::getSubDir() . '/' . $result;
        }

        $result = trim(strip_tags(htmlspecialchars($result)));
        
        // TODO тут є прихований зв'язок з FilterHelper. Це може призвести до багів, подумати над тим, щоб це вирішити
        if (is_object($route) && method_exists($route, 'hasSlashAtEnd') && $route->hasSlashAtEnd()) {
            $result = rtrim($result, '/') . '/';
            if ($query) {
                $result = $result . '?' . http_build_query($query);
            }
            return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
        } elseif ($query) {
            $result = $result . '?' . http_build_query($query);
        }

        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }
    
    /**
     * @return string
     *
     * Метод повертає ім'я поточного роута
     */
    public static function getCurrentControllerName(): ?string
    {
        return self::$currentControllerName;
    }

    public static function getCurrentRouteName()
    {
        return self::$currentRouteName;
    }

    /**
     * Метод на підставі поля slug роута генерує регулярний вираз
     * @param array $route
     * @param string $routeName
     * @return string pattern
     */
    public function getPattern($route, $routeName)
    {
        $pattern = !empty($route['patterns']) ? strtr($route['slug'], $route['patterns']) : $route['slug'];
        $pattern = trim(preg_replace('~{\$.+?}~', '([^/]+)', $pattern), '/');
        return ExtenderFacade::execute(__METHOD__, !empty($pattern) ? '/' . $pattern : $pattern, func_get_args());
    }

    /**
     * Додає нові маршрути до реєстру класу роутера
     * @param array $routes
     * @throws \Exception Route name already uses
     * @return void
     */
    public static function bindRoutes(array $routes)
    {
        foreach ($routes as $routeName => $route) {
            self::$modulesRoutes[$routeName] = $route;
        }
    }

    /**
     * @param $controller
     * @param $methodName
     * @param array $routeParams
     * @param array $routeVars
     * @param array $defaults
     * @param bool $stringOnly - повертати всі параметри чи лише текстові
     * @return array асоціативний масив, де ключ - назва параметра, 
     * значення - екземпляр класу, який вказали як Type hint, або рядок, що відповідає частині урла
     * @throws \ReflectionException
     */
    private function getMethodParams($controller, $methodName, $routeParams = [], $routeVars = [], $defaults = [], $stringOnly = false)
    {
        $methodParams = [];
        $allParams = [];
        
        // Перебираємо змінні роута, щоб заповнити їх типовими значеннями
        if (!empty($routeVars)) {
            foreach ($routeVars as $key => $routeVar) {
                $param = $routeParams[$key] ?? null;
                $param = strip_tags(htmlspecialchars((string)$param));
                
                $allParams[$routeVar] = (empty($param) && !empty($defaults['{$' . $routeVar . '}']) ? $defaults['{$' . $routeVar . '}'] : $param);
            }
        }
        
        // Проходимося рефлексією по параметрах методу, визначаємо їх тип і намагаємося через DI передати потрібний об'єкт
        // Якщо тип не вказано, тоді зв'язуємо назву змінної в полі slug роута з назвою аргумента методу
        $reflectionMethod = new \ReflectionMethod($controller, $methodName);
        foreach ($reflectionMethod->getParameters() as $parameter) {
            
            if (($parameterType = $parameter->getType()) !== null) { // якщо для аргумента вказано type hint, передамо екземпляр відповідного класу
                if ($stringOnly === false) {
                    $parameterName = $parameterType->getName();
                    // Визначаємо, це Entity чи сервіс із DI
                    if (is_subclass_of($parameterName, Entity::class)) {
                        $methodParams[$parameter->name] = self::$entityFactory->get($parameterName);
                    } else {
                        $methodParams[$parameter->name] = $this->serviceLocator->getService($parameterName);
                    }
                }
            } elseif (!empty($allParams[$parameter->name]) || array_key_exists($parameter->name, $allParams)) { // якщо тип не вказано, передаємо рядкову змінну як значення з поля slug (те, що потрапило під регулярку)
                $methodParams[$parameter->name] = $allParams[$parameter->name];
            } elseif (!empty($defaults['{$' . $parameter->name . '}'])) { // на крайній випадок, може, у полі defaults роута вказано значення цієї змінної
                $methodParams[$parameter->name] = $defaults['{$' . $parameter->name . '}'];
            } elseif ($parameter->isDefaultValueAvailable() === false) { // Якщо не знайшли значення аргументу, і він не має значення за замовчуванням у методі контролера, помилка
                $controllerName = $reflectionMethod->getDeclaringClass()->name;
                throw new \Exception("Missing argument \"\${$parameter->name}\" in \"{$controllerName}->{$methodName}()\"");
            }
        }

        return $methodParams;
    }

    private function getCurrentUri($currentUri, $baseUri)
    {
        return preg_replace('~^('.$baseUri.'/?)(.*)$~', '$2', $currentUri);
    }

    /**
     * Метод ініціалізує системні роути, викликати можна скільки завгодно, відпрацює лише раз
     */
    private static function initializeRoutes()
    {
        if (($routes = require_once 'Okay/Core/config/routes.php') && is_array($routes)) {
            
            if (!empty(self::$modulesRoutes)) {
                $modulesRoutes = [];
                foreach (self::$modulesRoutes as $routeName => $route) {
                    if (array_key_exists($routeName, $routes)) {
                        if ($route['overwrite'] == true) {
                            $modulesRoutes[$routeName] = $route;
                        } else {
                            throw new \Exception('Route name "' . $routeName . '" already uses');
                        }
                    } else {
                        $modulesRoutes[$routeName] = $route;
                    }
                }
                $routes = array_merge($modulesRoutes, $routes);
            }
            
            self::$routes = $routes;
        }
    }
    
}
