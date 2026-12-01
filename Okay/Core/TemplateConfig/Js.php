<?php


namespace Okay\Core\TemplateConfig;


class Js extends Common
{
    protected $defer = false;

    /**
     * Встановлення скрипту прапора defer.
     * defer буде додано у випадку individual = true
     * @param bool $defer
     * @return $this
     */
    public function setDefer($defer)
    {
        $this->defer = $defer;
        return $this;
    }
    
    /**
     * @return mixed
     */
    public function getDefer()
    {
        return $this->defer;
    }

}