<?php


namespace Okay\Core\TemplateConfig;


use DebugBar\JavascriptRenderer;
use Okay\Core\BackendTranslations;
use Okay\Core\Config;
use Okay\Core\DebugBar\DebugBar;
use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Modules\Module;
use Okay\Core\Modules\Modules;
use Okay\Core\Router;
use Okay\Core\Security\SessionNames;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;
use Okay\Entities\ManagersEntity;
use Psr\Log\LoggerInterface;

class FrontTemplateConfig
{
    const TYPE_JS = 'js';
    const TYPE_CSS = 'css';

    private $rootDir;
    private $scriptsDefer;
    
    private $themeSettingsFileName;
    private $theme;
    private $adminTheme;
    private $adminThemeManagers;
    private $compileCssDir;
    private $compileJsDir;
    private $registeredTemplateFiles = false;

    private $modules;
    private $module;
    private $config;
    private $jsConfig;
    private $cssConfig;
    
    private $headCssFilename;
    private $headIndividualCssFilenames;
    private $headJsFilename;
    private $headIndividualJsFilenames;
    private $footerCssFilename;
    private $footerIndividualCssFilenames;
    private $footerJsFilename;
    private $footerIndividualJsFilenames;

    public function __construct(
        Modules $modules,
        Module $module,
        Settings $settings,
        Config $config,
        $rootDir,
        $scriptsDefer,
        $themeSettingsFileName,
        $compileCssDir,
        $compileJsDir
    ) {

        $this->theme = $settings->get('theme');
        $this->adminTheme = $settings->get('admin_theme');
        $this->adminThemeManagers = $settings->get('admin_theme_managers');
        $settingsFile = 'design/' . $this->getTheme() . '/css/' . $themeSettingsFileName;
        
        $this->modules = $modules;
        $this->module = $module;
        $this->config = $config;
        $this->jsConfig = new JsConfig();
        $this->cssConfig = new CssConfig($rootDir, $settingsFile);
        
        $this->rootDir = $rootDir;
        $this->scriptsDefer = $scriptsDefer;
        $this->themeSettingsFileName = $themeSettingsFileName;
        $this->compileCssDir = $compileCssDir;
        $this->compileJsDir = $compileJsDir;

        // Провал тут не критичний: кеш просто не запишеться, сторінка лишається робочою.
        // Попередження придушуємо навмисно - інакше воно повторюється на кожному запиті.
        foreach ([$this->compileCssDir, $this->compileJsDir] as $compileDir) {
            if (!is_dir($compileDir)) {
                @mkdir($compileDir, 0777, true);
            }
        }
    }

    public function __destruct()
    {
        // Інвалідація скомпільованих js і css файлів
        $css = glob($this->rootDir . $this->compileCssDir . $this->getTheme() . ".*.css");
        $cssMaps = glob($this->rootDir . $this->compileCssDir . $this->getTheme() . ".*.css.map");
        $js = glob($this->rootDir . $this->compileJsDir . $this->getTheme() . ".*.js");

        $cacheFiles = array_merge($css, $cssMaps, $js);
        if (is_array($cacheFiles)) {
            foreach ($cacheFiles as $f) {
                $fileTime = filemtime($f);
                // Якщо файл редагувався понад тиждень тому, видалимо його, найімовірніше він уже не потрібен
                if ($fileTime !== false && time() - $fileTime > 604800) {
                    @unlink($f);
                }
            }
        }
    }
    
    public function getTheme()
    {
        // Якщо тему вже видалено, вимкнемо її для адміна
        if (!empty($this->adminTheme) && !is_dir(__DIR__ . '/../../../design/' . $this->adminTheme . '/html')) {
            $SL = ServiceLocator::getInstance();

            /** @var Settings $settings */
            $settings = $SL->getService(Settings::class);

            $settings->set('admin_theme', '');
            $this->adminTheme = '';
        }

        $adminTheme = $this->adminTheme;
        $adminThemeManagers = $this->adminThemeManagers;
        if (!empty($_COOKIE['admin_login']) && !empty($adminTheme) && $this->theme != $this->adminTheme) {
            if (empty($adminThemeManagers) || in_array($_COOKIE['admin_login'], $this->adminThemeManagers)) {
                return $this->adminTheme;
            }
        }

        return $this->theme;
    }

