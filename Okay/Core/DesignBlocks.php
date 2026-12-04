<?php


namespace Okay\Core;


use Okay\Core\DebugBar\DebugBar;
use Okay\Core\OkayContainer\MethodDI;

/**
 * Class DesignBlocks
 * @package Okay\Core
 * 
 * Клас для роботи з блоками в адмінці. Щоб зареєструвати ще один блок,
 * потрібно додати його тут і додати його виклик у відповідному місці адмінки
 * 
 * Приклад виклику:
    <div class="okay_block_wrap">
        {$block = {get_design_block block="product_variant"}}
        {if !empty($block) || $config->dev_mode}
            {if $config->dev_mode}
            <div class="block_name">product_variant</div>
            {/if}
            {$variant_block}
        {/if}
    </div>
 */

class DesignBlocks
{
    use MethodDI;

    /**
     * @var array список зареєстрованих блоків
     */
    private $registeredBlocks;
    
    private $callbacks = [];
    
    private $design;
    private $entityFactory;
    private $SL;

    public function __construct(Design $design, EntityFactory $entityFactory)
    {
        $this->design = $design;
        $this->entityFactory = $entityFactory;
        $this->SL = ServiceLocator::getInstance();
    }

    /**
     * @param string $blockName назва блоку
     *
     * @param string $blockTplFile шлях до .tpl файлу з модуля, який є версткою блоку
     * @param string $callback callback-функція, яку потрібно виконати під час відпрацювання шортблоку
     * @throws \Exception
     *
     * Реєстрація блоку для адмінки
     */
    public function registerBlock($blockName, $blockTplFile, $callback = null)
    {
        if (!is_file($blockTplFile)) {
            throw new \Exception('File ' . $blockTplFile . ' not found');
        }
        
        if (!empty($callback)) {
            $this->callbacks[$blockName][$blockTplFile][] = $callback;
        }
        
        $this->registeredBlocks[$blockName][] = $blockTplFile;
    }

    /**
     * @param string $blockName
     * @return string
     * Метод компілює і повертає HTML блоку
     */
    public function getBlockHtml($blockName)
    {
        $blockHtml = '';
        if (!empty($this->registeredBlocks[$blockName])) {
            // Розвертаємо, бо модулі реєструються у зворотному порядку до того,
            // як вони розташовані в адмін-панелі, а їх відображення має відповідати
            // порядку в адмін-панелі
            $reversedBlocks = array_reverse($this->registeredBlocks[$blockName]);
            foreach ($reversedBlocks as $blockTplFile) {
                DebugBar::startDesignBlockFetch($blockTplFile);
                // Якщо з блоком реєстрували колбеки, запускаємо їх у порядку реєстрації
                if (!empty($this->callbacks[$blockName][$blockTplFile])) {
                    foreach ($this->callbacks[$blockName][$blockTplFile] as $callback) {
                        call_user_func_array($callback, $this->getMethodArguments(new \ReflectionFunction($callback)));
                    }
                }
                
                $blockHtml .= $this->design->fetch($blockTplFile);
                DebugBar::finishDesignBlockFetch($blockName, $blockTplFile);
            }
        }
        return $blockHtml;
    }

}
