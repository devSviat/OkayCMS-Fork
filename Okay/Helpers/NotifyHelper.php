<?php


namespace Okay\Helpers;


use Okay\Core\Modules\Extender\ExtenderFacade;

class NotifyHelper
{
    /**
     * Метод викликається безпосередньо перед відправкою листа про замовлення адміну. Лист буде відправлено
     * 
     * @param $order
     */
    public function finalEmailOrderAdmin($order)
    {
        ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    /**
     * Метод викликається безпосередньо перед відправкою листа про замовлення користувачу. Лист буде відправлено
     *
     * @param $order
     */
    public function finalEmailOrderUser($order)
    {
        ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    /**
     * Метод викликається безпосередньо перед відправкою листа адміну про новий коментар. Лист буде відправлено
     *
     * @param $comment
     */
    public function finalEmailCommentAdmin($comment)
    {
        ExtenderFacade::execute(__METHOD__, $comment, func_get_args());
    }
    
    /**
     * Метод викликається безпосередньо перед відправкою листа про заявку на зворотний дзвінок. Лист буде відправлено
     *
     * @param $callback
     */
    public function finalEmailCallbackAdmin($callback)
    {
        ExtenderFacade::execute(__METHOD__, $callback, func_get_args());
    }
    
    /**
     * Метод викликається безпосередньо перед відправкою листа користувачу про відповідь на коментар. Лист буде відправлено
     *
     * @param $comment
     */
    public function finalEmailCommentAnswerToUser($comment)
    {
        ExtenderFacade::execute(__METHOD__, $comment, func_get_args());
    }
    
    /**
     * Метод викликається безпосередньо перед відправкою листа користувачу про скидання пароля. Лист буде відправлено
     *
     * @param $user
     * @param $code
     */
    public function finalEmailPasswordRemind($user, $code)
    {
        ExtenderFacade::execute(__METHOD__, $user, func_get_args());
    }
    
    /**
     * Метод викликається безпосередньо перед відправкою листа користувачу з відповіддю на заявку у зворотний зв'язок. Лист буде відправлено
     *
     * @param $feedback
     * @param $text
     */
    public function finalEmailFeedbackAnswerForUser($feedback, $text)
    {
        ExtenderFacade::execute(__METHOD__, $feedback, func_get_args());
    }
    
    /**
     * Метод викликається безпосередньо перед відправкою листа адміну про заявку у зворотний зв'язок . Лист буде відправлено
     *
     * @param $feedback
     */
    public function finalEmailFeedbackAdmin($feedback)
    {
        ExtenderFacade::execute(__METHOD__, $feedback, func_get_args());
    }
    
    /**
     * Метод викликається безпосередньо перед відправкою листа про скидання пароля адміністратора. Лист буде відправлено
     *
     * @param $email
     * @param $code
     */
    public function finalEmailPasswordRecoveryAdmin($email, $code)
    {
        ExtenderFacade::execute(__METHOD__, $email, func_get_args());
    }

    /**
     * @param $order
     * @return object
     */
    public function notSendEmailOrderAdmin($order)
    {
        return ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    /**
     * @param $order
     * @return object
     */
    public function notSendEmailOrderUser($order)
    {
        return ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    /**
     * @param $comment
     * @return object
     */
    public function notSendEmailCommentAdmin($comment)
    {
        return ExtenderFacade::execute(__METHOD__, $comment, func_get_args());
    }

    /**
     * @param $callback
     * @return object
     */
    public function notSendEmailCallbackAdmin($callback)
    {
        return ExtenderFacade::execute(__METHOD__, $callback, func_get_args());
    }

    /**
     * @param $comment
     * @return object
     */
    public function notSendEmailCommentAnswerToUser($comment)
    {
        return ExtenderFacade::execute(__METHOD__, $comment, func_get_args());
    }

    /**
     * @param $user
     * @param $code
     * @return object
     */
    public function notSendEmailPasswordRemind($user, $code)
    {
        return ExtenderFacade::execute(__METHOD__, $user, func_get_args());
    }
    
    /**
     * @param $feedback
     * @param $text
     * @return object
     */
    public function notSendEmailFeedbackAnswerForUser($feedback, $text)
    {
        return ExtenderFacade::execute(__METHOD__, $feedback, func_get_args());
    }

    /**
     * @param $feedback
     * @return object
     */
    public function notSendEmailFeedbackAdmin($feedback)
    {
        return ExtenderFacade::execute(__METHOD__, $feedback, func_get_args());
    }
    
    /**
     * @param $email
     * @param $code
     * @return object
     */
    public function notSendEmailPasswordRecoveryAdmin($email, $code)
    {
        return ExtenderFacade::execute(__METHOD__, $email, func_get_args());
    }

    /**
     * Чи потрібно надсилати лист клієнту про замовлення (може знадобитися, якщо модуль надсилає свій лист, 
     * а цей потрібно скасувати)
     * 
     * @param $order
     * @return bool
     */
    public function needSendEmailOrderUser($order)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }

    /**
     * Чи потрібно надсилати лист клієнту про замовлення (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     * 
     * @param $order
     * @return bool
     */
    public function needSendEmailOrderAdmin($order)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }

    /**
     * Чи потрібно надсилати лист адміну про коментар (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $comment
     * @return bool
     */
    public function needSendEmailCommentAdmin($comment)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }
    
    /**
     * Чи потрібно надсилати лист адміну про заявку на зворотний дзвінок (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $callback
     * @return bool
     */
    public function needSendEmailCallbackAdmin($callback)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }
    
    /**
     * Чи потрібно надсилати лист клієнту про відповідь на коментар (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $comment
     * @return bool
     */
    public function needSendEmailCommentAnswerToUser($comment)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }
    
    /**
     * Чи потрібно надсилати лист клієнту про скидання пароля (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $user
     * @return bool
     */
    public function needSendEmailPasswordRemind($user)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }
    
    /**
     * Чи потрібно надсилати клієнту лист з відповіддю на заявку у зворотний зв'язок (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $feedback
     * @return bool
     */
    public function needSendEmailFeedbackAnswerForUser($feedback)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }
    
    /**
     * Чи потрібно надсилати лист адміну з форми зворотного зв'язку (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $feedback
     * @return bool
     */
    public function needSendEmailFeedbackAdmin($feedback)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    } 
    
    /**
     * Чи потрібно надсилати лист адміну з форми зворотного зв'язку (може знадобитися, якщо модуль надсилає свій лист,
     * а цей потрібно скасувати)
     *
     * @param $email
     * @return bool
     */
    public function needSendEmailPasswordRecoveryAdmin($email)
    {
        return ExtenderFacade::execute(__METHOD__, true, func_get_args());
    }
}