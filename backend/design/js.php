<?php
/**
 * Потрібно повернути масив об'єктів типу Okay\Core\TemplateConfig\Js
 * У конструктор об'єкта потрібно передати один обов'язковий параметр - назву файлу
 * Якщо скрипт лежить не в стандартному місці (design/theme_name/js/)
 * потрібно вказати нове місце, викликавши метод setDir() і передати шлях до файлу відносно кореня сайту (DOCUMENT_ROOT)
 * Також можна викликати метод setPosition() і вказати head або footer (за замовчуванням head)
 * todo посилання на документацію
 */

use Okay\Core\TemplateConfig\Js;

return [
    (new Js('jquery/jquery.js')),
    (new Js('okay-dropdown.js')),
    (new Js('bootstrap-select.js')),
    (new Js('a11y-dialog/a11y-dialog.js')),
    (new Js('okay-modal.js')),
    (new Js('okay-scrollbar.js')),
    (new Js('intro_js/intro.js')),
    (new Js('toastr.min.js')),
    (new Js('Sortable.js')),
    (new Js('okay-datepicker.js')),
];
