<?php


namespace Okay\Helpers;


use Okay\Core\EntityFactory;
use Okay\Core\Languages;
use Okay\Core\MetadataTemplate;
use Okay\Core\QueryFactory\Select;
use Okay\Core\ServiceLocator;
use Okay\Core\Settings;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\FeaturesEntity;
use Okay\Entities\FeaturesValuesEntity;
use Okay\Entities\ImagesEntity;

/**
 * Class XmlFeedHelper
 * @package Okay\Helpers
 * 
 * Цей хелпер використовується як допоміжний для формування XML-вивантажень
 */

class XmlFeedHelper
{
    public const DESCRIPTION_FIELD = 'description';
    public const ANNOTATION_FIELD = 'annotation';

    /** @var Languages */
    private $languages;
    
    private $siteName;
    private $defaultProductsSeoPattern;
    private $allCategories;
    private $mainCurrency;
    private $allCurrencies;
    
    private MetadataTemplate $metadataTemplate;

    /**
     * $metadataTemplate необов'язковий: модулі створюють хелпер через new з трьома аргументами.
     */
    public function __construct(
        Languages $languages,
        Settings $settings,
        EntityFactory $entityFactory,
        ?MetadataTemplate $metadataTemplate = null
    ) {
        $this->metadataTemplate = $metadataTemplate ?? ServiceLocator::getInstance()->getService(MetadataTemplate::class);
        $this->languages = $languages;
        $this->siteName = $settings->get('site_name');
        $this->defaultProductsSeoPattern = (object)$settings->get('default_products_seo_pattern');
        
        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $entityFactory->get(CategoriesEntity::class);
        
        $this->allCategories = $categoriesEntity->find();

        /** @var CurrenciesEntity $currenciesEntity */
        $currenciesEntity = $entityFactory->get(CurrenciesEntity::class);

        $this->mainCurrency  = $currenciesEntity->getMainCurrency();
        $this->allCurrencies = $currenciesEntity->mappedBy('id')->find();
        
    }

    /**
     * Приймає масив тегів, кожен з яких є масивом з ключами:
     * data - значення, яке потрібно вставити в тег (можна текст XML, якщо там має бути вкладений тег, а можна
     *        інший масив із тегами, оскільки метод рекурсивний)
     * tag - якщо багато тегів з однаковою назвою, можна вказувати її не в ключі масиву, а вказати тут
     *       назву тега
     * attributes - асоціативний масив атрибутів тега, ключ - назва атрибута, значення - значення атрибута
     *
     * Приклад:
     * [
     *      [
     *          'tag' => 'item',
     *          'attributes => [
     *              'id' => 245
     *          ],
     *          'data' => 'item_text_1'
     *      ],
     *      [
     *          'tag' => 'item',
     *          'attributes => [
     *              'id' => 246
     *          ],
     *          'data' => [...]
     *      ]
     * ]
     *
     * @param array $items
     * @return string
     */
    public function compileItems(array $items): string
    {
        $result = '';

        foreach ($items as $key => $item) {
            $result .= $this->compileItem($item['data'] ?? [], $item['tag'] ?? $key, $item['attributes'] ?? []);
        }

        return $result;// No ExtenderFacade
    }
    
