<?php


namespace Okay\Core\Routes;


use Okay\Core\Languages;
use Okay\Core\Request;
use Okay\Core\Routes\Strategies\AbstractRouteStrategy;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;

abstract class AbstractRoute
{
    /**
     * Ця константа перевизначається в нащадках, і в ній указується
     * назва властивості Okay\Core\Setting::class, яка відповідає за визначення
     * слеша в кінці в конкретній групі роутів
     */
    const SLASH_END = '';

    /**
     * @var Settings
     */
    protected $settings;

    /**
     * @var Languages
     */
    protected $languages;

    /**
     * @var AbstractRouteStrategy
     */
    protected $strategy;

    protected $isUsesSqlToGenerate;

    // Чи дозволено виконувати SQL-запити для формування поля slug
    protected static $useSqlToGenerate = true;
    
    // Поєднання урла сутності та поля slug роута
    protected static $routeAliases;
    
    /**
     * Параметри, які були спіймані роутером за допомогою регулярних виразів
     */
    protected $params;

    public function __construct($params = [])
    {
        $this->params = $params;

        $serviceLocator = ServiceLocator::getInstance();
        $this->languages = $serviceLocator->getService(Languages::class);
        $this->settings = $serviceLocator->getService(Settings::class);
        $this->strategy = $this->getStrategy();
        $this->isUsesSqlToGenerate = $this->strategy->getIsUsesSqlToGenerate();
    }

    /**
     * Метод повідомляє, чи можуть взагалі використовуватися SQL-запити для побудови конкретного урла сутності 
     * (скажімо, діставатися категорії або )
     * 
     * @return bool
     */
    public function getIsUsesSqlToGenerate()
    {
        return $this->isUsesSqlToGenerate;
    }

    /**
     * Метод повертає, чи дозволено виконувати SQL-запити для формування поля slug (наприклад, діставати додаткові категорії
     * або шукати їх у RouterCacheEntity)
     * 
     * @return bool
     */
    public static function getUseSqlToGenerate()
    {
        return self::$useSqlToGenerate;
    }

    /**
     * Метод повідомляє генератору урлів, що заборонено виконувати додаткові запити для формування урла.
     * Може знадобитися під час роботи з небуферизованими запитами
     */
    public static function setNotUseSqlToGenerate()
    {
        self::$useSqlToGenerate = false;
    }
    
    /**
     * Метод встановлює зв'язок між урлом сутності та його slug. Може бути потрібно, коли весь slug генерується
     * динамічно (наприклад, усі батьківські категорії) і не можна виконувати запити в базу (наприклад, працюємо з 
     * небуферизованими запитами), можна встановити зв'язок урла і повністю поля slug (яке є у RouterCacheEntity)
     * 
     * @param $url
     * @param $routeAlias
     */
    public static function setUrlSlugAlias($url, $routeAlias)
    {
        self::$routeAliases[$url] = $routeAlias;
    }

    /**
     * @param \StdClass[] $mappedCacheUrlSlugByUrl Масив об'єктів, кожен з яких містить дві властивості: `url` і `slug_url`.
     *
     * @property string $url
     * @property string $slug_url
     */

    public static function mergeUrlSlugAlias($mappedCacheUrlSlugByUrl)
    {
        foreach ($mappedCacheUrlSlugByUrl ?? [] as $item) {
            self::setUrlSlugAlias($item->url, $item->slug_url);
        }
    }

    public static function getUrlSlugAlias($url)
    {
        if (!empty(self::$routeAliases[$url])) {
            return self::$routeAliases[$url];
        }
        return false;
    }
    
    public function generateRouteParams()
    {
        $url = $this->prepareUrl(Request::getRequestUri());
        [$slug, $patterns, $defaults] = $this->strategy->generateRouteParams($url);
        return new RouteParams($slug, $patterns, $defaults);
    }

    public function generateSlugUrl($url)
    {
        return $this->strategy->generateSlugUrl($url);
    }

    private function prepareUrl($uri)
    {
        $uri = $this->removeLangPrefix($uri);

        return explode('?', $uri)[0];
    }

    private function removeLangPrefix($uri)
    {
        $langLink = $this->languages->getLangLink($this->languages->getLangId());
        if (!empty($langLink)) {
            return mb_substr($uri, mb_strlen($langLink));
        }
        return $uri;
    }

    abstract public function hasSlashAtEnd();

    abstract protected function getStrategy();
}