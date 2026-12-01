<?php


namespace Okay\Admin\Helpers;


use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Notify;

class BackendNotifyHelper
{
    /**
     * @var Notify
     */
    private $notify;

    public function __construct(Notify $notify)
    {
        $this->notify = $notify;
    }

    public function feedbackAnswerNotify($answerFeedbackId)
    {
        if (empty($answerFeedbackId)) {
            return ExtenderFacade::execute(__METHOD__, null, func_get_args());
        }

        $this->notify->emailFeedbackAnswerFoUser($answerFeedbackId);

        ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }

    /**
     * Метод призначений для дебагу шаблонів листів з модулів.
     * Для дебагу потрібно набрати урл http://domain/backend/index.php?controller=EmailTemplatesAdmin&debug=<debugType>&foo=bar
     * Цей метод потрібно розширити ChainExtender-ом і зробити перевірку, якщо $debugEmail == <debugType>, то повернути
     * html вашого шаблону
     * 
     * @param string $debugEmail рядок, переданий у параметрі debug
     * @return false|mixed|void|null
     */
    public function debugTemplate($debugEmail)
    {
        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
}