    /**
     * Метод формує XML-рядок на основі даних із масиву.
     * Метод приймає масив як опис офера. Ключ масиву - це назва тега, а значення - масив з ключами:
     * data - значення, яке потрібно вставити в тег (можна текст XML, якщо там має бути вкладений тег, а можна
     *        інший масив із тегами)
     * tag - якщо багато тегів з однаковою назвою, можна вказувати її не в ключі масиву, а вказати тут
     *       назву тега
     * attributes - асоціативний масив атрибутів тега, ключ - назва атрибута, значення - значення атрибута
     *
     * Наприклад:
     * $result['id']['data'] = 1;
     * $result[] = [
     *      'data' => '2',
     *      'tag' => 'guarantee',
     *      'attributes' => [
     *          'type' => 'shop',
     *      ],
     *  ];
     * сформує XML:
     * <id>1</id>
     * <guarantee type="shop">2</guarantee>
     *
     * @param mixed $data опис офера
     * @param string $itemTag назва тега, в який потрібно обгорнути сам офер
     * @param array $itemTagAttributes атрибути для тега офера
     * @return string
     */
    public function compileItem($data, $itemTag = null, array $itemTagAttributes = [])
    {
        $xmlProduct = '';
        if (!empty($itemTag)) {

            $itemTagAttributesString = '';
            if (!empty($itemTagAttributes)) {
                foreach ($itemTagAttributes as $attrName => $attrValue) {
                    $itemTagAttributesString .= " {$attrName}=\"{$attrValue}\"";
                }
            }

            $xmlProduct .= PHP_EOL."<{$itemTag}{$itemTagAttributesString}>";
        }

        if (is_array($data)) {
            $xmlProduct .= $this->compileItems($data);
        } else {
            $xmlProduct .= $data;
        }

        if (!empty($itemTag)) {
            $xmlProduct .= "</{$itemTag}>" . PHP_EOL;
        }
        return $xmlProduct;// No ExtenderFacade
    }

    /**
     * Метод додає до sql-запиту join таблиць властивостей та значень, але таким чином, щоб усі значення були
     * склеєні в одну колонку результату вибірки. Далі через метод self::attachFeatures() можна їх розпарсити.
     *
     * @param Select $select
     * @return Select
     */
    public function joinFeatures(Select $select): Select
    {
        $select->cols([
            'GROUP_CONCAT(DISTINCT lf.feature_id, "!-", lf.name SEPARATOR "@|@") AS features_string',
            'GROUP_CONCAT(DISTINCT fv.feature_id, "!-", lfv.value SEPARATOR "@|@") AS values_string',
            'GROUP_CONCAT(DISTINCT f.id, "!-", f.auto_name_id SEPARATOR "@|@") AS auto_name_id_string',
            'GROUP_CONCAT(DISTINCT f.id, "!-", f.auto_value_id SEPARATOR "@|@") AS auto_value_id_string',
        ])
            ->leftJoin('__products_features_values pv', 'pv.product_id = p.id')
            ->leftJoin(FeaturesValuesEntity::getTable().' AS  fv', 'pv.value_id = fv.id')
            ->leftJoin(FeaturesValuesEntity::getLangTable().' AS  lfv', 'fv.id = lfv.feature_value_id and lfv.lang_id=' . $this->languages->getLangId())
            ->leftJoin(FeaturesEntity::getTable().' AS  f', 'fv.feature_id = f.id AND f.visible')
            ->leftJoin(FeaturesEntity::getLangTable().' AS  lf', 'f.id = lf.feature_id and lf.lang_id=' . $this->languages->getLangId());

        return $select;// No ExtenderFacade
    }

    /**
     * Метод додає до sql-запиту join таблиці зображень, але таким чином, щоб усі зображення товару були
     * склеєні в одну колонку результату вибірки. Далі через метод self::attachProductImages() можна їх розпарсити.
     * 
     * @param Select $select
     * @return Select
     */
    public function joinImages(Select $select)
    {
        $select->cols([
            'GROUP_CONCAT(DISTINCT i.filename ORDER BY i.position SEPARATOR "@|@") as images_string',
        ])->leftJoin(ImagesEntity::getTable().' AS  i', 'i.product_id = p.id');

        return $select;// No ExtenderFacade
    }

