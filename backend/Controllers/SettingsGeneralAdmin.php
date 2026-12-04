<?php


namespace Okay\Admin\Controllers;


use Giggsey\Locale\Locale;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use Okay\Admin\Helpers\BackendSettingsHelper;
use Okay\Core\BackendTranslations;
use Okay\Core\Phone;

class SettingsGeneralAdmin extends IndexAdmin
{
    public function fetch(
        BackendSettingsHelper  $backendSettingsHelper,
        BackendTranslations $backendTranslations,
        Phone $phone
    ) {
        if ($this->request->method('post')) {
            $backendSettingsHelper->updateGeneralSettings();
            $this->design->assign('message_success', 'saved');
        }
        
        // Передаємо назви країн
        switch ($backendTranslations->getLangLabel()) {
            case 'ua':
                $countries = Locale::getAllCountriesForLocale('uk');
            break;
            case 'ru':
                $countries = Locale::getAllCountriesForLocale('ru');
            break;
            default:
                $countries = Locale::getAllCountriesForLocale('en');
        }

        $phoneUtil = PhoneNumberUtil::getInstance();

        // Передаємо приклад номера телефону для вказаної країни
        $phoneExample = $phone->getPhoneExample();
        $this->design->assign('phone_example', $phoneExample);

        // Формати телефону: з libphonenumber 9 PhoneNumberFormat — енум, тож шаблон
        // більше не звертається до нього напряму, а отримує пари значення-приклад.
        $phoneFormats = [];
        foreach (PhoneNumberFormat::cases() as $format) {
            $phoneFormats[] = (object)[
                'value'   => $format->value,
                'example' => $phoneExample ? Phone::format($phoneExample, $format) : $format->name,
            ];
        }
        $this->design->assign('phone_formats', $phoneFormats);

        $this->design->assign('phone_regions', $phoneUtil->getSupportedRegions());
        $this->design->assign('phone_regions_names', $countries);
        
        $this->response->setContent($this->design->fetch('settings_general.tpl'));
    }
}