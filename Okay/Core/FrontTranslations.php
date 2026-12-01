<?php


namespace Okay\Core;


use Okay\Core\Modules\Modules;
use Okay\Entities\TranslationsEntity;

#[\AllowDynamicProperties]
class FrontTranslations
{
    
    private $_debugTranslation;
    private $_entityFactory;
    private $_languages;
    private $_modules;
    
    public function __construct(EntityFactory $entityFactory, Languages $languages, Modules $modules, $debugTranslation = false)
    {
        $this->_debugTranslation = (bool)$debugTranslation;
        $this->_entityFactory = $entityFactory;
        $this->_languages = $languages;
        $this->_modules = $modules;
        
        $this->init();
    }

    public function init()
    {
        $langLabel = $this->_languages->getLangLabel();

        /** @var TranslationsEntity $translations */
        $translations = $this->_entityFactory->get(TranslationsEntity::class);
        foreach ($translations->find(['lang' => $langLabel]) as $var => $translation) {
            $this->$var = $translation->value;
        }
    }
    
    public function __get($var)
    {
        // Якщо не знайшли перекладу поточною мовою, подивимося, чи немає цього перекладу основною мовою або вже англійською
        /** @var TranslationsEntity $translations */
        $translations = $this->_entityFactory->get(TranslationsEntity::class);
        $mainLanguage = $this->_languages->getMainLanguage();
        $res = $translations->get($var);
        if (isset($res->{'lang_' . $mainLanguage->label}) || isset($res->lang_en)) {
            if (isset($res->{'lang_' . $mainLanguage->label})) {
                $translation = $res->{'lang_' . $mainLanguage->label}->value;
            } else {
                $translation = $res->lang_en->value;
            }

            $this->$var = $translation;

            // Якщо ввімкнули налагодження перекладів, виведемо відповідне повідомлення для невідомого перекладу
            if ($this->_debugTranslation === true) {
                $translation .= '<b style="color: red!important;">$lang->' . $var . ' from other language</b>';
            }
            return $translation;
        } elseif ($this->_debugTranslation === true) {
            return '<b style="color: red!important;">$lang->' . $var . ' not exists</b>';
        }
    }
    
    public function getTranslation($var)
    {
        return $this->$var;
    }
    
    public function addTranslation($var, $translation)
    {
        $var = preg_replace('~[^\w]~', '', $var);
        $this->$var = $translation;
    }
}