    /**
     * Метод парсить рядок із властивостями та їхніми значеннями і складає у властивість $features об'єкта $product у вигляді 
     * масиву, ключем якого є id властивості, значення - масив з ключами id, name, 'values_string' та values.
     * Щоб для цього методу були валідні дані, потрібно обов'язково розширити sql-запит методом self::joinFeatures()
     * 
     * Приклад результату:
     * $product->features[1] = [
     *      'id' => 1,
     *      'name' => 'Feature name',
     *      'values_string' => 'Val 1, Val 2, ..., Val N',
     *      'values' => [
     *          'Val 1',
     *          'Val 2',
     *          ...
     *          'Val N',
     *      ],
     * ]
     *
     * @param object $product рядок вибірки з бази даних
     * @param string $featuresParamName назва параметра в об'єкті $product де зберігаються властивості
     * @param string $valuesParamName назва параметра в об'єкті $product де зберігаються значення властивостей
     * @param string $saveToProperty назва параметра в об'єкті $product в який зберегти розпаршені властивості
     * @return object
     */
    public function attachFeatures(
        object $product,
        string $featuresParamName = 'features_string',
        string $valuesParamName = 'values_string',
        string $saveToProperty = 'features'
    ): object
    {
        if (!empty($product->{$featuresParamName}) && !empty($product->{$valuesParamName})) {
            $features = explode('@|@', $product->{$featuresParamName});
            $values = [];
            foreach (explode('@|@', $product->{$valuesParamName}) as $value) {
                [$featureId, $val] = explode('!-', $value, 2);
                $values[$featureId][] = $val;
            }
            $autoNameIds = [];
            foreach (explode('@|@', $product->auto_name_id_string) as $autoNameId) {
                [$featureId, $val] = explode('!-', $autoNameId, 2);
                if (!empty($val)) {
                    $autoNameIds[$featureId] = $val;
                }
            }

            $autoValueIds = [];
            foreach (explode('@|@', $product->auto_value_id_string) as $autoValueId) {
                [$featureId, $val] = explode('!-', $autoValueId, 2);
                if (!empty($val)) {
                    $autoValueIds[$featureId] = $val;
                }
            }

            foreach ($features as $feature) {
                [$featureId, $featureName] = explode('!-', $feature, 2);

                if (isset($values[$featureId])) {
                    $product->{$saveToProperty}[$featureId] = [
                        'id' => $featureId,
                        'name' => $featureName,
                        'values' => $values[$featureId],
                        'values_string' => implode(', ', $values[$featureId]),
                    ];
                }

                if (isset($autoNameIds[$featureId])) {
                    $product->{$saveToProperty}[$featureId]['auto_name_id'] = $autoNameIds[$featureId];
                }

                if (isset($autoValueIds[$featureId])) {
                    $product->{$saveToProperty}[$featureId]['auto_value_id'] = $autoValueIds[$featureId];
                }
            }
        }

        return $product; // No ExtenderFacade
    }

    public function attachDescriptionByTemplate(
        $product,
        array $metaParts,
        string $descriptionTemplate,
        string $descriptionFieldName
    ) {
        if (!empty($descriptionTemplate)
            && isset($product->{$descriptionFieldName})
            && empty($product->{$descriptionFieldName})
        ) {
            $product->{$descriptionFieldName} = $this->metadataTemplate->compile($descriptionTemplate, $metaParts);
        }

        return $product; // No ExtenderFacade
    }

    /**
     * @param $product
     * @return string
     *
     * Метод повертає шаблон повного опису товару
     */
    public function getDescriptionTemplate($product): string
    {
        // main_category_id nullable, а null як індекс масиву - Deprecated,
        // причому ні ?? ні isset() цього не знімають: індекс обчислюється
        // раніше. getCategoryField() порожню категорію вже терпить.
        $category = $this->categoryOfProduct($product);
        $descriptionTemplate = '';
        if ($data = $this->getCategoryField($category, 'auto_description')) {
            $descriptionTemplate = $data;
        } elseif (!empty($this->defaultProductsSeoPattern->auto_description)) {
            $descriptionTemplate = $this->defaultProductsSeoPattern->auto_description;
        }
        return $descriptionTemplate;
    }

    /**
     * @param $product
     * @return string
     *
     * Метод повертає шаблон короткого опису товару
     */
    public function getAnnotationTemplate($product): string
    {
        $category = $this->categoryOfProduct($product);
        $annotationTemplate = '';
        if ($data = $this->getCategoryField($category, 'auto_annotation')) {
            $annotationTemplate = $data;
        } elseif (!empty($this->defaultProductsSeoPattern->auto_annotation)) {
            $annotationTemplate = $this->defaultProductsSeoPattern->auto_annotation;
        }
        return $annotationTemplate;
    }
    
