<?php


namespace Okay\Core\Adapters\Resize;


abstract class AbstractResize
{

    /**
     * @var int якість зображення, береться з налаштувань 0-100
     */
    protected $imageQuality;

    /**
     * @var null|string шлях до файлу водяного знака
     */
    protected $watermark;

    /**
     * @var int зміщення водяного знака за віссю X
     */
    protected $watermarkOffsetX;

    /**
     * @var int зміщення водяного знака за віссю Y
     */
    protected $watermarkOffsetY;
    
    public function __construct($imageQuality = 80, $watermark = null, $watermarkOffsetX = 0, $watermarkOffsetY = 0)
    {
        $this->imageQuality = $imageQuality;
        $this->watermark    = $watermark;
        $this->watermarkOffsetX = $watermarkOffsetX;
        $this->watermarkOffsetY = $watermarkOffsetY;
    }

    abstract public function resize(
        $srcFile,
        $dstFile,
        $maxW,
        $maxH,
        $setWatermark = null,
        $crop_params = []
    );

    /**
     * Обчислює розміри зображення, до яких потрібно його пропорційно зменшити, щоб вписати в квадрат $maxW x $maxH
     * @param $srcW - ширина вихідного зображення
     * @param $srcH - висота вихідного зображення
     * @param int $maxW - максимальна ширина
     * @param int $maxH - максимальна висота
     * @return array|bool
     */
    protected function calcContainSize($srcW, $srcH, $maxW = 0, $maxH = 0)
    {
        if($srcW == 0 || $srcH == 0) {
            return false;
        }

        $dstW = $srcW;
        $dstH = $srcH;

        if($srcW > $maxW && $maxW>0) {
            $dstH = $srcH * ($maxW/$srcW);
            $dstW = $maxW;
        }
        if($dstH > $maxH && $maxH>0) {
            $dstW = $dstW * ($maxH/$dstH);
            $dstH = $maxH;
        }
        return [$dstW, $dstH];
    }
    
}