    /**
     * Метод повертає всі зареєстровані css з активного шаблону, потрібно, щоб в адмінці в редакторі їх підставити
     *
     * @return array
     */
    public function getRegisteredCss()
    {
        $this->registerTemplateFiles();

        $css = [];

        // Підключаємо основний файл стилів
        if (($cssFilename = $this->cssConfig->compileRegistered(TC_POSITION_HEAD, $this->compileCssDir, $this->getTheme())) !== '') {
            $css[] = $cssFilename;
        }

        // Підключаємо додаткові індивідуальні файли стилів
        if (($individualCss_filenames = $this->cssConfig->compileRegisteredIndividual(TC_POSITION_HEAD, $this->compileCssDir, $this->getTheme())) !== []) {
            foreach ($individualCss_filenames as $cssFilename) {
                $css[] = $cssFilename;
            }
        }

        // Підключаємо основний файл стилів
        if (($cssFilename = $this->cssConfig->compileRegistered(TC_POSITION_FOOTER, $this->compileCssDir, $this->getTheme())) !== '') {
            $css[] = $cssFilename;
        }

        // Підключаємо додаткові індивідуальні файли стилів
        if (($individualCss_filenames = $this->cssConfig->compileRegisteredIndividual(TC_POSITION_FOOTER, $this->compileCssDir, $this->getTheme())) !== []) {
            foreach ($individualCss_filenames as $cssFilename) {
                $css[] = $cssFilename;
            }
        }

        return $css;
    }
    
    /**
     * Метод повертає теги підключення всіх зареєстрованих js і css для блока head
     * @return string
     * @throws \Exception
     */
    public function head()
    {

        $SL = ServiceLocator::getInstance();

        /** @var LoggerInterface $logger */
        $logger = $SL->getService(LoggerInterface::class);

        /** @var Config $config */
        $config = $SL->getService(Config::class);

        $head = '';

        // Додаємо в шапку предзавантажувачі
        if ($this->config->get('preload_head_css')) {
            if ($this->headCssFilename !== '') {
                $head .= "<link href=\"{$this->headCssFilename}\" as=\"style\" rel=\"preload\">" . PHP_EOL;
            }
        }
        if ($this->config->get('preload_footer_css')) {
            if ($this->footerCssFilename !== '') {
                $head .= "<link href=\"{$this->footerCssFilename}\" as=\"style\" rel=\"preload\">" . PHP_EOL;
            }
        }
        if ($this->config->get('preload_head_js')) {
            if ($this->headJsFilename !== '') {
                $head .= "<link href=\"{$this->headJsFilename}\" as=\"script\" rel=\"preload\">" . PHP_EOL;
            }
        }
        if ($this->config->get('preload_footer_js')) {
            if ($this->footerJsFilename !== '') {
                $head .= "<link href=\"{$this->footerJsFilename}\" as=\"script\" rel=\"preload\">" . PHP_EOL;
            }
        }

        if ($this->headIndividualCssFilenames !== []) {
            foreach ($this->headIndividualCssFilenames as $originalFullFilePath => $filename) {
                if ($this->cssConfig->isPreload($originalFullFilePath)) {
                    $head .= "<link href=\"{$filename}\" as=\"style\" rel=\"preload\">" . PHP_EOL;
                }
            }
        }

        if ($this->headIndividualJsFilenames !== []) {
            foreach ($this->headIndividualJsFilenames as $originalFullFilePath => $filename) {
                if ($this->jsConfig->isPreload($originalFullFilePath)) {
                    $head .= "<link href=\"{$filename}\" as=\"script\" rel=\"preload\">" . PHP_EOL;
                }
            }
        }

        if ($this->footerIndividualCssFilenames !== []) {
            foreach ($this->footerIndividualCssFilenames as $originalFullFilePath => $filename) {
                if ($this->cssConfig->isPreload($originalFullFilePath)) {
                    $head .= "<link href=\"{$filename}\" as=\"style\" rel=\"preload\">" . PHP_EOL;
                }
            }
        }

        if ($this->footerIndividualJsFilenames !== []) {
            foreach ($this->footerIndividualJsFilenames as $originalFullFilePath => $filename) {
                if ($this->jsConfig->isPreload($originalFullFilePath)) {
                    $head .= "<link href=\"{$filename}\" as=\"script\" rel=\"preload\">" . PHP_EOL;
                }
            }
        }
        
        // Підключаємо динамічний JS (scripts.tpl)
        $commonJsFile = "design/" . $this->getTheme() . "/html/common_js.tpl";
        if (is_file($commonJsFile)) {
            $filename = md5_file($commonJsFile) . json_encode($_GET);
            if (isset($_SESSION['common_js'])) {
                $filename .= json_encode($_SESSION['common_js']);
            }

            $filename = md5($filename);

            $getParams = (!empty($_GET) ? "?" . http_build_query($_GET) : '');
            $head .= "<script src=\"" . Router::generateUrl('common_js', ['fileId' => $filename]) . $getParams . "\"" . ($this->scriptsDefer == true ? " defer" : '') . "></script>" . PHP_EOL;
        } else {
            $logger->error("File \"$commonJsFile\" not found");
        }

        $head .= $this->getIncludeHtml(TC_POSITION_HEAD);

        if ($config->get('dev_mode') == true) {
            $head .= '<style>
                .design_block_parent_element {
                    position: relative;
                    border: 1px solid transparent;
                    min-height: 15px;
                }
                .design_block_parent_element.focus {
                    border: 1px solid red;
                }
                .fn_design_block_name {
                    position: absolute;
                    top: -9px;
                    left: 15px;
                    background-color: #fff;
                    padding: 0 10px;
                    box-sizing: border-box;
                    font-size: 14px;
                    line-height: 14px;
                    font-weight: 700;
                    color: red;
                    cursor: pointer;
                    z-index: 1000;
                }
                .fn_design_block_name:hover {
                    z-index: 1100;
                }
            </style>';
        }

        return $head;

    }
    
