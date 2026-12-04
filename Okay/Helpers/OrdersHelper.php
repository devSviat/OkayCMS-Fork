<?php


namespace Okay\Helpers;


use Okay\Core\EntityFactory;
use Okay\Core\StorefrontPaymentMethods;
use Okay\Core\Phone;
use Okay\Core\UserReferer\UserReferer;
use Okay\Entities\DeliveriesEntity;
use Okay\Entities\DiscountsEntity;
use Okay\Entities\OrdersEntity;
use Okay\Entities\PaymentsEntity;
use Okay\Entities\PurchasesEntity;
use Okay\Entities\ProductsEntity;
use Okay\Entities\UsersEntity;
use Okay\Entities\VariantsEntity;
use Okay\Core\Modules\Extender\ExtenderFacade;

class OrdersHelper
{
    /** Куди вести повторний сабміт: замовлення вже створене цим сеансом. */
    const LAST_ORDER_URL = 'last_order_url';

    /** @var EntityFactory */
    private $entityFactory;

    /** @var ProductsHelper */
    private $productsHelper;

    /** @var MoneyHelper */
    private $moneyHelper;


    /** @var DiscountsEntity */
    private $discountsEntity;

    /** @var DiscountsHelper */
    private $discountsHelper;

    public function __construct(
        EntityFactory   $entityFactory,
        ProductsHelper  $productsHelper,
        MoneyHelper     $moneyHelper,
        DiscountsHelper $discountsHelper
    ) {
        $this->entityFactory   = $entityFactory;
        $this->productsHelper  = $productsHelper;
        $this->moneyHelper     = $moneyHelper;
        $this->discountsHelper = $discountsHelper;

        $this->discountsEntity = $entityFactory->get(DiscountsEntity::class);
    }

    /**
     * @param $order
     * Метод викликається після оформлення замовлення, перед відправкою користувача на сторінку замовлення та очищенням кошика.
     * Потрібен, щоб модулі могли розширювати цю процедуру 
     */
    public function finalCreateOrderProcedure($order)
    {
        // Спільна точка обох шляхів оформлення - кошика і швидкого замовлення.
        // Звідси відсіяний повтор дізнається, куди вести покупця.
        if (!empty($order->url)) {
            $_SESSION[self::LAST_ORDER_URL] = $order->url;
        }

        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }

    public function getOrderDelivery($order): ?object
    {
        /** @var DeliveriesEntity $deliveriesEntity */
        $deliveriesEntity = $this->entityFactory->get(DeliveriesEntity::class);
        $delivery = null;
        if ($order->delivery_id) {
            $delivery = $deliveriesEntity->get((int)$order->delivery_id);
            $delivery->settings = unserialize($delivery->settings, ['allowed_classes' => false]);
        }

        return ExtenderFacade::execute(__METHOD__, $delivery, func_get_args());
    }

    public function getOrderPaymentMethod($order): ?object
    {
        /** @var PaymentsEntity $paymentsEntity */
        $paymentsEntity = $this->entityFactory->get(PaymentsEntity::class);
        $paymentMethod = null;

        if ($order->payment_method_id) {
            $paymentMethod = StorefrontPaymentMethods::withoutSettings($paymentsEntity->get((int)$order->payment_method_id) ?: null);
        }

        return ExtenderFacade::execute(__METHOD__, $paymentMethod, func_get_args());
    }
    
    public function getOrderPaymentMethodsList($order)
    {
        /** @var PaymentsEntity $paymentsEntity */
        $paymentsEntity = $this->entityFactory->get(PaymentsEntity::class);
        
        $paymentMethods = $paymentsEntity->find([
            'delivery_id' => $order->delivery_id,
            'enabled' => 1,
        ]);

        StorefrontPaymentMethods::withoutSettings($paymentMethods);

        return ExtenderFacade::execute(__METHOD__, $paymentMethods, func_get_args());
    }

    /**
     * Чи може покупець на сторінці замовлення змінити спосіб оплати.
     *
     * $paymentMethodId = null означає «скинути вибір». Інакше спосіб має бути з того самого
     * списку, що показує сторінка: увімкнений і доступний для доставки замовлення.
     * Оплачене замовлення спосіб не міняє. Модуль, який знає про інші стани оплати
     * (наприклад, заблоковані кошти), звужує правило через ChainExtender.
     */
    public function canChangePaymentMethod($order, ?int $paymentMethodId): bool
    {
        $allowed = !empty($order->id)
            && empty($order->paid)
            && ($paymentMethodId === null || $this->isPaymentMethodOffered($order, $paymentMethodId));

        return (bool)ExtenderFacade::execute(__METHOD__, $allowed, func_get_args());
    }

    /**
     * Чи пропонує доставка замовлення цей спосіб оплати: він увімкнений і повʼязаний із нею.
     * Одне правило для сторінки замовлення й оформлення з кошика; модуль звужує його тут,
     * і звуження діє на обидва місця.
     */
    public function isPaymentMethodOffered(object $order, int $paymentMethodId): bool
    {
        // Захист у глибину: вибірка нижче такі id і так відкидає.
        $offered = $paymentMethodId > 0
            && !empty($order->delivery_id)
            && (bool)$this->paymentsEntity()->findOne([
                'id'          => $paymentMethodId,
                'enabled'     => 1,
                'delivery_id' => (int)$order->delivery_id,
            ]);

        return (bool)ExtenderFacade::execute(__METHOD__, $offered, func_get_args());
    }

