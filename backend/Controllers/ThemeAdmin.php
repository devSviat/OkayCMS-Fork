<?php


namespace Okay\Admin\Controllers;


use Okay\Entities\ManagersEntity;
use Okay\Core\Security\SafeFileName;

class ThemeAdmin extends IndexAdmin
{

    private $themes_dir = 'design/';
    private $compiled_dir = 'compiled/';

    /*Робота з шаблонами сайту*/
    public function fetch(ManagersEntity $managersEntity)
    {
        if ($this->request->method('post')) {
            if (isset($_POST['admin_theme']) && $_POST['admin_theme'] != $this->settings->get('theme')) {
                $this->settings->set('admin_theme', $this->request->post('admin_theme'));
            }
            $admin_theme_managers = $this->request->post('admin_theme_managers');
            $this->settings->set('admin_theme_managers', $admin_theme_managers == 'all' ? '' : $admin_theme_managers);

            // .keep_folder тримає compiled/ у git - той самий виняток, що в Design::clearCompiled()
            $this->dirDelete($this->compiled_dir, false, ['.htaccess', '.keep_folder']);
            $old_names = $this->request->post('old_name');
            $new_names = $this->request->post('new_name');
            if (is_array($old_names)) {
                foreach ($old_names as $i=>$old_name) {
                    $new_name = SafeFileName::themeName($new_names[$i]);

                    // $old_name склеювався з themes_dir без жодної перевірки, тому
                    // "../.." виводив rename() за межі design/.
                    $old_name = SafeFileName::themeName($old_name);
                    if ($old_name === '' || $new_name === '') {
                        continue;
                    }

                    if (is_writable($this->themes_dir) && is_dir($this->themes_dir.$old_name) && !is_file($this->themes_dir.$new_name)&& !is_dir($this->themes_dir.$new_name)) {
                        rename($this->themes_dir.$old_name, $this->themes_dir.$new_name);
                        if($this->settings->get('admin_theme') == $old_name) {
                            $this->settings->set('admin_theme', $new_name);
                        }
                        if ($this->settings->get('theme') == $old_name) {
                            $this->settings->set('theme', $new_name);
                        }
                    }
                }
            }

            $action = $this->request->post('action');
            // Значення йде в dirDelete($themes_dir . $action_theme) — рекурсивне
            // видалення. Без фільтра "../.." стирало каталоги поза design/.
            $action_theme  = SafeFileName::themeName($this->request->post('theme'));

            // Порожнє ім'я дало б dirDelete('design/') — тобто знесло б усі теми.
            if ($action_theme === '') {
                $action = null;
            }

            switch ($action) {
                case 'set_main_theme': {
                    /*Встановити тему*/
                    if ($action_theme == $this->settings->get('admin_theme')) {
                        $this->settings->set('admin_theme', '');
                    }
                    $this->settings->set('theme', $action_theme);
                    break;
                }
                case 'clone_theme': {
                    /*Зробити копію теми*/
                    $new_name = $this->settings->get('theme');
                    while (is_dir($this->themes_dir.$new_name) || is_file($this->themes_dir.$new_name)) {
                        $parts = [];
                        if (preg_match('/(.+)_([0-9]+)$/', $new_name, $parts)) {
                            $new_name = $parts[1].'_'.($parts[2]+1);
                        } else {
                            $new_name = $new_name.'_1';
                        }
                    }
                    // Тему перемикаємо лише після вдалої копії: інакше вітрина
                    // йшла б на недокопійований каталог, і мовчки.
                    if (!$this->dirCopy($this->themes_dir.$this->settings->get('theme'), $this->themes_dir.$new_name)) {
                        $this->design->assign('message_error', 'theme_copy_failed');
                        break;
                    }

                    @unlink($this->themes_dir.$new_name.'/locked');
                    $this->settings->set('theme', $new_name);
                    break;
                }
                case 'delete_theme': {
                    /*Видалити тему*/
                    $this->dirDelete($this->themes_dir.$action_theme);
                    if ($action_theme == $this->settings->get('admin_theme')) {
                        $this->settings->set('admin_theme', '');
                    }
                    if ($action_theme == $this->settings->get('theme')) {
                        $t = current($this->getThemes());
                        $this->settings->set('theme', $t->name);
                    }
                    break;
                }
            }
        }

        $themes = $this->getThemes();

        // Якщо немає прав на запис - передаємо в дизайн попередження
        if (!is_writable($this->themes_dir)) {
            $this->design->assign('message_error', 'permissions');
        }

        $current_theme = new \stdClass;
        $current_theme->name = $this->settings->get('theme');
        $current_theme->locked = is_file($this->themes_dir.$current_theme->name.'/locked');
        $managers = $managersEntity->find();
        $this->design->assign('managers', $managers);
        $admin_theme_managers = $this->settings->get('admin_theme_managers');
        $this->design->assign('admin_theme_managers', $admin_theme_managers);
        $this->design->assign('theme', $current_theme);
        $this->design->assign('themes', $themes);
        $this->design->assign('themes_dir', $this->themes_dir);
        $this->response->setContent($this->design->fetch('theme.tpl'));
    }

    private function dirCopy($src, $dst): bool {
        if(is_dir($src)) {
            // Повторний is_dir після невдалого mkdir - гонка двох запитів,
            // та сама ідіома, що в AttemptLimiter.
            if (!is_dir($dst) && !@mkdir($dst, 0755, true) && !is_dir($dst)) {
                return false;
            }

            $files = scandir($src);
            foreach ($files as $file) {
                if ($file != "." && $file != "..") {
                    if (!$this->dirCopy("$src/$file", "$dst/$file")) {
                        return false;
                    }
                }
            }
            @chmod($dst, 0755);
        } elseif(file_exists($src)) {
            if (!@copy($src, $dst)) {
                return false;
            }
            @chmod($dst, 0664);
        }

        return true;
    }

    private function dirDelete($path, $delete_self = true, $ignore = []) {
        if(!$dh = @opendir($path)) {
            return;
        }
        while (false !== ($obj = readdir($dh))) {
            if($obj == '.' || $obj == '..' || in_array($obj, $ignore)) {
                continue;
            }

            if (!@unlink($path . '/' . $obj)) {
                $this->dirDelete($path.'/'.$obj, true);
            }
        }
        closedir($dh);
        if($delete_self) {
            @rmdir($path);
        }
        return;
    }

    private function getThemes() {
        $themes = [];
        if($handle = opendir($this->themes_dir)) {
            while(false !== ($file = readdir($handle))) {
                if(is_dir($this->themes_dir.'/'.$file) && $file[0] != '.') {
                    $theme = new \stdClass;
                    $theme->name = $file;
                    $theme->locked = is_file($this->themes_dir.$file.'/locked');
                    $themes[] = $theme;
                }
            }
            closedir($handle);
            sort($themes);
        }
        return $themes;
    }

}