    /**
     * Метод повертає теги підключення всіх зареєстрованих js і css для футера
     * @return string
     * @throws \Exception
     */
    public function footer()
    {
        $SL = ServiceLocator::getInstance();

        /** @var Design $design */
        $design = $SL->getService(Design::class);

        /** @var EntityFactory $entityFactory */
        $entityFactory = $SL->getService(EntityFactory::class);

        /** @var LoggerInterface $logger */
        $logger = $SL->getService(LoggerInterface::class);

        /** @var ManagersEntity $managersEntity */
        $managersEntity = $entityFactory->get(ManagersEntity::class);

        $footer = $this->getIncludeHtml(TC_POSITION_FOOTER);

        $adminLogin = SessionNames::adminLogin();
        if ($adminLogin !== null && ($manager = $managersEntity->get($adminLogin))) {

            $templatesDir = $design->getTemplatesDir();
            $compiledDir = $design->getCompiledDir();

            $design->setTemplatesDir('backend/design/html');
            $design->setCompiledDir('backend/design/compiled');

            // Переклад адмінки
            /** @var BackendTranslations $backendTranslations */
            $backendTranslations = $SL->getService(BackendTranslations::class);
            $backendTranslations->initTranslations($manager->lang);
            $design->assign('scripts_defer', $this->scriptsDefer);
            $design->assign('btr', $backendTranslations);
            $footer .= $design->fetch('admintooltip.tpl');

            // Повертаємо налаштування компілювання файлів smarty
            $design->setTemplatesDir($templatesDir);
            $design->setCompiledDir($compiledDir);

        }

        // Підключаємо динамічний JS (scripts.tpl)
        $dynamicJsFile = "design/" . $this->getTheme() . "/html/scripts.tpl";
        if (is_file($dynamicJsFile)) {
            // Той самий ключ, під яким сторінка склала свої змінні: інакше скрипт
            // забере знімок сусідньої вкладки.
            $filename = $design->getDynamicJsPageKey() ?: md5(md5_file($dynamicJsFile) . json_encode($_GET));

            $getParams = (!empty($_GET) ? "?" . http_build_query($_GET) : '');
            $footer .= "<script src=\"" . Router::generateUrl('dynamic_js', ['fileId' => $filename]) . $getParams . "\"" . ($this->scriptsDefer == true ? " defer" : '') . "></script>" . PHP_EOL;
        } else {
            $logger->error("File \"$dynamicJsFile\" not found");
        }

        return $footer;
    }

    /**
     * Ключ, що звʼязує сторінку з її окремим запитом за scripts.tpl. Береться з
     * адреси сторінки цілком: імені маршруту замало — його ділять і дві
     * категорії, і дві мови однієї сторінки.
     *
     * @param string $requestUri
     * @return string
     */
    public function getDynamicJsPageKey($requestUri)
    {
        $dynamicJsFile = "design/" . $this->getTheme() . "/html/scripts.tpl";

        return md5(implode('|', [
            is_file($dynamicJsFile) ? md5_file($dynamicJsFile) : '',
            $requestUri,
        ]));
    }

