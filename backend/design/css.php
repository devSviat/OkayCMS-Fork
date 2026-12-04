<?php
/**
 * Потрібно повернути масив об'єктів типу Okay\Core\TemplateConfig\Css
 * У конструктор об'єкта потрібно передати один обов'язковий параметр - назву файлу
 * Якщо скрипт лежить не в стандартному місці (design/theme_name/css/)
 * потрібно вказати нове місце, викликавши метод setDir() і передати шлях до файлу відносно кореня сайту (DOCUMENT_ROOT)
 * Також можна викликати метод setPosition() і вказати head або footer (за замовчуванням head)
 * todo посилання на документацію
 */

use Okay\Core\TemplateConfig\Css;

return [
    (new Css('grid.css')),
    (new Css('reboot.css')),
    (new Css('toastr.css')),
    (new Css('simple-hint.css')),
    (new Css('bootstrap-select.css')),
    (new Css('bootstrap_theme.css')),
    (new Css('okay.css')),
    (new Css('media.css')),
    (new Css('introjs.css'))->setDir('backend/design/js/intro_js'),
];

