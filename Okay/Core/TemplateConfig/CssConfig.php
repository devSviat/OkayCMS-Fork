<?php


namespace Okay\Core\TemplateConfig;


use axy\sourcemap\PosMap;
use axy\sourcemap\SourceMap;
use Okay\Core\Request;
use Okay\Core\TemplateConfig\Css as TemplateCss;
use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\Value\Value;

class CssConfig
{

    private $templateCss = [];
    private $individualCss = [];
    private $cssVariables = [];
    private $preloadFiles = [];
    private $filesAttributes = [];

    private $rootDir;
    private $settingsFile;

    public function __construct($rootDir, $settingsFile)
    {
        $this->rootDir = $rootDir;
        $this->settingsFile = $settingsFile;
    }

    /**
     * @param Css $css
     * @param string $fullPath повний шлях до файлу
     */
    public function register(TemplateCss $css, $fullPath)
    {
        $fileId = md5($fullPath);
        if ($css->getIndividual() === true) {
            $this->individualCss[$css->getPosition()][$fileId] = $fullPath;

            if ($css->getPreload() === true) {
                $this->preloadFiles[$fullPath] = $fullPath;
            }

            $this->filesAttributes[$fullPath] = $css->getAttributes();
        } else {
            $this->templateCss[$css->getPosition()][$fileId] = $fullPath;
        }
    }

    public function isPreload($filename)
    {
        return isset($this->preloadFiles[$filename]);
    }

    public function getAttributes($filename)
    {
        return $this->filesAttributes[$filename] ?? null;
    }
    
    public function getCssVariables()
    {

        if (empty($this->cssVariables)) {
            $this->initCssVariables();
        }

        return $this->cssVariables;
    }

    public function updateCssVariables($variables)
    {

        if (empty($variables)) {
            return false;
        }

        if (empty($this->cssVariables)) {
            $this->initCssVariables();
        }

        $oCssParser = new Parser(file_get_contents($this->settingsFile));
        $oCssDocument = $oCssParser->parse();
        foreach ($oCssDocument->getAllRuleSets() as $oBlock) {
            foreach ($oBlock->getDeclarations() as $r) {
                if (isset($variables[$r->getPropertyName()])) {
                    $r->setValue($variables[$r->getPropertyName()]);
                    $this->cssVariables[$r->getPropertyName()] = $variables[$r->getPropertyName()];
                }
            }
        }

        $resultFile = '/**' . PHP_EOL;
        $resultFile .= '* Файл стилів для налаштування шаблону.' . PHP_EOL;
        $resultFile .= '* Реєструвати цей файл для підключення в шаблоні не потрібно' . PHP_EOL;
        $resultFile .= '*/' . PHP_EOL . PHP_EOL;

        // The parser keeps the comments it read, and the renderer emits them again -
        // so prepending the header unconditionally added one more copy of it on every
        // save from Settings -> Theme, growing the file without limit. Leading comment
        // blocks are dropped from the rendered body so exactly one header survives.
        $renderedCss = trim($oCssDocument->render(OutputFormat::createPretty()));
        $renderedCss = ltrim(preg_replace('~\A(?:\s*/\*.*?\*/)+~s', '', $renderedCss));

        $resultFile .= $renderedCss . PHP_EOL;

        // Раніше відмова в правах лишалась непоміченою, і адмінка повідомляла
        // про збереження кольорів, яких не зберегла. Права перевіряються до
        // запису, щоб не друкувати warning у відповідь при debug_mode.
        if (!is_writable($this->settingsFile)) {
            return false;
        }

        return file_put_contents($this->settingsFile, $resultFile) !== false;
    }
    
