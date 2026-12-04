<?php


namespace Okay\Core\Adapters\Resize;


class Imagick extends AbstractResize // todo протестувати адаптер Imagick
{

    public function resize($srcFile, $dstFile, $maxW, $maxH, $setWatermark = false, $crop_params = [])
    {
        $thumb = new \Imagick();

        $sharpen = 0.2;

        // Читаємо зображення
        if(!$thumb->readImage($srcFile)) {
            return false;
        }

        // Розміри вихідного зображення
        $srcW = $thumb->getImageWidth();
        $srcH = $thumb->getImageHeight();

        // Чи потрібно обрізати?
        if ($setWatermark === false && ($srcH <= $maxH)) {
            // Ні - просто скопіюємо файл
            if (!copy($srcFile, $dstFile)) {
                return false;
            }
            return true;
        }

        // Розміри прев'ю при пропорційному зменшенні
        [$dstW, $dstH] = $this->calcContainSize($srcW, $srcH, $maxW, $maxH);

        // Уменьшаем
        $thumb->thumbnailImage($dstW, $dstH);

        $watermarkX = 0;
        $watermarkY = 0;
        
        // Встановлюємо водяний знак
        if ($setWatermark === true && !empty($this->watermark) && is_readable($this->watermark)) {
            $overlay = new \Imagick($this->watermark);

            // Get the size of overlay
            $owidth = $overlay->getImageWidth();
            $oheight = $overlay->getImageHeight();

            $watermarkX = min(($dstW-$owidth)*$this->watermarkOffsetX/100, $dstW);
            $watermarkY = min(($dstH-$oheight)*$this->watermarkOffsetY/100, $dstH);
        }

        // Анімовані gif потребують проходу по фреймах
        foreach ($thumb as $frame) {
            // Уменьшаем
            $frame->thumbnailImage($dstW, $dstH);

            /* Set the virtual canvas to correct size */
            $frame->setImagePage($dstW, $dstH, 0, 0);

            // Підвищуємо різкість
            $thumb->adaptiveSharpenImage($sharpen, $sharpen);

            if(isset($overlay) && is_object($overlay)) {
                // П'ятий аргумент - маска каналів, а тут стояла колірна
                // константа COLOR_ALPHA. Для накладання водяного знака
                // потрібні всі канали, тобто типове значення параметра.
                $frame->compositeImage($overlay, \imagick::COMPOSITE_OVER, $watermarkX, $watermarkY);
            }
        }

        // Прибираємо коментарі тощо із зображення
        $thumb->stripImage();
        $thumb->setImageCompressionQuality($this->imageQuality);
        $thumb->setImageCompression($this->imageQuality);

        // Записуємо зображення
        if (!$thumb->writeImages($dstFile, true)) {
            return false;
        }

        // Уборка
        $thumb->destroy();
        if (isset($overlay) && is_object($overlay)) {
            $overlay->destroy();
        }
        return true;
    }
}