    /**
     * Прибирає спосіб оплати, коли доставка замовлення не пропонує жодного. Тема тоді ховає
     * блок оплати, а приховані радіокнопки вимикає скриптом (okay.change_payment_method()).
     * Без JS позначена прихована кнопка однаково надсилається, і покупець отримав би помилку
     * про вибір, якого не бачив. 0 — те саме, що спосіб не надіслано.
     */
    public function dropPaymentMethodIfDeliveryOffersNone(object $order): object
    {
        if (!empty($order->payment_method_id) && !$this->deliveryOffersPaymentMethods($order)) {
            $order->payment_method_id = 0;
        }

        return ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    private function deliveryOffersPaymentMethods(object $order): bool
    {
        return !empty($order->delivery_id)
            && (bool)$this->paymentsEntity()->findOne([
                'enabled'     => 1,
                'delivery_id' => (int)$order->delivery_id,
            ]);
    }

    private function paymentsEntity(): PaymentsEntity
    {
        return $this->entityFactory->get(PaymentsEntity::class);
    }
    
    public function getOrderPurchasesList($orderId)
    {
        /** @var PurchasesEntity $purchasesEntity */
        $purchasesEntity = $this->entityFactory->get(PurchasesEntity::class);
        
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);
        
        /** @var VariantsEntity $variantsEntity */
        $variantsEntity = $this->entityFactory->get(VariantsEntity::class);
        
        $purchases = $purchasesEntity->mappedBy('id')->find(['order_id'=>intval($orderId)]);
        if (!$purchases) {
            return ExtenderFacade::execute(__METHOD__, false, func_get_args());
        }

        $productsIds = [];
        $variantsIds = [];
        foreach ($purchases as $purchase) {
            $productsIds[] = $purchase->product_id;
            $variantsIds[] = $purchase->variant_id;
        }

        $products = $productsEntity->mappedBy('id')->find(['id'=>$productsIds, 'limit' => count($productsIds)]);
        $products = $this->productsHelper->attachVariants($products, ['id'=>$variantsIds]);
        $products = $this->productsHelper->attachMainImages($products);
        $variants = $variantsEntity->mappedBy('id')->find(['id'=>$variantsIds]);
        $variants = $this->moneyHelper->convertVariantsPriceToMainCurrency($variants);

        $discounts = $this->discountsEntity->find([
            'entity' => 'purchase',
            'entity_id' => array_keys($purchases)
        ]);

        $sortedDiscounts = [];
        if (!empty($discounts)) {
            foreach ($discounts as $discount) {
                $sortedDiscounts[$discount->entity_id][] = $discount;
            }
        }

        // Видалення товару обнуляє product_id, а null як ключ масиву в PHP 8.5
        // депрекейтнутий - empty() і isset() від цього не рятують.
        foreach ($purchases as $purchase) {
            if ($purchase->product_id !== null && !empty($products[$purchase->product_id])) {
                $purchase->product = $products[$purchase->product_id];
            }
            if ($purchase->variant_id !== null && !empty($variants[$purchase->variant_id])) {
                $purchase->variant = $variants[$purchase->variant_id];
            }
            if (isset($sortedDiscounts[$purchase->id])) {
                [$purchase->discounts] = $this->discountsHelper->calculateDiscounts($this->discountsHelper->buildFromDB($sortedDiscounts[$purchase->id]), $purchase->undiscounted_price);
            }
        }

        return ExtenderFacade::execute(__METHOD__, $purchases, func_get_args());
    }

    public function prepareAdd($order)
    {
        if (!empty($order->phone)) {
            $order->phone = Phone::toSave($order->phone);
        }

        // Додамо джерело, з якого прийшов користувач
        if ($referer = UserReferer::getUserReferer()) {
            $order->referer_channel = $referer['medium'];
            $order->referer_source = $referer['source'];
        }
        
        return ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    public function add($order)
    {
        $ordersEntity = $this->entityFactory->get(OrdersEntity::class);
        
        $result = $ordersEntity->add($order);
        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }

    public function attachUserIfLogin($order, $user)
    {
        if (!empty($user->id)) {
            $order->user_id = $user->id;
            
            // Якщо у користувача телефон порожній, але в замовленні вказаний, додамо цей телефон користувачу
            if (empty($user->phone && !empty($order->phone))) {
                /** @var UsersEntity $usersEntity */
                $usersEntity = $this->entityFactory->get(UsersEntity::class);
                $usersEntity->update($user->id, ['phone' => $order->phone]);
            }
            
        }

        return ExtenderFacade::execute(__METHOD__, $order, func_get_args());
    }

    public function getDiscounts($orderId)
    {
        /** @var OrdersEntity $ordersEntity */
        $ordersEntity = $this->entityFactory->get(OrdersEntity::class);
        $discountsDB = $this->discountsEntity->order('position')->find([
            'entity' => 'order',
            'entity_id' => $orderId
        ]);
        $order = $ordersEntity->findOne(['id' => $orderId]);
        [$discounts] = $this->discountsHelper->calculateDiscounts($this->discountsHelper->buildFromDB($discountsDB), $order->undiscounted_total_price);

        return ExtenderFacade::execute(__METHOD__, $discounts, func_get_args());
    }
}