<?php


namespace Okay\Core\Routes\Strategies;


abstract class AbstractRouteStrategy
{
    
    protected $isUsesSqlToGenerate = false;

    /**
     * Метод генерує параметри, потрібні роутеру для рендерингу сторінки
     * 
     * @param $url
     * @return mixed
     */
    abstract public function generateRouteParams($url);

    /**
     * Метод генерує та повертає урл на основі slug роута (шаблону роута)
     * 
     * @param $url
     * @return null
     */
    public function generateSlugUrl($url)
    {
        return $url;
    }
    
    public function getIsUsesSqlToGenerate()
    {
        return $this->isUsesSqlToGenerate;
    }
}