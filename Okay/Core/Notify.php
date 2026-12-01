<?php


namespace Okay\Core;


use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\TemplateConfig\FrontTemplateConfig;
use Okay\Entities\BlogEntity;
use Okay\Entities\CallbacksEntity;
use Okay\Entities\CommentsEntity;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\DeliveriesEntity;
use Okay\Entities\FeedbacksEntity;
use Okay\Entities\OrdersEntity;
use Okay\Entities\OrderStatusEntity;
use Okay\Entities\PaymentsEntity;
use Okay\Entities\ProductsEntity;
use Okay\Entities\UsersEntity;
use Okay\Helpers\NotifyHelper;
use Okay\Helpers\OrdersHelper;
use PHPMailer\PHPMailer\PHPMailer;
use Psr\Log\LoggerInterface;

class Notify
{

    protected $PHPMailer;
    protected $settings;
    protected $languages;
    protected $entityFactory;
    protected $ordersHelper;
    protected $frontTemplateConfig;
    protected $design;
    protected $backendTranslations;
    protected $frontTranslations;
    protected $notifyHelper;
    protected $rootDir;
    protected $logger;
    protected $testInternalEmail;

    public function __construct(
        Settings $settings,
        Languages $languages,
        EntityFactory $entityFactory,
        Design $design,
        FrontTemplateConfig $frontTemplateConfig,
        OrdersHelper $ordersHelper,
        BackendTranslations $backendTranslations,
        FrontTranslations $frontTranslations,
        PHPMailer $PHPMailer,
        LoggerInterface $logger,
        NotifyHelper $notifyHelper,
        $rootDir
    ) {
        $this->PHPMailer = $PHPMailer;
        $this->settings = $settings;
        $this->languages = $languages;
        $this->design = $design;
        $this->frontTemplateConfig = $frontTemplateConfig;
        $this->ordersHelper = $ordersHelper;
        $this->entityFactory = $entityFactory;
        $this->backendTranslations = $backendTranslations;
        $this->frontTranslations = $frontTranslations;
        $this->logger = $logger;
        $this->notifyHelper = $notifyHelper;
        $this->rootDir = $rootDir;
    }

    /**
     * @param string $testInternalEmail
     * @return void
     * Для розробки на локальній машині підмінимо пошту отримувача всіх листів
     */
    public function setTestInternalEmail(string $testInternalEmail): void
    {
        $this->testInternalEmail = $testInternalEmail;
    }

