<?php


namespace Okay\Admin\Helpers;


use Okay\Core\EntityFactory;
use Okay\Core\Image;
use Okay\Core\Import;
use Okay\Core\Languages;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\QueryFactory;
use Okay\Core\Translit;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\CurrenciesEntity;
use Okay\Entities\FeaturesEntity;
use Okay\Entities\FeaturesValuesEntity;
use Okay\Entities\ImagesEntity;
use Okay\Entities\ProductsEntity;
use Okay\Entities\VariantsEntity;

class BackendImportHelper
{
    
    private $import;
    private $queryFactory;
    private $languages;
    private $entityFactory;
    private $imageCore;

    /** @var FeaturesEntity */
    private $featuresEntity;
    
    public function __construct(
        Import $import,
        QueryFactory $queryFactory,
        Languages $languages,
        EntityFactory $entityFactory,
        Image $imageCore
    ) {
        $this->import = $import;
        $this->queryFactory = $queryFactory;
        $this->languages = $languages;
        $this->entityFactory = $entityFactory;
        $this->imageCore = $imageCore;

        $this->featuresEntity = $entityFactory->get(FeaturesEntity::class);
    }
    
    // Імпорт одного товару $item[column_name] = value;
    public function importItem($item)
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);

        /** @var VariantsEntity $variantsEntity */
        $variantsEntity = $this->entityFactory->get(VariantsEntity::class);

        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);
        
        $importedItem = new \stdClass();

        // Перевіримо чи не порожні назва і артикул (має бути хоч щось із них)
        if (empty($item['sku']) && empty($item['name'])) {
            return ExtenderFacade::execute(__METHOD__, false, func_get_args());
        }

        // Підготуємо товар для додавання в базу
        $product = $this->parseProductData($item);
        
        // Якщо заданий бренд
        if (!empty($item['brand'])) {
            $item['brand'] = trim($item['brand']);
            // Знайдемо його за іменем
            $brandId = $this->searchBrand($item['brand']);

            if (!$product['brand_id'] = $brandId) {

                /** @var BrandsEntity $brandsEntity */
                $brandsEntity = $this->entityFactory->get(BrandsEntity::class);
                
                // Створимо, якщо не знайдено
                $brand = $this->prepareAddBrand([
                    'name'             => $item['brand'],
                    'meta_title'       => $item['brand'],
                    'meta_keywords'    => $item['brand'],
                    'meta_description' => $item['brand'],
                ]);
                $product['brand_id'] = $brandsEntity->add($brand);
            }
        }

        // Якщо задана категорія
        $categoryId = null;
        $categoriesIds = [];
        if (!empty($item['category'])) {
            foreach (explode($this->import->getCategoryDelimiter(), $item['category']) as $c) {
                $categoriesIds[] = $this->importCategory($c);
            }
            $categoryId = reset($categoriesIds);
        }

        // Підготуємо варіант товару
        $variant = $this->parseVariantData($item);
        
        // Одразу дозволимо модулям визначити товар за своєю логікою
        $importItemData = $this->preSearchImportProductData($product, $variant);
        
        // Якщо ж товар не було знайдено модулями, шукаємо за стандартною логікою. Також цей метод можна розширити екстендером
        $importItemData = $this->searchImportProductData($product, $variant, $importItemData);

        if (!empty($importItemData['productId'])) {
            $productId = (int)$importItemData['productId'];
        }
        if (!empty($importItemData['variantId'])) {
            $variantId = (int)$importItemData['variantId'];
        }

        $importedItem->status = $importItemData['status'];

        if (isset($importedItem->status)) {
            if (!empty($product)) {
                if (!empty($productId)) {
                    if (empty($product['url'])) {
                        $select = $this->queryFactory->newSelect();
                        $current_url = $select->cols(['url'])
                            ->from('__products')
                            ->where('id=:id')
                            ->limit(1)
                            ->bindValue('id', $productId)
                            ->result('url');
                    } else {    //  якщо в БД є url і користувач хоче змінити його через csv
                        $current_url = isset($product['url']) ? Translit::translit($product['url']) : '';
                        $current_url = str_replace('.', '', $current_url);
                    }
                } else {
                    $current_url = isset($product['url']) ? Translit::translit($product['url']) : '';
                    $current_url = str_replace('.', '', $current_url);
                }

                if (empty($current_url) && !empty($itemFromCsv['name'])) {
                    $current_url = Translit::translit($itemFromCsv['name']);
                    $current_url = str_replace('.', '', $current_url);
                }

                if (!empty($current_url)) {
                    $product['url'] = $this->resolveImportProductUrl($current_url, !empty($productId) ? (int)$productId : null);
                }
                
                if (empty($productId)) {
                    $preparedProduct = $this->prepareAddProduct($product);
                    $productId = $productsEntity->add($preparedProduct);
                } else {
                    $preparedProduct = $this->prepareUpdateProduct($product);
                    $productsEntity->update($productId, $preparedProduct);
                }
            }
            
            if (empty($variantId) && !empty($productId)) {
                $select = $this->queryFactory->newSelect();
                $pos = $select->cols(['MAX(v.position) as pos'])
                    ->from('__variants v')
                    ->where('v.product_id=:product_id')
                    ->limit(1)
                    ->bindValue('product_id', $productId)
                    ->result('pos');

                $variant['position'] = $pos+1;
                $variant['product_id'] = $productId;
                if (!isset($variant['currency_id'])) {
                    /** @var CurrenciesEntity $currenciesEntity */
                    $currenciesEntity = $this->entityFactory->get(CurrenciesEntity::class);
                    
                    $currency = $currenciesEntity->getMainCurrency();
                    $variant['currency_id'] = $currency->id;
                }

                $preparedVariant = $this->prepareAddVariant($variant);
                $variantId = $variantsEntity->add($preparedVariant);
            } elseif (!empty($variantId) && !empty($variant)) {
                $preparedVariant = $this->prepareUpdateVariant($variant);
                $variantsEntity->update($variantId, $preparedVariant);
            }
        }

        if(!empty($variantId) && !empty($productId)) {
            // Потрібно повернути оновлений товар
            $importedItem->variant = $variantsEntity->findOne(['id' => $variantId]);
            $importedItem->product = $productsEntity->findOne(['id' => $productId]);

            // Додаємо категорії до товару
            $select = $this->queryFactory->newSelect();
            $pos = $select->cols(['MAX(position) as pos'])
                ->from('__products_categories')
                ->where('product_id=:product_id')
                ->bindValue('product_id', $productId)
                ->result('pos');

            $pos = $pos === false ? 0 : $pos + 1;
            if (!empty($categoriesIds)) {
                foreach ($categoriesIds as $cId) {
                    $categoriesEntity->addProductCategory($productId, $cId, $pos++);
                }
            }

            // Зображення товарів
            $imagesIds = [];
            if (isset($item['images'])) {
                $imagesIds = $this->importImages($productId, $item['images']);
            }

            $mainInfo = [];
            $mainImage = reset($imagesIds);
            if (!empty($mainImage)) {
                $mainInfo['main_image_id'] = $mainImage;
            }

            if (!empty($categoryId)) {
                $mainInfo['main_category_id'] = $categoryId;
            }

            if (!empty($mainInfo)) {
                $productsEntity->update($productId, $mainInfo);
            }

            // Характеристики товару
            $features = [];
            foreach ($item as $featureName => $featureValue) {
                if ($this->isFeature($featureName)) {
                    $features[$featureName] = $featureValue;
                }
            }

            if (!empty($features)) {
                $this->addFeatures($features, $productId, $categoryId);
            }

            $this->afterImportProductProcedure($importedItem->product, $importedItem->variant, $categoriesIds);
            
            return ExtenderFacade::execute(__METHOD__, $importedItem, func_get_args());
        }
        
        return ExtenderFacade::execute(__METHOD__, false, func_get_args());
    }

    /**
     * Метод потрібен, щоб модулі могли вносити свої зміни після імпорту
     * 
     * @param $product
     * @param $variant
     * @param $categoriesIds
     */
    private function afterImportProductProcedure($product, $variant, $categoriesIds)
    {
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
    
    private function parseVariantData($itemFromCsv)
    {
        $variant = [];

        if (isset($itemFromCsv['variant'])) {
            $variant['name'] = trim($itemFromCsv['variant']);
        }

        if (isset($itemFromCsv['price'])) {
            $price = str_replace(',', '.', str_replace(' ', '', trim($itemFromCsv['price'])));
            if (!empty($price) || $price === '0.00' || $price === '0.0' || $price === '0') {
                $variant['price'] = $price;
            }
        }

        if (isset($itemFromCsv['compare_price'])) {
            $comparePrice = str_replace(',', '.', str_replace(' ', '', trim($itemFromCsv['compare_price'])));
            if (!empty($comparePrice) || $comparePrice === '0.00' || $comparePrice === '0.0' || $comparePrice === '0') {
                $variant['compare_price'] = $comparePrice;
            }
        }

        if (isset($itemFromCsv['stock'])) {
            if ($itemFromCsv['stock'] == '') {
                $variant['stock'] = null;
            } else {
                $variant['stock'] = trim($itemFromCsv['stock']);
            }
        }

        if (isset($itemFromCsv['sku'])) {
            $variant['sku'] = trim($itemFromCsv['sku']);
        }

        if (isset($itemFromCsv['currency'])) {
            $variant['currency_id'] = intval($itemFromCsv['currency']);
        }
        if (isset($itemFromCsv['weight'])) {
            $variant['weight'] = (float)str_replace(',', '.', str_replace(' ', '', trim($itemFromCsv['weight'])));
        }

        if (isset($itemFromCsv['units'])) {
            $variant['units'] = $itemFromCsv['units'];
        }
        return ExtenderFacade::execute(__METHOD__, $variant, func_get_args());
    }

    private function parseProductData($itemFromCsv)
    {
        $product = [];

        if (isset($itemFromCsv['name'])) {
            $product['name'] = trim($itemFromCsv['name']);
        }

        if (isset($itemFromCsv['meta_title'])) {
            $product['meta_title'] = trim($itemFromCsv['meta_title']);
        }

        if (isset($itemFromCsv['meta_keywords'])) {
            $product['meta_keywords'] = trim($itemFromCsv['meta_keywords']);
        }

        if (isset($itemFromCsv['meta_description'])) {
            $product['meta_description'] = trim($itemFromCsv['meta_description']);
        }

        if (isset($itemFromCsv['annotation'])) {
            $product['annotation'] = trim($itemFromCsv['annotation']);
        }

        if (isset($itemFromCsv['description'])) {
            $product['description'] = trim($itemFromCsv['description']);
        }

        if (isset($itemFromCsv['visible'])) {
            $product['visible'] = intval($itemFromCsv['visible']);
        }

        if (isset($itemFromCsv['featured'])) {
            $product['featured'] = intval($itemFromCsv['featured']);
        }

        if (!empty($itemFromCsv['url'])) {
            $product['url'] = trim($itemFromCsv['url']);
        }

        return ExtenderFacade::execute(__METHOD__, $product, func_get_args());
    }
    
    /**
     * Адмінка не дає зберегти товар з чужим url, а імпорт брав його з CSV як є.
     * Два товари з одним url роутер віддає як один, і другий стає недоступним.
     * Наявний товар зайнятий url не отримує й лишається при своєму, новий — з суфіксом.
     */
    private function resolveImportProductUrl(string $url, ?int $productId): string
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);

        $result = $url;
        $owner = $productsEntity->get($url);
        if (!empty($owner) && (int)$owner->id !== $productId) {
            $current = $productId !== null ? $productsEntity->get($productId) : null;
            if (!empty($current->url)) {
                $result = $current->url;
            } else {
                $suffix = 2;
                while ($productsEntity->get($url . '-' . $suffix)) {
                    $suffix++;
                }
                $result = $url . '-' . $suffix;
            }
        }

        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }

        private function addFeatures($features, $productId, $categoryId)
    {
        /** @var FeaturesEntity $featuresEntity */
        $featuresEntity = $this->entityFactory->get(FeaturesEntity::class);
        
        /** @var FeaturesValuesEntity $featuresValuesEntity */
        $featuresValuesEntity = $this->entityFactory->get(FeaturesValuesEntity::class);
        
        $featuresNames   = [];
        $featuresValues  = [];
        $valuesTranslits = [];
        $valuesIds       = [];

        foreach ($features as $featureName => $featureValue) {
            if ($featureValue === '' || empty($categoryId)) {
                continue;
            }

            $featureId = $this->featuresEntity->col('id')->findOne(['name' => $featureName]);

            if (empty($featureId)) {
                $featureId = $featuresEntity->add(['name' => $featureName]);
            }

            $featuresNames[$featureId]  = $featureName;
            $featuresValues[$featureId] = array_filter(
                array_map(trim(...), explode($this->import->getValuesDelimiter(), $featureValue)),
                static fn(string $part): bool => $part !== ''
            );

            foreach ($featuresValues[$featureId] as $value) {
                $valuesTranslits[] = Translit::translitAlpha($value);
            }
        }

        if (empty($featuresNames)) {
            return;
        }

        foreach ($featuresValuesEntity->find(['feature_id' => array_keys($featuresNames), 'translit' => $valuesTranslits]) as $value) {
            $valuesIds[$value->feature_id][$value->translit] = $value->id;
        }

        $featuresValuesEntity->deleteProductValue($productId, null, array_keys($featuresNames));

        $valuesTransaction = "INSERT IGNORE INTO `__products_features_values` (`product_id`, `value_id`) VALUES ";
        $sqlValues = [];

        foreach ($featuresNames as $featureId => $featureName) {
            $featuresEntity->addFeatureCategory($featureId, $categoryId);

            $values = $featuresValues[$featureId];

            foreach ($values as $value) {
                $valueId = null;
                $translit = Translit::translitAlpha($value);

                // Шукаємо значення з таким транслітом
                if (isset($valuesIds[$featureId][$translit])) {
                    $valueId = $valuesIds[$featureId][$translit];
                }

                // Якщо ні, тоді додамо значення
                if (empty($valueId)) {
                    $featureValue = new \stdClass();
                    $featureValue->value = $value;
                    $featureValue->feature_id = $featureId;
                    $featureValue->translit = Translit::translitAlpha($value);

                    $valueId = $featuresValuesEntity->add($featureValue);
                    $valuesIds[$featureId][$translit] = $valueId;
                }

                if (!empty($valueId)) {
                    $sqlValues[$valueId] = "('$productId', '$valueId')";
                }
            }
        }

        if (empty($sqlValues)) {
            return;
        }

        $valuesTransaction .= implode(", ", $sqlValues);

        $sql = $this->queryFactory->newSqlQuery();
        $sql->setStatement($valuesTransaction)->execute();
    }
    
    private function importImages($productId, $itemImages)
    {
        /** @var ImagesEntity $imagesEntity */
        $imagesEntity = $this->entityFactory->get(ImagesEntity::class);
        $imagesIds = [];
        if (!empty($itemImages)) {
            // Зображень може бути кілька, через кому
            $images = explode(',', $itemImages);
            foreach ($images as $image) {
                $image = trim($image);
                if (!empty($image)) {
                    // Ім'я файлу
                    $imageFilename = pathinfo($image, PATHINFO_BASENAME);

                    if (preg_match("~^https?://~", $image)) {
                        $imageFilename = $this->imageCore->correctFilename($imageFilename);
                        $image = rawurlencode($image);
                    }

                    // Додаємо зображення лише якщо такого ще немає в цьому товарі
                    $select = $this->queryFactory->newSelect();
                    $result = $select->cols(['id', 'filename'])
                        ->from('__images')
                        ->where('product_id=:product_id')
                        ->where('(filename=:image_filename OR filename=:image)')
                        ->limit(1)
                        ->bindValue('product_id', $productId)
                        ->bindValue('image_filename', $imageFilename)
                        ->bindValue('image', $image)
                        ->result();

                    if (empty($result->filename)) {
                        $newImage = new \stdClass();
                        $newImage->product_id = $productId;
                        $newImage->filename = $image;
                        $imagesIds[] = $imagesEntity->add($newImage);
                    } else {
                        $imagesIds[] = $result->id;
                    }
                }
            }
        }
        return ExtenderFacade::execute(__METHOD__, $imagesIds, func_get_args());
    }
    
    private function isFeature($importColumnName)
    {
        if (!in_array($importColumnName, $this->import->getInternalColumnsNames()) && !in_array($importColumnName, $this->getModulesColumnsNames())) {
            return true;
        }

        return false;
    }

    // Окрема функція для імпорту категорії
    private function importCategory($category)
    {
        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);
        
        // Поле "категорія" може складатися з кількох імен, розділених subcategory_delimiter-ом
        // Лише неекранований subcategory_delimiter може розділяти категорії
        $delimiter = $this->import->getSubcategoryDelimiter();
        $regex = "/\\DELIMITER((?:[^\\\\\DELIMITER]|\\\\.)*)/";
        $regex = str_replace('DELIMITER', $delimiter, $regex);
        $names = preg_split($regex, $category, 0, PREG_SPLIT_DELIM_CAPTURE);
        $id = null;
        $parent = 0;

        // Для кожної категорії
        foreach ($names as $name) {
            // Замінюємо \/ на /
            $name = trim(str_replace("\\$delimiter", $delimiter, $name));
            if(!empty($name)) {
                // Знайдемо категорію за іменем
                $select = $this->queryFactory->newSelect();
                $id = $select->cols(['id'])
                    ->from(CategoriesEntity::getTable())
                    ->where('name=:name')
                    ->where('parent_id=:parent')
                    ->bindValue('name', $name)
                    ->bindValue('parent', $parent)->result('id');

                // Якщо не знайдено - додамо її
                if (empty($id)) {
                    $preparedCategory = $this->prepareAddCategory([
                        'name'             => $name,
                        'parent_id'        => $parent,
                        'meta_title'       => $name,
                        'meta_keywords'    => $name,
                        'meta_description' => $name,
                        'url'              => Translit::translit($name),
                    ]);
                    $id = $categoriesEntity->add($preparedCategory);
                }

                $parent = $id;
            }
        }
        
        return ExtenderFacade::execute(__METHOD__, $id, func_get_args());
    }
    
    private function prepareAddVariant($variant)
    {
        $variant = (array)$variant;
        // потрібно хоча б одне поле з перекладів
        $fields = VariantsEntity::getFields();
        $tm = array_intersect(array_keys($variant), $fields);
        if (empty($tm) && !empty($fields)) {
            $variant[$fields[0]] = "";
        }

        // Щоб не лаялось, що поле не може бути NULL
        $variant['price'] ??= 0;
        $variant['compare_price'] ??= 0;
        
        return ExtenderFacade::execute(__METHOD__, $variant, func_get_args());
    }
    
    private function prepareUpdateVariant($variant)
    {
        return ExtenderFacade::execute(__METHOD__, $variant, func_get_args());
    }
    
    private function prepareUpdateProduct($variant)
    {
        return ExtenderFacade::execute(__METHOD__, $variant, func_get_args());
    }
    
    private function prepareAddProduct($product)
    {
        // Якщо для нового товару не задано метадані, запишемо туди назву товару
        if (!isset($product['meta_title']) || empty($product['meta_title'])) {
            $product['meta_title'] = $product['name'];
        }

        if (!isset($product['meta_keywords']) || empty($product['meta_keywords'])) {
            $product['meta_keywords'] = $product['name'];
        }

        if (!isset($product['meta_description']) || empty($product['meta_description'])) {
            $product['meta_description'] = $product['name'];
        }
        
        return ExtenderFacade::execute(__METHOD__, $product, func_get_args());
    }
    
    private function prepareAddBrand($brand)
    {
        return ExtenderFacade::execute(__METHOD__, $brand, func_get_args());
    }

    private function searchBrand($brandName)
    {
        if ($this->languages->getLangId()) {
            $select = $this->queryFactory->newSelect();
            $brandId = $select->cols(['brand_id as id'])
                ->from('__lang_brands')
                ->where('name=:name')
                ->where('lang_id=:lang_id')
                ->bindValue('name', $brandName)
                ->bindValue('lang_id', $this->languages->getLangId())
                ->result('id');
        } else {
            $select = $this->queryFactory->newSelect();
            $brandId = $select->cols(['id'])
                ->from('__brands')
                ->where('name=:name')
                ->bindValue('name', $brandName)
                ->result('id');
        }
        return ExtenderFacade::execute(__METHOD__, $brandId, func_get_args());
    }

    /**
     * Цей метод може використовуватися для визначення товару ПЕРЕД стандартною логікою визначення товару.
     * Може бути корисно, якщо потрібно змінити принцип визначення товару при імпорті.
     * Щоб визначити товар, потрібно повернути результат у вигляді масиву $itemData. Див. опис параметрів масиву
     * у методі self::searchImportProductData().
     * 
     * @param $product
     * @param $variant
     * @return array
     */
    private function preSearchImportProductData($product, $variant)
    {
        $itemData = [
            'productId' => null,
            'variantId' => null,
            'status' => 'added',
            'determinedBy' => null,
        ];
        
        return ExtenderFacade::execute(__METHOD__, $itemData, func_get_args());
    }

    /**
     * Метод визначає, шукає товар за вхідними даними. За замовчуванням це sku, productName або variantName 
     * (можуть бути в поєднаннях). Якщо метод визначив товар, він повертає масив результату.
     * 
     * Параметри результату:
     * productId - id товару, який будемо оновлювати
     * variantId - id варіанта, який будемо оновлювати. Якщо не вказано, а є лише productId, варіант буде додано до цього товару
     * status - статус пошуку (added|updated)
     * determinedBy - опис, за якими критеріями знайдено товар. Цей параметр може використовуватися модулями,
     * які розширюють імпорт, і їм важливо знати за якими критеріями було знайдено товар/варіант.
     * Можливі значення за замовчуванням: skuAndVariantName, sku, productName, productNameAndVariantName
     * 
     * @param $product
     * @param $variant
     * @param array $itemData
     * @return array
     */
    private function searchImportProductData($product, $variant, $itemData = [])
    {
        
        if (!empty($itemData['productId']) || !empty($itemData['variantId'])) {
            return ExtenderFacade::execute(__METHOD__, $itemData, func_get_args());
        }

        $status = 'added';
        $determinedBy = null;
        
        // Якщо задано артикул варіанта, знайдемо цей варіант і відповідний товар
        if (!empty($variant['sku'])) {
            $select = $this->queryFactory->newSelect();
            $select->cols(['v.id as variant_id', 'v.product_id'])
                ->from('__variants v')
                ->where('v.sku=:sku')
                ->bindValue('sku', $variant['sku']);

            if (!empty($variant['name'])) {
                $select->where('v.name=:name')
                    ->bindValue('name', $variant['name']);
            }

            if ($result = $select->result()) {
                $productId = (int)$result->product_id;
                $variantId = (int)$result->variant_id;

                if (!empty($variant['name'])) {
                    $determinedBy = 'skuAndVariantName';
                } else {
                    $determinedBy = 'sku';
                }
                
                $status = 'updated';
            } elseif (!empty($product['name'])) {
                $select = $this->queryFactory->newSelect();
                $select->cols(['p.id as product_id'])
                    ->from('__products p')
                    ->where('p.name=:name')
                    ->limit(1)
                    ->bindValue('name', $product['name']);
                
                if ($result = $select->result()) {
                    $productId = (int)$result->product_id;
                    $status = 'added';
                    $determinedBy = 'productName';
                } else {
                    $status = 'added';
                }
            }
        } else {
            // якщо немає артикула, спробуємо за назвою
            $select = $this->queryFactory->newSelect();
            $select->cols(['v.id as variant_id', 'p.id as product_id'])
                ->from('__products p')
                ->join('LEFT', '__variants v', 'v.product_id=p.id')
                ->where('p.name=:p_name')
                ->bindValue('p_name', $product['name']);

            if (!empty($variant['name'])) {
                $select->where('v.name=:v_name')
                    ->bindValue('v_name', $variant['name']);
            }

            $result = $select->result();

            if ($result) {
                $productId = (int)$result->product_id;
                $variantId = (int)$result->variant_id;
                if (empty($variantId)) {
                    $status = 'added';
                } else {
                    $status = 'updated';
                    if (!empty($variant['name'])) {
                        $determinedBy = 'productNameAndVariantName';
                    } else {
                        $determinedBy = 'productName';
                    }

                    //unset($variant['sku']);
                }
            } else {
                $status = 'added';
            }
        }
        $itemData = [];
        if (isset($productId)){
            $itemData['productId'] =  $productId;
        }
        if (isset($variantId)){
            $itemData['variantId'] =  $variantId;
        }
        $itemData['status'] =  $status;
        $itemData['determinedBy'] =  $determinedBy;
        
        return ExtenderFacade::execute(__METHOD__, $itemData, func_get_args());
    }
    
    private function prepareAddCategory($category)
    {
        return ExtenderFacade::execute(__METHOD__, $category, func_get_args());
    }

    public function getModulesColumnsNames()
    {
        $modulesColumnsNames = [];
        return ExtenderFacade::execute(__METHOD__, $modulesColumnsNames, func_get_args());
    }
}