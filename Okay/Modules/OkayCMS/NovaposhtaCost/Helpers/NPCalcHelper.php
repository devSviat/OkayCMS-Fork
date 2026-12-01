<?php

namespace Okay\Modules\OkayCMS\NovaposhtaCost\Helpers;

use Okay\Core\EntityFactory;
use Okay\Core\Money;
use Okay\Core\Settings;
use Okay\Entities\CurrenciesEntity;
use Okay\Modules\OkayCMS\NovaposhtaCost\VO\NPCalcVO;
use Psr\Log\LoggerInterface;

class NPCalcHelper
{
    private EntityFactory $entityFactory;
    private NPApiHelper $apiHelper;
    private Settings $settings;
    private Money $money;

    public function __construct(
        EntityFactory $entityFactory,
        NPApiHelper   $apiHelper,
        Settings      $settings,
        Money         $money
    ) {
        $this->entityFactory = $entityFactory;
        $this->apiHelper = $apiHelper;
        $this->settings = $settings;
        $this->money = $money;
    }

    /**
     * Калькулятор вартості доставки Нової Пошти
     * @param string $cityRef id міста Нової Пошти
     * @param bool $redelivery накладений платіж
     * @param NPCalcVO $calcVO - дані про замовлення
     * @param string $serviceType - тип доставки (до дверей, до складу...)
     * @return int|null
     * @throws \Exception
     */
    public function calcPrice(
        string $cityRef,
        bool $redelivery,
        NPCalcVO $calcVO,
        string $serviceType
    ): ?int
    {
        if (empty($cityRef)) {
            return false;
        }

        /** @var CurrenciesEntity $currenciesEntity */
        $currenciesEntity = $this->entityFactory->get(CurrenciesEntity::class);

        if (!$npCurrency = $currenciesEntity->findOne(['code' => 'UAH'])) {
            $npCurrency = $currenciesEntity->getMainCurrency();
        }

        $methodProperties = [
            'CitySender' => $this->settings->get('newpost_city'),
            'CityRecipient' => $cityRef,
            'Weight' => $calcVO->getTotalWeight(),
            'ServiceType' => $serviceType,
        ];

        if ($this->settings->get('newpost_use_volume')){
            $methodProperties = array_merge($methodProperties, [
                'VolumeGeneral' => $calcVO->getTotalVolume()
            ]);
        }

        /* Якщо в налаштуваннях обрано "оценочная стоимость" */
        if ($this->settings->get('newpost_use_assessed_value')) {
            $cost = $this->money->convert($calcVO->getTotalPrice(), $npCurrency->id, false);
            $methodProperties = array_merge($methodProperties, [
                'Cost' => max(1, round($cost))
            ]);
        }

        /* Якщо обрали накладений платіж */
        if ($redelivery) {
            $redeliveryAmount = $this->money->convert($calcVO->getTotalPrice(), $npCurrency->id, false);

            $methodProperties = array_merge($methodProperties, [
                'RedeliveryCalculate' => [
                    'CargoType' => 'Money',
                    'Amount' => round($redeliveryAmount),
                ],
            ]);
        }

        $request = [
            'modelName' => 'InternetDocument',
            'calledMethod' => 'getDocumentPrice',
            'methodProperties' => $methodProperties
        ];

        $response = $this->apiHelper->request($request);

        if (!empty($response->success)) {
            return (int)($response->data[0]->Cost + ($response->data[0]->CostRedelivery ?? 0));
        }

        return null;
    }

    /**
     * Калькулятор терміну доставки
     * @param string $cityRef id міста Нової Пошти
     * @param string $serviceType - тип доставки (до дверей, до складу...)
     * @return int|null
     */
    public function calcTerm(string $cityRef, string $serviceType): ?int
    {
        if (empty($cityRef)) {
            return false;
        }

        $request = [
            'modelName' => 'InternetDocument',
            'calledMethod' => 'getDocumentDeliveryDate',
            'methodProperties' => [
                'CitySender' => $this->settings->get('newpost_city'),
                'CityRecipient' => $cityRef,
                'ServiceType' => $serviceType,
            ],
        ];

        $response = $this->apiHelper->request($request);
        if (!empty($response->success)) {
            $term = strtotime($response->data[0]->DeliveryDate->date);

            //Від НП приходить дата доставки, розраховуємо, скільки це днів від сьогодні
            return (int)ceil(($term - time()) / 86400);
        }

        return null;
    }
}