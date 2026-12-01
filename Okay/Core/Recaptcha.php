<?php

namespace Okay\Core;

use Psr\Log\LoggerInterface;

class Recaptcha
{

    private $settings;

    private $request;

    /** @var LoggerInterface */
    private $logger;

    private $secret_key;
    private $url = 'https://www.google.com/recaptcha/api/siteverify';

    public function __construct(Settings $settings, Request $request, LoggerInterface $logger)
    {
        $this->settings = $settings;
        $this->request  = $request;
        $this->logger   = $logger;
        
        switch ($this->settings->captcha_type) {
            case 'invisible':
                $this->secret_key = $this->settings->secret_recaptcha_invisible;
                break;
            case 'v2':
                $this->secret_key = $this->settings->secret_recaptcha;
                break;
            case 'v3':
                $this->secret_key = $this->settings->secret_recaptcha_v3;
                break;
        }
    }

    public function check()
    {
        $response = $this->request();

        if (!is_array($response)) {
            $this->logger->warning('Recaptcha: unreadable API response');
            return false;
        }

        if (isset($response['error-codes'])
            && in_array('invalid-input-secret', (array)$response['error-codes'], true)
        ) {
            // Раніше тут стояв return true, і одна помилка в ключі беззвучно
            // вимикала капчу на всьому сайті.
            $this->logger->error('Recaptcha: invalid secret key, check the captcha settings');
            return false;
        }

        if (empty($response['success'])) {
            return false;
        }
        
        // Для третьої версії потрібно додатково визначити, чи можна пропускати з таким рівнем "людяності"
        if ($this->settings->captcha_type == 'v3') {
            return $this->calcIsHumanV3($response);
        }
        
        return true;
    }
    
    private function calcIsHumanV3($response)
    {
        
        $action = $response['action'];
        $score  = (float)$response['score'];
        switch ($action) {
            case 'cart':
                $min_score = (float)$this->settings->recaptcha_scores['cart'];
                break;
            case 'product':
                $min_score = (float)$this->settings->recaptcha_scores['product'];
                break;
            default:
                $min_score = (float)$this->settings->recaptcha_scores['other'];
        }

        return $min_score <= $score;
    }
    
    // protected, щоб рішення капчі можна було перевірити тестом
    // без реального звернення до Google.
    protected function request()
    {
        $curl = curl_init($this->url);

        $params = http_build_query([
            'secret'   => $this->secret_key,
            'response' => $this->getResponseKey(),
            'remoteip' => $_SERVER['REMOTE_ADDR']
        ]);

        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $params);
        curl_setopt($curl, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 3);
        curl_setopt($curl, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($curl);
        
        return json_decode($response, true);
    }

    private function getResponseKey()
    {
        if ($this->settings->captcha_type == 'v2' || $this->settings->captcha_type == 'invisible'){
            return $this->request->post('g-recaptcha-response');
        } 
        
        if ($this->settings->captcha_type == 'v3'){
            return $this->request->post('recaptcha_token');
        }
    }
    
}