    /**
     * @param string $position head|footer вказівка, куди файл генерується
     * @param string $compileCssDir шлях до директорії, в якій потрібно зберегти скомпільовані css файли
     * @param string $compiledFilenamePrefix префікс імені скомпільованого файлу. Може знадобитися для компіляції 
     * файлів для різних тем.
     * Метод компілює всі зареєстровані через метод registerCss() CSS файли
     * Збираються вони в одному спільному вихідному файлі, в кеші
     * Також тут підставляються значення змінних CSS.
     * @return string|null
     */
    public function compileRegistered($position, $compileCssDir, $compiledFilenamePrefix = null)
    {

        $resultFile = [];
        $compiledFilename = '';
        if (!empty($this->templateCss[$position])) {

            // Визначаємо назву вихідного файлу на основі хешів усіх вхідних файлів
            foreach ($this->templateCss[$position] as $file) {
                $compiledFilename .= md5_file($file) . (file_exists($this->settingsFile) ? md5_file($this->settingsFile) : '');
            }

            $filenameHash = md5($compiledFilename);
            $mapFile = (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . $position . '.' . $filenameHash . '.css.map';

            $compiledFilename = $compileCssDir . (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . $position . '.' . $filenameHash . '.css';
            // Якщо файл уже скомпільований, віддаємо його.
            if (file_exists($compiledFilename)) {
                // Оновлюємо дату редагування файлу, щоб він не інвалідувався
                touch($compiledFilename);
                return $compiledFilename;
            }

            // Every file is appended straight into one shared map - see compileLines().
            // This used to compile each file to a temporary file with a temporary map,
            // read them back, merge with SourceMap::concat() and delete them.
            $map = new SourceMap();
            $lineNum = 0;
            foreach ($this->templateCss[$position] as $k=>$fullFilePath) {
                $resultFile[] = rtrim($this->compileLines($fullFilePath, $map, $lineNum));
                $resultFile[] = PHP_EOL;
                $lineNum += 1;
            }
            $resultFile[] = "\n/*# sourceMappingURL=".$mapFile." */\n";
            $map->save($compileCssDir . $mapFile);
        }

        $this->saveCompileFile(implode("", $resultFile), $compiledFilename);

        return $compiledFilename;
    }

    /**
     * @param string $position head|footer вказівка, куди файл генерується
     * @param string $compileCssDir шлях до директорії, в якій потрібно зберегти скомпільовані css файли
     * @param string $compiledFilenamePrefix префікс імені скомпільованого файлу. Може знадобитися для компіляції
     * файлів для різних тем.
     * Метод компілює зареєстровані через метод registerCss() CSS індивідуальні файли
     * Також тут підставляються значення змінних CSS.
     * @return array
     */
    public function compileRegisteredIndividual($position, $compileCssDir, $compiledFilenamePrefix = null)
    {
        $result = [];
        if (!empty($this->individualCss[$position])) {

            foreach ($this->individualCss[$position] as $k=>$fullFilePath) {
                $hash = md5(md5_file($fullFilePath) . (file_exists($this->settingsFile) ? md5_file($this->settingsFile) : ''));
                $compiledFilename = $compileCssDir . (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . pathinfo($fullFilePath, PATHINFO_BASENAME) . '.' . $hash . '.css';

                if (isset($this->filesAttributes[$fullFilePath])) {
                    $this->filesAttributes[$compiledFilename] = $this->filesAttributes[$fullFilePath];
                    unset($this->filesAttributes[$fullFilePath]);
                }

                $result[$fullFilePath] = $compiledFilename;

                if (file_exists($compiledFilename)) {
                    // Оновлюємо дату редагування файлу, щоб він не інвалідувався
                    touch($compiledFilename);
                } else {
                    $this->compileFile($fullFilePath, $compiledFilename);
                }
                // Видаляємо скомпільований файл із зареєстрованих, щоб він повторно не компілювався
                unset($this->individualCss[$position][$k]);
            }
        }
        return $result;
    }

    public function compileIndividual($fullFilePath, $compileCssDir, $compiledFilenamePrefix = null)
    {
        $hash = md5(md5_file($fullFilePath) . (file_exists($this->settingsFile) ? md5_file($this->settingsFile) : ''));
        $compiledFilename = $compileCssDir . (!empty($compiledFilenamePrefix) ? $compiledFilenamePrefix . '.' : '') . '.' . pathinfo($fullFilePath, PATHINFO_BASENAME) . '.' . $hash . '.css';

        if (file_exists($compiledFilename)) {
            // Оновлюємо дату редагування файлу, щоб він не інвалідувався
            touch($compiledFilename);
        } else {
            $this->compileFile($fullFilePath, $compiledFilename);
        }

        return $compiledFilename;
    }
    
    /**
     * @param string $fullFilePath абсолютний шлях до файлу у ФС
     * @param string $compiledFilename відносний шлях до файлу
     */
    private function compileFile($fullFilePath, $compiledFilename)
    {
        $map = new SourceMap();
        $mapFile = $compiledFilename . '.map';
        $map->file = $compiledFilename;

        $content = $this->compileLines($fullFilePath, $map, 0);
        $content .= "\n/*# sourceMappingURL=" . pathinfo($mapFile, PATHINFO_BASENAME) . " */\n";

        $map->save($mapFile);
        $this->saveCompileFile($content, $compiledFilename);
    }

    /**
     * Compiles one file and appends its positions to the given map at generated
     * line $generatedLine. Returns the content without the sourceMappingURL
     * comment - the caller appends that.
     *
     * Окремо від compileFile(), щоб compileRegistered() будував одну спільну
     * мапу напряму: злиття мап через SourceMap::concat() — єдиний шлях, який
     * на холодному кеші сипле десятками тисяч E_DEPRECATED, а в адмінці під
     * debug_mode вони друкуються до header() і запит гине на "headers already sent".
     *
     * @param string $fullFilePath absolute path to the file on disk
     * @param SourceMap $map map the positions are appended to
     * @param int $generatedLine line number within the combined file
     * @return string
     */
    private function compileLines($fullFilePath, SourceMap $map, $generatedLine)
    {
        $resultFile = [];
        $posMap = new PosMap(null);
        $generated = $posMap->generated;
        $source = $posMap->source;

        $generated->line = $generatedLine;
        $generated->column = 0;

        $source->fileName = Request::getRootUrl() . '/' . str_replace($this->rootDir, '', $fullFilePath);
        $sourceLine = 0;
        $blockComment = false;

        foreach (file($fullFilePath) as $line) {
            if ($line === '') {
                continue;
            }

            // Вирізаємо блокові коментарі, зберігаючи код по обидва боки від них:
            // у мініфікованому файлі банер ліцензії стоїть посеред рядка, і все,
            // що перед ним, — це теж CSS.
            $clearLine = '';
            $offset = 0;
            $lineLength = strlen($line);
            while ($offset < $lineLength) {
                if ($blockComment === true) {
                    if (($posComment = strpos($line, '*/', $offset)) === false) {
                        break;
                    }
                    $blockComment = false;
                    $offset = $posComment + 2;
                    continue;
                }

                if (($posComment = strpos($line, '/*', $offset)) === false) {
                    $clearLine .= substr($line, $offset);
                    break;
                }
                $clearLine .= substr($line, $offset, $posComment - $offset);
                $blockComment = true;
                $offset = $posComment + 2;
            }

            $line = rtrim($clearLine);

            if (strtolower(pathinfo($fullFilePath, PATHINFO_EXTENSION)) == 'css') {
                $line = $this->setCssVariables($line, $fullFilePath);
            }

            // Рядок, який відкрив коментар, усе одно міг принести код перед ним.
            if ($blockComment === false || $line !== '') {

                $lenPre = strlen($line);
                $line = ltrim($line);
                $generatedStrLen = strlen($line);
                $sourceLenLine = $lenPre - $generatedStrLen;

                $source->line = $sourceLine;
                $source->column = $sourceLenLine;

                if (strtolower(pathinfo($fullFilePath, PATHINFO_EXTENSION)) == 'css') {
                    $resultFile[] = $line;
                }

                $map->addPosition(clone $posMap);
                $generated->column += $generatedStrLen;
                $generated->line = $generatedLine;

            }
            $sourceLine++;
        }

        return implode("", $resultFile);
    }

    private function setCssVariables($cssLine, $file)
    {

        if (empty($this->cssVariables)) {
            $this->initCssVariables();
        }

        // Обчислюємо директорію для підключення ресурсів з css файлу (background-image: url() etc.)
        $subDir = trim(str_replace($this->rootDir, '', pathinfo($file, PATHINFO_DIRNAME)), "/\\");
        $subDir = dirname($subDir);

        // Перепризначаємо змінні з файлу налаштувань шаблону
        $var = trim(preg_replace('~^.+?\s*:\s*var\((.+)?\).*$~', '$1', $cssLine));

        if (isset($this->cssVariables[trim($var)])) {
            $cssLine = str_replace("var({$var})", $this->cssVariables[trim($var)], $cssLine);
        }

        // Перебиваємо у файлі всі відносні шляхи
        if (str_contains($cssLine, 'url') && str_contains($cssLine, '..')) {
            $cssLine = strtr($cssLine, ['../' => '../../' . $subDir . '/']);
        }
//        if (strpos($cssLine, 'url') !== false) {
//            //$cssLine = preg_replace('~url\s*\(\s*(\'|")(?!data)~', 'url($1../../' . $subDir . '/', $cssLine);
//            $cssLine = preg_replace('~url\s*\(\s*(\'|")?(?!data)(.*?)\1?\)~', 'url($1../../' . $subDir . '/$2$1)', $cssLine);
//        }

        return $cssLine;
    }
    
    private function initCssVariables()
    {
        if (empty($this->cssVariables) && file_exists($this->settingsFile)) {
            $oCssParser = new Parser(file_get_contents($this->settingsFile));
            $oCssDocument = $oCssParser->parse();
            foreach ($oCssDocument->getAllRuleSets() as $oBlock) {
                foreach ($oBlock->getDeclarations() as $r) {
                    // getValue() returns either a plain string or a Value object (Color,
                    // Size, RuleValueList, etc.) - since php-css-parser 9.x, Value no longer
                    // has __toString(), only render(OutputFormat). A bare (string) cast on
                    // a Value throws; that's what broke on colors like --okay-basic-company.
                    $value = $r->getValue();
                    $css_value = $value instanceof Value ? $value->render(OutputFormat::createPretty()) : (string)$value;
                    if (str_starts_with($r->getPropertyName(), '--')) {
                        $this->cssVariables[$r->getPropertyName()] = $css_value;
                    }
                }
            }
        }
    }
    
    /**
     * @param $content
     * @param $file
     * Метод зберігає скомпільований css у кеш
     */
    private function saveCompileFile($content, $file)
    {
        if (!empty($content)) {
            // Зберігаємо скомпільований CSS
            file_put_contents($file, $content);
        }
    }
    
}