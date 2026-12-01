<?php
/**
 * Потрібно повернути масив об'єктів типу Okay\Core\TemplateConfig\Css
 * У конструктор об'єкта потрібно передати один обов'язковий параметр - назву файлу
 * Якщо скрипт лежить не в стандартному місці (design/theme_name/css/)
 * потрібно вказати нове місце, викликавши метод setDir() і передати шлях до файлу відносно кореня сайту (DOCUMENT_ROOT)
 * Також можна викликати метод setPosition() і вказати head або footer (за замовчуванням head)
 * @link ../../docs/assets.md
 */

use Okay\Core\TemplateConfig\Css;

return [
    //(new Css('font-awesome.min.css')),
    (new Css('grid.css')),
    (new Css('okay.css')),
    (new Css('theme.css')),
    (new Css('select2.min.css')),
    //(new Css('jquery.fancybox.min.css')),
    (new Css('media.css')),
    (new Css('mobile_menu.css'))
];

