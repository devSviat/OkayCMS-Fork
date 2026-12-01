<?php


namespace Okay\Admin\Controllers;


class StatsAdmin extends IndexAdmin
{

    /*Відображення модуля статистики продажів*/
    public function fetch()
    {
        $this->response->setContent($this->design->fetch('stats.tpl'));
    }
    
}
