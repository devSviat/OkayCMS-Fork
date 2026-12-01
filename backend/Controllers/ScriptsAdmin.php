<?php


namespace Okay\Admin\Controllers;


use Okay\Core\Security\SafeFileName;
use Okay\Core\TemplateConfig\FrontTemplateConfig;

class ScriptsAdmin extends IndexAdmin
{

    public function fetch(FrontTemplateConfig $frontTemplateConfig)
    {
        $currentTheme = $frontTemplateConfig->getTheme();

        $scripts_dir = 'design/'.$currentTheme.'/js/';
        $scripts = [];
        // Читаємо всі js-файли
        if ($handle = opendir($scripts_dir)) {
            while(false !== ($file = readdir($handle))) {
                if(is_file($scripts_dir.$file) && $file[0] != '.'  && pathinfo($file, PATHINFO_EXTENSION) == 'js') {
                    $scripts[] = $file;
                }
            }
            closedir($handle);
            asort($scripts);
        }

        // Поточний скрипт
        // Перевірялось лише розширення, тому "../../../../other/app.js"
        // читало .js з будь-якого місця на диску.
        $script_file = SafeFileName::basename($this->request->get('file'));

        if (!empty($script_file) && pathinfo($script_file, PATHINFO_EXTENSION) != 'js') {
            exit();
        }


        // Якщо не вказано - згадуємо його із сесії
        if (empty($script_file) && isset($_SESSION['last_edited_script'])) {
            $script_file = $_SESSION['last_edited_script'];
        }
        // Інакше беремо перший файл зі списку
        elseif (empty($script_file)) {
            $script_file = reset($scripts);
        }

        // Передаємо ім'я скрипта в дизайн
        $this->design->assign('script_file', $script_file);

        // Якщо можемо прочитати файл - передаємо вміст у дизайн
        if (is_readable($scripts_dir.$script_file)) {
            $script_content = file_get_contents($scripts_dir.$script_file);
            $this->design->assign('script_content', $script_content);
        }

        // Якщо немає прав на запис - передаємо в дизайн попередження
        if (!empty($script_file) && !is_writable($scripts_dir.$script_file) && !is_file($scripts_dir.'../locked')) {
            $this->design->assign('message_error', 'permissions');
        } elseif (is_file($scripts_dir.'../locked')) {
            $this->design->assign('message_error', 'theme_locked');
        } else {
            // Запам'ятовуємо в сесії ім'я скрипта, що редагується
            $_SESSION['last_edited_script'] = $script_file;
        }

        $this->design->assign('theme', $currentTheme);
        $this->design->assign('scripts', $scripts);
        $this->response->setContent($this->design->fetch('scripts.tpl'));
    }

}