    public function clearCompiled()
    {
        $cache_directories = [
            $this->compileCssDir,
            $this->compileJsDir,
        ];

        foreach ($cache_directories as $dir) {
            if (is_dir($dir)) {
                foreach (scandir($dir) as $file) {
                    if (!in_array($file, [".", ".."])) {
                        @unlink($dir . $file);
                    }
                }
            }
        }
    }

    public function getCssVariables()
    {
        return $this->cssConfig->getCssVariables();
    }

    public function updateCssVariables($variables)
    {
        return $this->cssConfig->updateCssVariables($variables);
    }

    /**
     * метод компілює індивідуальний CSS файл, який підключили через смарті плагін
     * @param $filename
     * @param string $dir
     * @return string
     */
    public function compilePluginIndividualCss($filename, $dir = null)
    {
        if ($filename != $this->themeSettingsFileName && $this->checkFile($filename, self::TYPE_CSS, $dir) === true) {
            $fullFilePath = $this->getFullPath($filename, self::TYPE_CSS, $dir);
            $compiledFilename =   $this->cssConfig->compileIndividual($fullFilePath, $this->compileCssDir, $this->getTheme());
            return !empty($compiledFilename) ? "<link href=\"{$compiledFilename}\" type=\"text/css\" rel=\"stylesheet\">" . PHP_EOL : '';
        }
        return '';
    }

    /**
     * метод компілює індивідуальний JS файл, який підключили через смарті плагін
     * @param $filename
     * @param string $dir
     * @param bool $defer
     * @return string
     */
    public function compilePluginIndividualJs($filename, $dir = null, $defer = false)
    {
        if ($this->checkFile($filename, self::TYPE_JS, $dir) === true) {
            $fullFilePath = $this->getFullPath($filename, self::TYPE_JS, $dir);
            $compiledFilename =  $this->jsConfig->compileIndividual($fullFilePath, $this->compileCssDir, $this->getTheme());
            return !empty($compiledFilename) ? "<script src=\"{$compiledFilename}\"" . ($defer === true ? " defer" : '') . "></script>" . PHP_EOL : '';
        }
        return '';
    }
    
    
    public function compileFiles()
    {
        $this->registerTemplateFiles();
        $this->registerDebugBarFiles();

        // Підключаємо основний файл стилів
        $this->headCssFilename = $this->cssConfig->compileRegistered(TC_POSITION_HEAD, $this->compileCssDir, $this->getTheme());

        // Підключаємо додаткові індивідуальні файли стилів
        $this->headIndividualCssFilenames = $this->cssConfig->compileRegisteredIndividual(TC_POSITION_HEAD, $this->compileCssDir, $this->getTheme());

        // Підключаємо основний JS файл
        $this->headJsFilename = $this->jsConfig->compileRegistered(TC_POSITION_HEAD, $this->compileJsDir, $this->getTheme());

        // Підключаємо додаткові індивідуальні JS файли
        $this->headIndividualJsFilenames = $this->jsConfig->compileRegisteredIndividual(TC_POSITION_HEAD, $this->compileJsDir, $this->getTheme());
        
        // footer
        // Підключаємо основний файл стилів
        $this->footerCssFilename = $this->cssConfig->compileRegistered(TC_POSITION_FOOTER, $this->compileCssDir, $this->getTheme());

        // Підключаємо додаткові індивідуальні файли стилів
        $this->footerIndividualCssFilenames = $this->cssConfig->compileRegisteredIndividual(TC_POSITION_FOOTER, $this->compileCssDir, $this->getTheme());

        // Підключаємо основний JS файл
        $this->footerJsFilename = $this->jsConfig->compileRegistered(TC_POSITION_FOOTER, $this->compileJsDir, $this->getTheme());

        // Підключаємо додаткові індивідуальні JS файли
        $this->footerIndividualJsFilenames = $this->jsConfig->compileRegisteredIndividual(TC_POSITION_FOOTER, $this->compileJsDir, $this->getTheme());
        
    }
    
