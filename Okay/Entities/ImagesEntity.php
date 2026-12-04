<?php


namespace Okay\Entities;


use Okay\Core\Entity\Entity;
use Okay\Core\Modules\Extender\ExtenderFacade;

class ImagesEntity extends Entity
{
    protected static $fields = [
        'id',
        'name',
        'product_id',
        'filename',
        'position'
    ];

    protected static $langFields = [];

    protected static $searchFields = [];

    protected static $defaultOrderFields = [
        'product_id',
        'position',
    ];

    protected static $table = 'images';
    protected static $langTable;
    protected static $langObject;
    protected static $tableAlias = 'i';

    public function delete($ids)
    {
        foreach ((array)$ids as $id) {
            
            if ($image = $this->get((int)$id)) {
                $filename = $image->filename;
                
                parent::delete($id);
                
                // Якщо це зображення не використовується в інших товарів, видалимо і файли
                if ($this->count(['filename' => $filename]) == 0) {
                    $file = pathinfo($filename, PATHINFO_FILENAME);
                    $ext = pathinfo($filename, PATHINFO_EXTENSION);

                    // Видалити всі ресайзи
                    $resizedImages = glob($this->config->root_dir . $this->config->resized_images_dir . $file . '.*x*.' . $ext);
                    if(is_array($resizedImages)) {
                        foreach ($resizedImages as $f) {
                            @unlink($f);
                        }
                    }
                    $resizedImagesWebp = glob($this->config->root_dir . $this->config->resized_images_dir . $file . '.*x*.' . $ext . '.webp');
                    if(is_array($resizedImagesWebp)) {
                        foreach ($resizedImagesWebp as $f) {
                            @unlink($f);
                        }
                    }

                    @unlink($this->config->root_dir . $this->config->original_images_dir . $filename);
                }
            }
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }

}