    /* SMTP відправка емейла*/
    public function SMTP($to, $subject, $message, $from = '', $replyTo = '', $debug = 0)
    {
        // Якщо вказали пошту для тестування листів, підмінимо отримувача
        if (!empty($this->testInternalEmail)) {
            $to = $this->testInternalEmail;
        }

        // PHPMailer один на процес (планувальник, масові дії шлють кілька листів
        // поспіль), а сам він між листами чистить лише те, що чистить Notify:
        // Reply-To, вкладення й заголовки попереднього листа поїхали б у наступний.
        $this->PHPMailer->clearAllRecipients();
        $this->PHPMailer->clearReplyTos();
        $this->PHPMailer->clearAttachments();
        $this->PHPMailer->clearCustomHeaders();

        ob_start();
        $this->PHPMailer->IsSMTP(); // telling the class to use SMTP
        $this->PHPMailer->Host       = $this->settings->get('smtp_server');
        $this->PHPMailer->SMTPDebug  = $debug;
        $this->PHPMailer->SMTPAuth   = true;
        $this->PHPMailer->CharSet    = 'utf-8';
        
        if ($this->settings->get('disable_validate_smtp_certificate')) {
            $this->PHPMailer->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true,
                ]
            ];
        }
        
        $this->PHPMailer->Port       = $this->settings->get('smtp_port');
        if ($this->PHPMailer->Port == 465) {
            $this->PHPMailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            // Додаємо протокол, якщо не вказали
            $this->PHPMailer->Host = (!str_contains($this->PHPMailer->Host, "ssl://")) ? "ssl://".$this->PHPMailer->Host : $this->PHPMailer->Host;
        } elseif ($this->PHPMailer->Port == 587) {
            $this->PHPMailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            // Додаємо протокол, якщо не вказали
            $this->PHPMailer->Host = (!str_contains($this->PHPMailer->Host, "tls://")) ? "tls://".$this->PHPMailer->Host : $this->PHPMailer->Host;
        }
        // Без пароля в налаштуваннях тут null, а PHPMailer на PHP 8.5 віддає його
        // в base64_encode() і пише Deprecated на кожен лист.
        $this->PHPMailer->Username   = (string) $this->settings->get('smtp_user');
        $this->PHPMailer->Password   = (string) $this->settings->get('smtp_pass');
        $this->PHPMailer->SetFrom($this->settings->get('smtp_user'), $this->settings->get('notify_from_name'));
        
        if (!empty($replyTo)) {
            $this->PHPMailer->AddReplyTo($replyTo, $replyTo);
        } else {
            $this->PHPMailer->AddReplyTo($this->settings->get('smtp_user'), $this->settings->get('notify_from_name'));
        }
        
        $this->PHPMailer->Subject = $subject;

        $this->PHPMailer->MsgHTML($message);

        $recipients = explode(',',$to);
        if (!empty($recipients)) {
            foreach ($recipients as $i=>$r) {
                $this->PHPMailer->AddAddress($r);
            }
        } else {
            $this->PHPMailer->AddAddress($to);
        }

        $this->PHPMailer = ExtenderFacade::execute(__METHOD__, $this->PHPMailer, func_get_args());
        
        $success = $this->PHPMailer->Send();

        $this->PHPMailer->clearAddresses();

        if ($success) {
            ob_end_clean();
            return true;
        }
        
        if ($debug !== 0) {
            $trace = nl2br(ob_get_contents());
            ob_end_clean();
            return $trace;
        }
        ob_end_clean();

        if ($this->PHPMailer->SMTPDebug != 0) {
            $this->logger->notice("Can`t send mail to '{$to}', ErrorInfo: {$this->PHPMailer->ErrorInfo}", ['subject' => $subject]);
        } else {
            $this->logger->notice("Can`t send mail to '{$to}', ErrorInfo: For view details should enable debug mode", ['subject' => $subject]);
        }

        return false;
    }

    /*Відправка емейла*/
    public function email($to, $subject, $message, $from = '', $replyTo = '')
    {
        // Якщо вказали пошту для тестування листів, підмінимо отримувача
        if (!empty($this->testInternalEmail)) {
            $to = $this->testInternalEmail;
        }

        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-type: text/html; charset=utf-8;\r\n";
        $headers .= "From: $from\r\n";
        if (!empty($replyTo)) {
            $headers .= "reply-to: $replyTo\r\n";
        }
        
        $subject = "=?utf-8?B?".base64_encode($subject)."?=";

        if ($this->settings->get('use_smtp')) {
            $this->SMTP($to, $subject, $message, $from, $replyTo);
        } else {
            mail($to, $subject, $message, $headers);
        }
    }

    /*Відправка емейла клієнту про замовлення*/
    public function emailOrderUser($orderId, $debug = false)
    {
        /** @var OrdersEntity $ordersEntity */
        $ordersEntity = $this->entityFactory->get(OrdersEntity::class);
        
        /** @var DeliveriesEntity $deliveriesEntity */
        $deliveriesEntity = $this->entityFactory->get(DeliveriesEntity::class);
        
        /** @var PaymentsEntity $paymentsEntity */
        $paymentsEntity = $this->entityFactory->get(PaymentsEntity::class);
        
        /** @var OrderStatusEntity $ordersStatusEntity */
        $ordersStatusEntity = $this->entityFactory->get(OrderStatusEntity::class);
        
        /** @var CurrenciesEntity $currenciesEntity */
        $currenciesEntity = $this->entityFactory->get(CurrenciesEntity::class);
        
        if (!($order = $ordersEntity->get(intval($orderId))) || empty($order->email)) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailOrderUser($order)) {
            return $this->notifyHelper->notSendEmailOrderUser($order);
        }

        if (!empty($order->lang_id)) {
            $currentLangId = $this->languages->getLangId();
            $this->languages->setLangId($order->lang_id);
            
            // Переініціалізуємо на нову мову
            $this->frontTranslations->init();

            $currencies = $currenciesEntity->find(['enabled'=>1]);
            // Беремо валюту із сесії
            if (isset($_SESSION['currency_id'])) {
                $currency = $currenciesEntity->get((int)$_SESSION['currency_id']);
            } else {
                $currency = reset($currencies);
            }
            
            $this->design->assign("currency", $currency);
            $this->settings->initSettings();
            $this->design->assign('settings', $this->settings);
            $this->design->assign('lang', $this->frontTranslations);
        }

        $purchases = $this->ordersHelper->getOrderPurchasesList($order->id);
        $this->design->assign('purchases', $purchases);

        // Скидки
        $discounts = $this->ordersHelper->getDiscounts($order->id);
        $this->design->assign('discounts', $discounts);
        
        // Спосіб доставки
        $delivery = $deliveriesEntity->findOne(['id' => $order->delivery_id]);
        $this->design->assign('delivery', $delivery);
        
        // Спосіб оплати
        $paymentMethod = StorefrontPaymentMethods::withoutSettings($paymentsEntity->findOne(['id' => $order->payment_method_id]));
        $this->design->assign('payment_method', $paymentMethod);
        
        $this->design->assign('order', $order);
        if (!empty($order->status_id)) {
            $orderStatuses = $ordersStatusEntity->get(intval($order->status_id));
            $this->design->assign('order_status', $orderStatuses);
        }
        
        // Відправляємо лист
        // Якщо в шаблон не передавалася валюта, передамо
        if ($this->design->smarty->getTemplateVars('currency') === null) {
            $this->design->assign('currency', current($currenciesEntity->find(['enabled'=>1])));
        }

        ExtenderFacade::execute(__METHOD__, null, func_get_args()); // todo видалити цей екстендер у майбутніх версіях
        $this->notifyHelper->finalEmailOrderUser($order);
        
        $emailTemplate = $this->design->fetch($this->rootDir.'design/'.$this->frontTemplateConfig->getTheme().'/html/email/email_order.tpl');
        $subject = $this->design->getVar('subject');
        
        if ($debug === false) {
            $from = ($this->settings->get('notify_from_name') ? $this->settings->get('notify_from_name')." <".$this->settings->get('notify_from_email').">" : $this->settings->get('notify_from_email'));
            $this->email($order->email, $subject, $emailTemplate, $from);
        }

        if (!empty($currentLangId)) {
            $this->languages->setLangId($currentLangId);

            // Повернемо переклади на попередню мову
            $this->frontTranslations->init();
            
            $currencies = $currenciesEntity->find(['enabled'=>1]);
            // Беремо валюту із сесії
            if (isset($_SESSION['currency_id'])) {
                $currency = $currenciesEntity->get((int)$_SESSION['currency_id']);
            } else {
                $currency = reset($currencies);
            }

            $this->design->assign("currency", $currency);
            $this->settings->initSettings();
            $this->design->assign('settings', $this->settings);
        }

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }
        
        return true;
    }

    /*Відправка емейла про замовлення адміністратору*/
    public function emailOrderAdmin($orderId, $debug = false)
    {
        /** @var OrdersEntity $ordersEntity */
        $ordersEntity = $this->entityFactory->get(OrdersEntity::class);

        /** @var DeliveriesEntity $deliveriesEntity */
        $deliveriesEntity = $this->entityFactory->get(DeliveriesEntity::class);

        /** @var PaymentsEntity $paymentsEntity */
        $paymentsEntity = $this->entityFactory->get(PaymentsEntity::class);
        
        /** @var UsersEntity $usersEntity */
        $usersEntity = $this->entityFactory->get(UsersEntity::class);

        /** @var OrderStatusEntity $ordersStatusEntity */
        $ordersStatusEntity = $this->entityFactory->get(OrderStatusEntity::class);

        /** @var CurrenciesEntity $currenciesEntity */
        $currenciesEntity = $this->entityFactory->get(CurrenciesEntity::class);
        
        if (!($order = $ordersEntity->get(intval($orderId)))) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailOrderAdmin($order)) {
            return $this->notifyHelper->notSendEmailOrderAdmin($order);
        }
        
        $purchases = $this->ordersHelper->getOrderPurchasesList($order->id);
        $this->design->assign('purchases', $purchases);

        // Скидки
        $discounts = $this->ordersHelper->getDiscounts($order->id);
        $this->design->assign('discounts', $discounts);
        
        // Спосіб доставки
        $delivery = $deliveriesEntity->findOne(['id' => $order->delivery_id]);
        $this->design->assign('delivery', $delivery);

        // Спосіб оплати
        $paymentMethod = StorefrontPaymentMethods::withoutSettings($paymentsEntity->findOne(['id' => $order->payment_method_id]));
        $this->design->assign('payment_method', $paymentMethod);
        
        // Пользователь
        $user = $usersEntity->get(intval($order->user_id));
        $this->design->assign('user', $user);
        
        $this->design->assign('order', $order);

        if (!empty($order->status_id)) {
            $orderStatuses = $ordersStatusEntity->get(intval($order->status_id));
            $this->design->assign('order_status', $orderStatuses);
        }
        
        // В основній валюті
        $this->design->assign('main_currency', $currenciesEntity->getMainCurrency());

        // Переклад адмінки
        $this->backendTranslations->initTranslations($this->settings->get('email_lang'));
        $this->design->assign('btr', $this->backendTranslations);

        $this->notifyHelper->finalEmailOrderAdmin($order);

        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'backend/design/html/email/email_order_admin.tpl');

        $subject = $this->design->getVar('subject');
        
        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $replyTo = (!empty($order->email) ? $order->email : null);
        $this->email($this->settings->get('order_email'), $subject, $emailTemplate, $this->settings->get('notify_from_email'), $replyTo);

        return true;
    }

    /*Відправка емейла про коментар адміністратору*/
    public function emailCommentAdmin($commentId, $debug = false)
    {
        /** @var CommentsEntity $commentsEntity */
        $commentsEntity = $this->entityFactory->get(CommentsEntity::class);
        
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);
        
        /** @var BlogEntity $blogEntity */
        $blogEntity = $this->entityFactory->get(BlogEntity::class);
        
        if (!($comment = $commentsEntity->get(intval($commentId)))) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailCommentAdmin($comment)) {
            return $this->notifyHelper->notSendEmailCommentAdmin($comment);
        }
        
        if ($comment->type == 'product') {
            $comment->product = $productsEntity->get(intval($comment->object_id));
        } elseif ($comment->type == 'blog') {
            $comment->post = $blogEntity->get(intval($comment->object_id));
        } elseif ($comment->type == 'news') {
            $comment->post = $blogEntity->get(intval($comment->object_id));
        }
        
        $this->design->assign('comment', $comment);
        
        // Переклад адмінки
        $this->backendTranslations->initTranslations($this->settings->get('email_lang'));
        $this->design->assign('btr', $this->backendTranslations);

        $this->notifyHelper->finalEmailCommentAdmin($comment);
        
        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'backend/design/html/email/email_comment_admin.tpl');
        $subject = $this->design->getVar('subject');
        
        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $replyTo = (!empty($comment->email) ? $comment->email : null);
        $this->email($this->settings->get('comment_email'), $subject, $emailTemplate, $this->settings->get('notify_from_email'), $replyTo);

        return true;
    }

    /*Відправка емейла адміністратору про замовлення зворотного дзвінка*/
    public function emailCallbackAdmin($callbackId, $debug = false)
    {
        /** @var CallbacksEntity $callbacksEntity */
        $callbacksEntity = $this->entityFactory->get(CallbacksEntity::class);
        
        if (!($callback = $callbacksEntity->get(intval($callbackId)))) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailCallbackAdmin($callback)) {
            return $this->notifyHelper->notSendEmailCallbackAdmin($callback);
        }
        
        $this->design->assign('callback', $callback);

        // Переклад адмінки
        $this->backendTranslations->initTranslations($this->settings->get('email_lang'));
        $this->design->assign('btr', $this->backendTranslations);

        $this->notifyHelper->finalEmailCallbackAdmin($callback);
        
        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'backend/design/html/email/email_callback_admin.tpl');
        $subject = $this->design->getVar('subject');

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $this->email($this->settings->get('comment_email'), $subject, $emailTemplate, $this->settings->get('notify_from_email'));

        return true;
    }

    /*Відправка емейла з відповіддю на коментар клієнту*/
    public function emailCommentAnswerToUser($commentAnswerId, $debug = false)
    {
        /** @var CommentsEntity $commentsEntity */
        $commentsEntity = $this->entityFactory->get(CommentsEntity::class);

        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);

        /** @var BlogEntity $blogEntity */
        $blogEntity = $this->entityFactory->get(BlogEntity::class);

        // Розділено: у складеній умові $comment не присвоювався при порожньому
        // parent_id, але наступний доданок його читав.
        if (!($commentAnswer = $commentsEntity->findOne(['id' => intval($commentAnswerId)]))) {
            return false;
        }

        if (empty($commentAnswer->parent_id)) {
            return false;
        }

        if (!($comment = $commentsEntity->findOne(['id' => intval($commentAnswer->parent_id)])) || !$comment->email) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailCommentAnswerToUser($commentAnswer)) {
            return $this->notifyHelper->notSendEmailCommentAnswerToUser($commentAnswer);
        }

        $templateDir = $this->design->getTemplatesDir();
        $compiledDir = $this->design->getCompiledDir();
        $this->design->setTemplatesDir('design/'.$this->frontTemplateConfig->getTheme().'/html');
        $this->design->setCompiledDir('compiled/' . $this->frontTemplateConfig->getTheme());

        if (!empty($comment->lang_id)) {
            $currentLangId = $this->languages->getLangId();
            $this->languages->setLangId($comment->lang_id);

            // Переініціалізуємо на нову мову
            $this->frontTranslations->init();

            $this->settings->initSettings();
            $this->design->assign('settings', $this->settings);
            $this->design->assign('lang', $this->frontTranslations);
        }

        if ($comment->type == 'product') {
            $comment->product = $productsEntity->findOne(['id' => intval($comment->object_id)]);
        } elseif ($comment->type == 'post') {
            $comment->post = $blogEntity->findOne(['id' => intval($comment->object_id)]);
        }

        $comment->type_obj = 'comment';
        $this->design->assign('object', $comment);

        $commentAnswer->type_obj = 'comment';
        $this->design->assign('objectAnswer', $commentAnswer);

        $this->notifyHelper->finalEmailCommentAnswerToUser($commentAnswer);

        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'design/'.$this->frontTemplateConfig->getTheme().'/html/email/email_answer_to_user.tpl');
        $subject = $this->design->getVar('subject');

        $this->design->setTemplatesDir($templateDir);
        $this->design->setCompiledDir($compiledDir);

        if (!empty($currentLangId)) {
            $this->languages->setLangId($currentLangId);
            
            // Повернемо переклади на попередню мову
            $this->frontTranslations->init();
            
            $this->settings->initSettings();
            $this->design->assign('settings', $this->settings);
        }

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $this->email($comment->email, $subject, $emailTemplate, $this->settings->get('notify_from_email'));

        return true;
    }

    /*Відправка емейла про відновлення пароля клієнту*/
    public function emailPasswordRemind($userId, $code, $debug = false)
    {
        /** @var UsersEntity $usersEntity */
        $usersEntity = $this->entityFactory->get(UsersEntity::class);

        if(!($user = $usersEntity->get(intval($userId)))) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailPasswordRemind($user)) {
            return $this->notifyHelper->notSendEmailPasswordRemind($user, $code);
        }

        $currentLangId = $this->languages->getLangId();

        $this->settings->initSettings();
        $this->design->assign('settings', $this->settings);
        $this->design->assign('lang', $this->frontTranslations);
        
        $this->design->assign('user', $user);
        $this->design->assign('code', $code);

        $this->notifyHelper->finalEmailPasswordRemind($user, $code);
        
        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'design/'.$this->frontTemplateConfig->getTheme().'/html/email/email_password_remind.tpl');
        $subject = $this->design->getVar('subject');

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $from = ($this->settings->notify_from_name ? $this->settings->notify_from_name." <".$this->settings->notify_from_email.">" : $this->settings->notify_from_email);
        $this->email($user->email, $subject, $emailTemplate, $from);

        $this->design->smarty->clearAssign('user');
        $this->design->smarty->clearAssign('code');

        return true;
    }

    /*Відправка емейла про заявку з форми зворотного зв'язку адміністратору*/
    public function emailFeedbackAdmin($feedbackId, $debug = false)
    {

        /** @var UsersEntity $feedbackEntity */
        $feedbackEntity = $this->entityFactory->get(FeedbacksEntity::class);
        
        if (!($feedback = $feedbackEntity->get(intval($feedbackId)))) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailFeedbackAdmin($feedback)) {
            return $this->notifyHelper->notSendEmailFeedbackAdmin($feedback);
        }
        
        $this->design->assign('feedback', $feedback);

        // Переклад адмінки
        $this->backendTranslations->initTranslations($this->settings->get('email_lang'));
        $this->design->assign('btr', $this->backendTranslations);

        $this->notifyHelper->finalEmailFeedbackAdmin($feedback);
        
        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'backend/design/html/email/email_feedback_admin.tpl');
        $subject = $this->design->getVar('subject');
        

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $replyTo = (!empty($feedback->email) ? $feedback->email : null);
        $this->email($this->settings->get('comment_email'), $subject, $emailTemplate, $this->settings->get('notify_from_email'), $replyTo);

        return true;
    }

    /*Відправка емейла з відповіддю на заявку з форми зворотного зв'язку клієнту*/
    public function emailFeedbackAnswerFoUser($feedbackAnswerId, $debug = false)
    {
        /** @var FeedbacksEntity $feedbackEntity */
        $feedbackEntity = $this->entityFactory->get(FeedbacksEntity::class);

        if(!($feedbackAnswer = $feedbackEntity->findOne(['id' => intval($feedbackAnswerId)]))
            || !($feedback = $feedbackEntity->findOne(['id' => intval($feedbackAnswer->parent_id)]))
        ) {
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailFeedbackAnswerForUser($feedback)) {
            return $this->notifyHelper->notSendEmailFeedbackAnswerForUser($feedback, $feedbackAnswer->message);
        }

        $templateDir = $this->design->getTemplatesDir();
        $compiledDir = $this->design->getCompiledDir();
        $this->design->setTemplatesDir('design/'.$this->frontTemplateConfig->getTheme().'/html');
        $this->design->setCompiledDir('compiled/' . $this->frontTemplateConfig->getTheme());

        if (!empty($feedback->lang_id)) {
            $currentLangId = $this->languages->getLangId();
            $this->languages->setLangId($feedback->lang_id);
            
            $this->frontTranslations->init();

            $this->design->assign('lang', $this->frontTranslations);
        }

        $feedback->type_obj = 'feedback';
        $this->design->assign('object', $feedback);
        $this->design->assign('objectAnswer', $feedbackAnswer);

        $this->notifyHelper->finalEmailFeedbackAnswerForUser($feedback, $feedbackAnswer->message);

        // Відправляємо лист
        $emailTemplate = $this->design->fetch($this->rootDir.'design/'.$this->frontTemplateConfig->getTheme().'/html/email/email_answer_to_user.tpl');
        $subject = $this->design->getVar('subject');

        $this->design->setTemplatesDir($templateDir);
        $this->design->setCompiledDir($compiledDir);

        if (!empty($currentLangId)) {
            $this->languages->setLangId($currentLangId);
        }

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $from = ($this->settings->get('notify_from_name') ? $this->settings->get('notify_from_name')." <".$this->settings->get('notify_from_email').">" : $this->settings->get('notify_from_email'));
        $this->email($feedback->email, $subject, $emailTemplate, $from, $from);

        return true;
    }

    /*Відправка емейла на відновлення пароля адміністратора*/
    public function emailPasswordRecoveryAdmin($email, $code, $debug = false)
    {
        if (empty($email) || empty($code)){
            return false;
        }

        // якщо не потрібно відправляти лист, викликаємо хелпер, може, потрібно зробити якусь альтернативу
        if (!$this->notifyHelper->needSendEmailPasswordRecoveryAdmin($email)) {
            return $this->notifyHelper->notSendEmailPasswordRecoveryAdmin($email, $code);
        }

        // Переклад адмінки
        $this->backendTranslations->initTranslations($this->settings->get('email_lang'));
        $this->design->assign('btr', $this->backendTranslations);
        
        $this->design->assign('code',$code);
        $this->design->assign('recovery_url', Request::getRootUrl() . '/backend/index.php?controller=AuthAdmin&code='.$code);

        $this->notifyHelper->finalEmailPasswordRecoveryAdmin($email, $code);

        $emailTemplate = $this->design->fetch($this->rootDir.'backend/design/html/email/email_admin_recovery.tpl');
        $subject = $this->design->getVar('subject');

        if ($debug === true) {
            $this->design->assign('meta_title', $subject);
            return $emailTemplate;
        }

        $this->email($email, $subject, $emailTemplate, $this->settings->get('notify_from_name'));

        return true;
    }
    
}