    public function getMetadataParts($product): array
    {
        $price = round($product->price, 2);
        $comparePrice = null;
        if (isset($this->allCurrencies[$product->currency_id])) {
            // Переводимо в основну валюту сайту
            $variantCurrency = $this->allCurrencies[$product->currency_id];
            if (!empty($product->currency_id) && $variantCurrency->rate_from != $variantCurrency->rate_to) {
                $price = round($product->price * $variantCurrency->rate_to / $variantCurrency->rate_from, 2);
                if (!empty($product->compare_price)) {
                    $comparePrice = round($product->compare_price * $variantCurrency->rate_to / $variantCurrency->rate_from, 2);
                }
            }
        }

        $mataDataParts = [
            '{$brand}'         => $product->brand_name,
            '{$product}'       => $product->product_name,
            '{$price}'         => $price . ' ' . $this->mainCurrency->sign,
            '{$compare_price}' => ($comparePrice != null ? $comparePrice . ' ' . $this->mainCurrency->sign : ''),
            '{$sku}'           => $product->sku,
            '{$sitename}'      => $this->siteName,
        ];

        if (!empty($product->main_category_id) && isset($this->allCategories[$product->main_category_id])) {
            $category = $this->allCategories[$product->main_category_id];
            $mataDataParts['{$category}'] = ($category->name ?: '');
            $mataDataParts['{$category_h1}'] = ($category->name_h1 ?: '');
        }

        if (!empty($product->features)) {
            foreach ($product->features as $feature) {

                if (!empty($feature['auto_name_id'])) {
                    $mataDataParts['{$' . $feature['auto_name_id'] . '}'] = $feature['name'];
                }
                if (!empty($feature['auto_value_id'])) {
                    $mataDataParts['{$' . $feature['auto_value_id'] . '}'] = $feature['values_string'];
                }
            }
        }

        return $mataDataParts; // No ExtenderFacade
    }

    /**
     * Головна категорія товару або null, якщо її немає.
     *
     * @param object $product
     * @return object|null
     */
    private function categoryOfProduct($product)
    {
        $categoryId = $product->main_category_id ?? null;

        if (empty($categoryId)) {
            return null;
        }

        return $this->allCategories[$categoryId] ?? null;
    }

    public function getCategoryField($category, $fieldName)
    {
        if (empty($category)) {
            return false;
        }

        $categoryPath = array_reverse($category->path);
        
        foreach ($categoryPath as $c) {
            if (!empty($c->{$fieldName})) {
                return $c->{$fieldName};
            }
        }
        return false;
    }
    
    /**
     * Метод парсить рядок із зображеннями і складає їх у вигляді масиву filename у властивості images.
     * Щоб для цього методу були валідні дані, потрібно обов'язково розширити sql-запит методом self::joinImages()
     *
     * @param object $product рядок вибірки з бази даних
     * @return object
     */
    public function attachProductImages($product)
    {
        if (!empty($product->images_string)) {
            $images = explode('@|@', $product->images_string);
            $product->images = array_slice($images, 0, 10);
        }

        return $product; // No ExtenderFacade
    }

    /**
     * Сюди приходить будь-яке поле товару, зокрема з nullable-колонки: опис,
     * артикул, бренд.
     *
     * Знімається саме null, а не будь-який тип: приведення через (string)
     * перетворило б масив на рядок "Array" і тихо поклало б його у фід,
     * тоді як зараз такий виклик гучно падає з TypeError.
     */
    public function escape($str)
    {
        return htmlspecialchars(strip_tags($str ?? '')); // no ExtenderFacade
    }

    /**
     * Метод повертає один загальний масив ID категорій, включно з дочірніми, за ID батьків
     * 
     * @param array $categoriesIds масив ID категорій, для яких потрібно зібрати всіх дітей
     * @return array
     * @throws \Exception
     */
    public function addAllChildrenToList(array $categoriesIds)
    {
        $SL = ServiceLocator::getInstance();
        /** @var EntityFactory $ef */
        $ef = $SL->getService(EntityFactory::class);

        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $ef->get(CategoriesEntity::class);

        $uploadCategories = [];
        foreach ($categoriesIds as $cId) {
            $category = $categoriesEntity->get((int)$cId);
            if (!empty($category)) {
                $uploadCategories = array_merge($uploadCategories, $category->children);
            }
        }
        return $uploadCategories; // no ExtenderFacade
    }
    
}