<?php


namespace Okay\Core\Adapters\Response;


use Okay\Core\DebugBar\DebugBar;
use Okay\Core\Design;
use Okay\Core\ServiceLocator;

class Html extends AbstractResponse
{

    /** @var Design */
    private $design;

    public function __construct()
    {
        $serviceLocator = ServiceLocator::getInstance();
        $this->design = $serviceLocator->getService(Design::class);
    }

    public function getSpecialHeaders()
    {
        return [
            'Content-type: text/html; charset=utf-8',
        ];
    }
    
    public function send($contents)
    {
        DebugBar::startMeasure('page_render', 'Page render');
        $resultContent = '';
        if (is_array($contents)) {
            foreach ($contents as $content) {
                // Перевіряємо, чи нам передали підсумковий HTML, чи ім'я файлу шаблону
                if ($this->design->templateExists($content)) {
                    $resultContent .= $this->design->fetch($content);
                } else {
                    $resultContent .= $content;
                }
            }
        } else {
            // Перевіряємо, чи нам передали підсумковий HTML, чи ім'я файлу шаблону
            if ($this->design->templateExists($contents)) {
                $resultContent .= $this->design->fetch($contents);
            } else {
                $resultContent .= $contents;
            }
        }

        $this->design->assign('content', $resultContent);
        
        // Створюємо поточну обгортку сайту (зазвичай index.tpl)
        $wrapper = $this->design->getVar('wrapper');
        $wrapper ??= 'index.tpl';

        if (!empty($wrapper)) {
            print $this->design->fetch($wrapper);
        } else {
            print $resultContent;
        }
    }
}