    /**
     * @param string $position
     * @return string html для підключення js і css шаблону
     * @throws \Exception
     */
    private function getIncludeHtml($position = null)
    {
        $includeHtml = '';
        if (empty($position) || $position == TC_POSITION_HEAD) {
            
            // Підключаємо основний файл стилів
            if ($this->headCssFilename !== '') {
                $includeHtml .= "<link href=\"{$this->headCssFilename}\" type=\"text/css\" rel=\"stylesheet\">" . PHP_EOL;
            }

            // Підключаємо додаткові індивідуальні файли стилів
            if ($this->headIndividualCssFilenames !== []) {
                foreach ($this->headIndividualCssFilenames as $filename) {
                    $includeHtml .= $this->compileIndividualCss($filename);
                }
            }

            // Підключаємо основний JS файл
            if ($this->headJsFilename !== '') {
                $includeHtml .= "<script src=\"{$this->headJsFilename}\"" . ($this->scriptsDefer == true ? " defer" : '') . "></script>" . PHP_EOL;
            }

            // Підключаємо додаткові індивідуальні JS файли
            if ($this->headIndividualJsFilenames !== []) {
                foreach ($this->headIndividualJsFilenames as $filename) {
                    $includeHtml .= $this->compileIndividualJs($filename);
                }
            }
        } else {
            // Підключаємо основний файл стилів
            if ($this->footerCssFilename !== '') {
                $includeHtml .= "<link href=\"{$this->footerCssFilename}\" type=\"text/css\" rel=\"stylesheet\">" . PHP_EOL;
            }

            // Підключаємо додаткові індивідуальні файли стилів
            if ($this->footerIndividualCssFilenames !== []) {
                foreach ($this->footerIndividualCssFilenames as $filename) {
                    $includeHtml .= $this->compileIndividualCss($filename);
                }
            }

            // Підключаємо основний JS файл
            if ($this->footerJsFilename !== '') {
                $includeHtml .= "<script src=\"{$this->footerJsFilename}\"" . ($this->scriptsDefer == true ? " defer" : '') . "></script>" . PHP_EOL;
            }

            // Підключаємо додаткові індивідуальні JS файли
            if ($this->footerIndividualJsFilenames !== []) {
                foreach ($this->footerIndividualJsFilenames as $filename) {
                    $includeHtml .= $this->compileIndividualJs($filename);
                }
            }
        }

        return $includeHtml;
    }

    private function compileIndividualCss($filename): string
    {
        return "<link href=\"{$filename}\" type=\"text/css\" rel=\"stylesheet\"" .
            $this->compileElementAttributes($this->cssConfig->getAttributes($filename)) .
            ">" . PHP_EOL;
    }

    private function compileIndividualJs(string $filename): string
    {
        return "<script src=\"{$filename}\"" .
            ($this->jsConfig->hasDefer($filename) ? " defer" : '') .
            $this->compileElementAttributes($this->jsConfig->getAttributes($filename)) .
            "></script>".PHP_EOL;
    }

    private function compileElementAttributes($attributes): string
    {
        if ($attributes) {
            return ' '.implode(' ', array_map(fn($attribute, $value) => "$attribute=\"$value\"", array_keys($attributes), $attributes));
        } else {
            return '';
        }
    }
    
    private function checkFile($filename, $type, $dir = null)
    {
        // файли по http реєструвати не можна
        if (preg_match('~^(https?:)?//~', $filename)) {
            return false;
        }

        $file = $this->getFullPath($filename, $type, $dir);
        return (bool)file_exists($file);
    }
    
    private function getFullPath($filename, $type, $dir = null)
    {
        $directory =  $this->rootDir;
        if ($dir !== null) {
            // Список у подвійних лапках: в одинарних \t\n\r\0\x0B - це не пробільні
            // символи, а літери, і trim зрізав би їх із кінця самого шляху.
            $directory .= trim($dir, " \t\n\r\0\x0B/") . '/';
        } else {
            $directory .= 'design/' . $this->getTheme() . '/' . $type . '/';
        }
        return $directory . $filename;
    }
    
