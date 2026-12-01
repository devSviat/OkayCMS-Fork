<?php


namespace Okay\Core\TemplateConfig;


use MatthiasMullie\Minify\JS as JsMinifier;

class JsConfig
{

    private $templateJs = [];
    private $individualJs = [];
    private $deferJsFiles = [];
    private $preloadFiles = [];
    private $filesAttributes = [];

    /**
     * @param Js $js
     * @param string $fullPath повний шлях до файлу
     */
    public function register(Js $js, $fullPath)
    {
        $fileId = md5($fullPath);
        if ($js->getIndividual() === true) {
            if ($js->getDefer() === true) {
                $this->deferJsFiles[$fullPath] = $fullPath;
            }

            if ($js->getPreload() === true) {
                $this->preloadFiles[$fullPath] = $fullPath;
            }

            $this->individualJs[$js->getPosition()][$fileId] = $fullPath;

            $this->filesAttributes[$fullPath] = $js->getAttributes();
        } else {
            $this->templateJs[$js->getPosition()][$fileId] = $fullPath;
        }
    }

    public function hasDefer($filename)
    {
        return isset($this->deferJsFiles[$filename]);
    }

    public function isPreload($filename)
    {
        return isset($this->preloadFiles[$filename]);
    }

    public function getAttributes($filename)
    {
        return $this->filesAttributes[$filename] ?? null;
    }
    
    /**
     * Метод компілює всі зареєстровані JS файли
     * @param string $position head|footer вказівка, куди файл генерується
     * @param string $compileJsDir шлях до директорії, в якій потрібно зберегти скомпільовані css файли
     * @param string $compiledFilenamePrefix префікс імені скомпільованого файлу. Може знадобитися для компіляції
     * @return string compiled filename
     */
    public function compileRegistered($position, $compileJsDir, $compiledFilenamePrefix = null)
    {

        $resultFile = '';
        $compiledFilename = '';
        if (!empty($this->templateJs[$position])) {

            // Визначаємо назву вихідного файлу на основі хешів усіх вхідних файлів
            foreach ($this->templateJs[$position] as $file) {
                $compiledFilename .= md5_file($file);
            }

            $compiledFilename = $compileJsDir . (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . $position . '.' . md5($compiledFilename) . '.js';

            // Якщо файл уже скомпільований, віддаємо його.
            if (file_exists($compiledFilename)) {
                // Оновлюємо дату редагування файлу, щоб він не інвалідувався
                touch($compiledFilename);
                return $compiledFilename;
            }

            foreach ($this->templateJs[$position] as $k=>$file) {
                $filename = pathinfo($file, PATHINFO_BASENAME);

                $resultFile .= '/*! #File ' . $filename . ' */' . PHP_EOL;
                $resultFile .= file_get_contents($file) . PHP_EOL . PHP_EOL;

                // Видаляємо скомпільований файл із зареєстрованих, щоб він повторно не компілювався
                unset($this->templateJs[$position][$k]);
            }
        }

        $minifier = new JsMinifier();
        $minifier->add($resultFile);
        $resultFile = $minifier->minify();

        $this->saveCompileFile($resultFile, $compiledFilename);

        return $compiledFilename;
    }

    /**
     * Метод компілює зареєстровані індивідуальні JS файли
     * @param string $position head|footer вказівка, куди файл генерується
     * @param string $compileJsDir шлях до директорії, в якій потрібно зберегти скомпільовані css файли
     * @param string $compiledFilenamePrefix префікс імені скомпільованого файлу. Може знадобитися для компіляції
     * @return array
     */
    public function compileRegisteredIndividual($position, $compileJsDir, $compiledFilenamePrefix = null)
    {
        $result = [];
        if (!empty($this->individualJs[$position])) {

            foreach ($this->individualJs[$position] as $k=>$fullFilePath) {

                $compiledFilename = $compileJsDir . (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . pathinfo($fullFilePath, PATHINFO_BASENAME) . '.' . md5_file($fullFilePath) . '.js';
                $result[$fullFilePath] = $compiledFilename;

                if (isset($this->deferJsFiles[$fullFilePath])) {
                    $this->deferJsFiles[$compiledFilename] = $compiledFilename;
                    unset($this->deferJsFiles[$fullFilePath]);
                }

                if (isset($this->filesAttributes[$fullFilePath])) {
                    $this->filesAttributes[$compiledFilename] = $this->filesAttributes[$fullFilePath];
                    unset($this->filesAttributes[$fullFilePath]);
                }

                if (file_exists($compiledFilename)) {
                    // Оновлюємо дату редагування файлу, щоб він не інвалідувався
                    touch($compiledFilename);
                } else {
                    $result_file = file_get_contents($fullFilePath) . PHP_EOL . PHP_EOL;

                    $minifier = new JsMinifier();
                    $minifier->add($result_file);
                    $result_file = $minifier->minify();

                    $this->saveCompileFile($result_file, $compiledFilename);
                }
                // Видаляємо скомпільований файл із зареєстрованих, щоб він повторно не компілювався
                unset($this->individualJs[$position][$k]);
            }
        }
        return $result;
    }

    public function compileIndividual($fullFilePath, $compileCssDir, $compiledFilenamePrefix = null)
    {
        $compiledFilename = $compileCssDir . (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . pathinfo($fullFilePath, PATHINFO_BASENAME) . '.' . md5_file($fullFilePath) . '.js';

        if (file_exists($compiledFilename)) {
            // Оновлюємо дату редагування файлу, щоб він не інвалідувався
            touch($compiledFilename);
        } else {
            $result_file = file_get_contents($fullFilePath) . PHP_EOL . PHP_EOL;

            $minifier = new JsMinifier();
            $minifier->add($result_file);
            $result_file = $minifier->minify();

            $this->saveCompileFile($result_file, $compiledFilename);
        }

        return $compiledFilename;
    }

    public static function minifyJs($jsString)
    {
        $minifier = new JsMinifier();
        $minifier->add($jsString);

        return $minifier->minify();
    }

    /**
     * @param $content
     * @param $file
     * Метод зберігає скомпільований js у кеш
     */
    private function saveCompileFile($content, $file)
    {
        if (!empty($content)) {
            // Зберігаємо скомпільований CSS
            file_put_contents($file, $content);
        }
    }
}