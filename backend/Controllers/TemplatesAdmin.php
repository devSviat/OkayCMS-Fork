<?php


namespace Okay\Admin\Controllers;


use Okay\Core\Security\SafeFileName;
use Okay\Core\TemplateConfig\FrontTemplateConfig;

class TemplatesAdmin extends IndexAdmin
{

    /*Читання файлів шаблону*/
    public function fetch(FrontTemplateConfig $frontTemplateConfig)
    {
        $currentTheme = $frontTemplateConfig->getTheme();

        if ($this->request->get("email")){
            $templatesDir = 'design/'.$currentTheme.'/html/email/';
            $this->design->assign('current_dir', 'email');
        } else {
            $templatesDir = 'design/'.$currentTheme.'/html/';
            $this->design->assign('current_dir', 'html');
        }

        $templates = [];
        // Читаємо всі tpl-файли
        if($handle = opendir($templatesDir)) {
            while(false !== ($file = readdir($handle))) {
                if(is_file($templatesDir.$file) && $file[0] != '.'  && pathinfo($file, PATHINFO_EXTENSION) == 'tpl') {
                    $templates[] = $file;
                }
            }
            closedir($handle);
            asort($templates);
        }

        // Поточний шаблон
        // Перевірялось лише розширення, тому "../../../../other/theme.tpl"
        // читало .tpl з будь-якого місця на диску. Порожнє значення лишаємо
        // null, щоб нижче спрацював вибір першого шаблона зі списку.
        $templateFile = $this->request->get('file');
        if ($templateFile !== null) {
            $templateFile = SafeFileName::basename($templateFile);
        }

        if (!empty($templateFile) && pathinfo($templateFile, PATHINFO_EXTENSION) != 'tpl') {
            exit();
        }

        $templateFile ??= reset($templates);

        // Передаємо ім'я шаблону в дизайн
        $this->design->assign('template_file', $templateFile);
        
        // Якщо можемо прочитати файл - передаємо вміст у дизайн
        if (is_readable($templatesDir.$templateFile)) {
            $template_content = file_get_contents($templatesDir.$templateFile);
            $this->design->assign('template_content', $template_content);
        }
        
        // Якщо немає прав на запис - передаємо в дизайн попередження
        if (!empty($templateFile) && !is_writable($templatesDir.$templateFile) && !is_file($templatesDir.'../locked')) {
            $this->design->assign('message_error', 'permissions');
        } elseif (is_file($templatesDir.'../locked')) {
            $this->design->assign('message_error', 'theme_locked');
        } else {
            // Запам'ятовуємо в сесії ім'я шаблону, що редагується
            $_SESSION['last_edited_template'] = $templateFile;
        }

        $this->design->assign('theme', $currentTheme);
        $this->design->assign('templates', $templates);
        
        $this->response->setContent($this->design->fetch('templates.tpl'));
    }
    
}