    private function registerTemplateFiles()
    {
        if ($this->registeredTemplateFiles === true) {
            return;
        }

        if (($themeJs = include 'design/' . $this->getTheme() . '/js.php') && is_array($themeJs)) {
            /** @var Js $jsItem */
            foreach ($themeJs as $jsItem) {
                if ($this->checkFile($jsItem->getFilename(), self::TYPE_JS, $jsItem->getDir()) === true) {
                    $fullPath = $this->getFullPath($jsItem->getFilename(), self::TYPE_JS, $jsItem->getDir());
                    $this->jsConfig->register($jsItem, $fullPath);
                }
            }
        }

        if (($themeCss = include 'design/' . $this->getTheme() . '/css.php') && is_array($themeCss)) {
            /** @var Css $cssItem */
            foreach ($themeCss as $cssItem) {
                // Файл налаштувань шаблону реєструвати не потрібно
                if ($cssItem->getFilename() != $this->themeSettingsFileName && $this->checkFile($cssItem->getFilename(), self::TYPE_CSS, $cssItem->getDir()) === true) {
                    $fullPath = $this->getFullPath($cssItem->getFilename(), self::TYPE_CSS, $cssItem->getDir());
                    $this->cssConfig->register($cssItem, $fullPath);
                }
            }
        }

        $runningModules = $this->modules->getRunningModules();
        foreach ($runningModules as $runningModule) {

            //  пропускаємо не активовані модулі
            if (empty($runningModule['is_active'])) {
                continue;
            }

            $moduleThemesDir = $this->module->getModuleDirectory($runningModule['vendor'], $runningModule['module_name']) . 'design/';

            if (file_exists($moduleThemesDir . 'css.php') && ($moduleCss = include $moduleThemesDir . 'css.php') && is_array($moduleCss)) {
                /** @var Css $cssItem */
                foreach ($moduleCss as $cssItem) {
                    if ($cssItem->getDir() === null) {
                        $cssDir = $this->getModuleCssDirGivenPriority($cssItem, $runningModule);
                        $cssItem->setDir($cssDir);
                    }
                    $this->cssConfig->register($cssItem, $cssItem->getDir() . $cssItem->getFilename());
                }
            }

            if (file_exists($moduleThemesDir . 'js.php') && ($moduleJs = include $moduleThemesDir . 'js.php') && is_array($moduleJs)) {

                /** @var Js $jsItem */
                foreach ($moduleJs as $jsItem) {
                    if ($jsItem->getDir() === null) {
                        $jsDir = $this->getModuleJsDirGivenPriority($jsItem, $runningModule);
                        $jsItem->setDir($jsDir);
                    }

                    $this->jsConfig->register($jsItem, $jsItem->getDir() . $jsItem->getFilename());
                }
            }
        }

        $this->registeredTemplateFiles = true;
    }

    /**
     * Метод реєструє асети для панелі налагодження
     */
    private function registerDebugBarFiles()
    {
        /** @var JavascriptRenderer $debugBarRenderer */
        if ($debugBarRenderer = DebugBar::getRenderer()) {
            // Файлові асети бібліотеки. Inline-асети сюди не потрапляють — їх віддає
            // DebugBar::getInlineAssets() прямо в шаблон.
            $assets = $debugBarRenderer->getAssets($debugBarRenderer::RELATIVE_PATH);

            foreach ($assets['css'] as $cssFilePath) {
                $this->cssConfig->register(
                    new Css('debug_bar_'.pathinfo($cssFilePath, PATHINFO_BASENAME))
                        ->setPosition('footer')
                        ->setIndividual(true),
                    $cssFilePath
                );
            }

            foreach ($assets['js'] as $jsFilePath) {
                $this->jsConfig->register(
                    new Js('debug_bar_'.pathinfo($jsFilePath, PATHINFO_BASENAME))
                        ->setPosition('footer')
                        ->setIndividual(true),
                    $jsFilePath
                );
            }
        }
    }

    /**
     * Метод повертає шлях до css файлу з урахуванням того, що його могли перевизначити в дизайні для кастомізації
     * 
     * @param Css $cssItem
     * @param $module
     * @return string
     * @throws \Exception
     */
    private function getModuleCssDirGivenPriority(Css $cssItem, $module)
    {
        $moduleThemesDir = $this->module->getModuleDirectory($module['vendor'], $module['module_name']) . 'design/';

        $moduleInnerThemeCssDir = './design/'.$this->getTheme().'/modules/'.$module['vendor'].'/'.$module['module_name'].'/css';
        if (file_exists($moduleInnerThemeCssDir.'/'.$cssItem->getFilename())) {
            return $moduleInnerThemeCssDir;
        }

        return $moduleThemesDir . 'css/';
    }

    /**
     * Метод повертає шлях до js файлу з урахуванням того, що його могли перевизначити в дизайні для кастомізації
     * 
     * @param Js $jsItem
     * @param $module
     * @return string
     * @throws \Exception
     */
    private function getModuleJsDirGivenPriority(Js $jsItem, $module)
    {
        $moduleThemesDir = $this->module->getModuleDirectory($module['vendor'], $module['module_name']) . 'design/';

        $moduleInnerThemeJsDir = './design/'.$this->getTheme().'/modules/'.$module['vendor'].'/'.$module['module_name'].'/js/';
        if (file_exists($moduleInnerThemeJsDir.$jsItem->getFilename())) {
            return $moduleInnerThemeJsDir;
        }

        return $moduleThemesDir . 'js/';
    }
    
}