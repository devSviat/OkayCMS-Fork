<?php


namespace Okay\Core;


/**
 * Керування налаштуваннями магазину, що зберігаються в базі даних
 * На відміну від класу Config, оперує налаштуваннями, доступними адміну та збереженими в базі даних.
 */
class Settings
{
    
    private $vars;
    private $vars_lang;
    
    /**
     * @var Database
     */
    private $db;

    /**
     * @var Languages
     */
    private $languages;

    /**
     * @var QueryFactory
     */
    private $queryFactory;

    public function __construct(Database $db, Languages $languages, QueryFactory $queryFactory)
    {
        $this->db = $db;
        $this->languages = $languages;
        $this->queryFactory = $queryFactory;
        $this->initSettings();
    }
    
    public function get($param)
    {
        if (isset($this->vars_lang[$param])) {
            return $this->vars_lang[$param];
        } elseif (isset($this->vars[$param])) {
            return $this->vars[$param];
        } else {
            return null;
        }
    }
    
    public function has($param)
    {
        return isset($this->vars_lang[$param]) || isset($this->vars[$param]);
    }
    
    public function set($param, $value)
    {
        if (isset($this->vars_lang[$param])) {
            return;
        }
        
        if(is_array($value)) {
            $valuePrepared = serialize($value);
        } else {
            $valuePrepared = (string) $value;
        }
        
        if(!isset($this->vars[$param])) {
            $insert = $this->queryFactory->newInsert();
            $insert->into('__settings')
                ->cols([
                    'value' => $valuePrepared,
                    'param' => $param,
                ]);

            $this->db->query($insert);
        } elseif ($this->vars[$param] != $value) {
            $update = $this->queryFactory->newUpdate();
            $update->table('__settings')
                ->cols(['value' => $valuePrepared])
                ->where('param = :param');
            $update->bindValue('param', $param);

            $this->db->query($update);
        }

        $this->vars[$param] = $value;
    }
    
    public function __get($param)
    {
        return $this->get($param);
    }

    /*Запис даних у загальні налаштування*/
    public function __set($param, $value)
    {
        $this->set($param, $value);
    }

    /*Вибірка всіх даних з таблиць налаштувань*/
    public function initSettings()
    {
        // Вибираємо з бази ЗАГАЛЬНІ налаштування і записуємо їх у змінну
        $this->vars = [];
        
        $select = $this->queryFactory->newSelect();
        
        $this->db->query($select->cols(['param', 'value'])->from('__settings'));
        foreach($this->db->results() as $result) {
            $this->vars[$result->param] = $this->unserialize($result->value, $result->value);;
        }

        // Вибираємо з бази налаштування з перекладами для поточної мови
        $this->vars_lang = [];
        $multi = $this->getSettings();
        if (is_array($multi)) {
            foreach ($multi as $s) {
                $this->vars_lang[$s->param] = $this->unserialize($s->value, $s->value);
            }
        }
    }

    private function unserialize($value, $default = false)
    {
        $success = true;
        set_error_handler(function () use (&$success) {
            $success = false;
        });
        // Settings columns hold plain arrays and scalars with one exception:
        // cart_discount_sets and purchase_discount_sets are written by
        // BackendDiscountsRequest as arrays of stdClass. Denying every class turned
        // those into __PHP_Incomplete_Class, so DiscountsHelper::parseSet() read
        // null out of $set->set and no coupon or group discount could ever be
        // attached. stdClass carries no methods, no destructor and no __wakeup, so
        // permitting it is not an object-injection gadget - which is what the
        // constraint exists to keep out.
        $original = unserialize($value, ['allowed_classes' => [\stdClass::class]]);
        restore_error_handler();
        return $success ? $original : $default;
    }
    
    /**
     * Adding a new setting for all languages
     * @param string $param
     * @param string $value
     * @return bool
     * @throws \Exception
     */
    private function add($param, $value)
    {
        $select = $this->queryFactory->newSelect();
        $select->from(\Okay\Entities\LanguagesEntity::getTable())
            ->cols(['id']);
        $this->db->query($select);
        $languagesIds = $this->db->results('id');
        
        if (!empty($languagesIds)) {
            foreach ($languagesIds as $lId) {

                $delete = $this->queryFactory->newDelete();
                $delete->from('__settings_lang')
                    ->where('param =:param')
                    ->where('lang_id =:lang_id')
                    ->bindValue('param', $param)
                    ->bindValue('lang_id', $lId);

                $this->db->query($delete);
                
                $insert = $this->queryFactory->newInsert();
                $insert->into('__settings_lang')
                    ->cols([
                        'param' => $param,
                        'value' => $value,
                        'lang_id' => $lId,
                    ]);

                $this->db->query($insert);
                
            }
        } else {
            $delete = $this->queryFactory->newDelete();
            $delete->from('__settings_lang')
                ->where('param =:param')
                ->bindValue('param', $param);

            $this->db->query($delete);

            $insert = $this->queryFactory->newInsert();
            $insert->into('__settings_lang')
                ->cols([
                    'param' => $param,
                    'value' => $value,
                ]);

            if (!$this->db->query($insert)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Updating by $param(current language), or adding;
     * if a setting with specified $param is exist - it will be updated,
     * otherwise it will be added(called add() function).
     * @param string $param
     * @param string $value
     * @return bool
     * @throws \Exception
     */
    public function update($param, $value)
    {
        if (empty($param)) {
            return false;
        }
        $this->vars_lang[$param] = $value;
        $value = is_array($value) ? serialize($value) : (string) $value;

        $select = $this->queryFactory->newSelect();
        $select->from('__settings_lang')
            ->cols(['1'])
            ->where('param = :param')
            ->bindValue('param', $param)
            ->limit(1);
        
        $this->db->query($select);
        if (!$this->db->result()) {
            return $this->add($param, $value);
        } else {
            $delete = $this->queryFactory->newDelete();
            $delete->from('__settings_lang')
                ->where('param =:param')
                ->bindValue('param', $param);
                
            $insert = $this->queryFactory->newInsert();
            $insert->into('__settings_lang')
                ->cols([
                    'param' => $param,
                    'value' => $value,
                ]);

            if ($langId = $this->languages->getLangId()) {
                $delete->where('lang_id =:lang_id')
                    ->bindValue('lang_id', $langId);
                $insert->cols(['lang_id' => $langId]);
            }

            $this->db->query($delete);
            $this->db->query($insert);
            
            return true;
        }
    }

    /**
     * Getting settings.
     * if $langId is not specified, a current language will be returned.
     * $langId = 0 is wrong, will be returned false.
     * @param int $langId
     * @return array|bool
     * @throws \Exception
     */
    public function getSettings($langId = null)
    {
        $select = $this->queryFactory->newSelect();
        $select->from(\Okay\Entities\LanguagesEntity::getTable())
            ->cols(['id'])
            ->where("id=" . (int)$langId)
            ->limit(1);
        $this->db->query($select);
        
        if (!is_null($langId) && !$this->db->results('id')) {
            return false;
        }

        $select = $this->queryFactory->newSelect();
        $select->from('__settings_lang')
            ->cols(['*']);
        
        $langId ??= $this->languages->getLangId();
        if($langId) {
            $select->where('lang_id=:action_object_lang_id');
            $select->bindValues(['action_object_lang_id'=>$langId]);
        }
        $this->db->query($select);
        return $this->db->results();
    }

}
