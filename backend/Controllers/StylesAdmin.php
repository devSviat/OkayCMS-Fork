<?php


namespace Okay\Admin\Controllers;


use Okay\Core\Security\SafeFileName;
use Okay\Core\TemplateConfig\FrontTemplateConfig;

class StylesAdmin extends IndexAdmin
{

    /*Файл стилів шаблону*/
    public function fetch(FrontTemplateConfig $frontTemplateConfig)
    {
        $currentTheme = $frontTemplateConfig->getTheme();

        $styles_dir = 'design/'.$currentTheme.'/css/';
        $styles = [];
        // Читаємо всі css-файли
        if ($handle = opendir($styles_dir)) {
            while (false !== ($file = readdir($handle))) {
                if (is_file($styles_dir.$file) && $file[0] != '.'  && pathinfo($file, PATHINFO_EXTENSION) == 'css') {
                    $styles[] = $file;
                }
            }
            closedir($handle);
        }
        asort($styles);
        
        // Поточний шаблон
        // Як у ScriptsAdmin: інакше "../../x.css" читав .css з будь-якого місця на диску.
        $style_file = SafeFileName::basename($this->request->get('file'));
        
        if (!empty($style_file) && pathinfo($style_file, PATHINFO_EXTENSION) != 'css') {
            exit();
        }
        
        // Якщо не вказано - згадуємо його із сесії
        if (empty($style_file) && isset($_SESSION['last_edited_style'])) {
            $style_file = $_SESSION['last_edited_style'];
        }
        // Інакше беремо перший файл зі списку
        elseif (empty($style_file)) {
            $style_file = reset($styles);
        }
        
        // Передаємо ім'я шаблону в дизайн
        $this->design->assign('style_file', $style_file);
        
        // Якщо можемо прочитати файл - передаємо вміст у дизайн
        if (is_readable($styles_dir.$style_file)) {
            $style_content = file_get_contents($styles_dir.$style_file);
            $this->design->assign('style_content', $style_content);
        }
        
        // Якщо немає прав на запис - передаємо в дизайн попередження
        if (!empty($style_file) && !is_writable($styles_dir.$style_file) && !is_file($styles_dir.'../locked')) {
            $this->design->assign('message_error', 'permissions');
        } elseif (is_file($styles_dir.'../locked')) {
            $this->design->assign('message_error', 'theme_locked');
        } else {
            // Запам'ятовуємо в сесії ім'я шаблону, що редагується
            $_SESSION['last_edited_style'] = $style_file;
        }
        
        $this->design->assign('theme', $currentTheme);
        $this->design->assign('styles', $styles);
        $this->response->setContent($this->design->fetch('styles.tpl'));
    }
    
}
