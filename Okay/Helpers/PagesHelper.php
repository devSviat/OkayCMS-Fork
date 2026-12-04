<?php


namespace Okay\Helpers;


use Okay\Core\Modules\Extender\ExtenderFacade;

class PagesHelper
{
    /**
     * Метод перевіряє доступність сторінки для показу в контролері
     * можна перевизначити логіку роботи контролера та скасувати подальші дії
     * для цього після реалізації іншої логіки необхідно повернути true з екстендера
     *
     * @param object $page
     * @return object
     */
    public function setPage($page, $url)
    {
        if (empty($page) || (!$page->visible && !\Okay\Core\Security\SessionNames::isAdmin()) || $url == '404') {
            return ExtenderFacade::execute(__METHOD__, false, func_get_args());
        }

        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
}