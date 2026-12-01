<?php


namespace Okay\Modules\OkayCMS\Banners\Extenders;

use Okay\Modules\OkayCMS\Banners\DTO\BannerImageSettingsDTO;

use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\Modules\Extender\ExtensionInterface;
use Okay\Core\Modules\Module;
use Okay\Modules\OkayCMS\Banners\DTO\BannerSettingsDTO;
use Okay\Modules\OkayCMS\Banners\Helpers\BannersHelper;

class FrontExtender implements ExtensionInterface
{
    
    private $entityFactory;
    private $design;
    private $module;
    private $totalBannersHtml = '';
    private $shortCodesParts = [];
    private $bannersHelper;

    public function __construct(EntityFactory $entityFactory, Design $design, Module $module, BannersHelper $bannersHelper)
    {
        $this->entityFactory = $entityFactory;
        $this->design = $design;
        $this->module = $module;
        $this->bannersHelper = $bannersHelper;

        $this->init();
    }

    public function assignCurrentBanners()
    {
        if (!empty($this->shortCodesParts)) {
            foreach ($this->shortCodesParts as $individualShortCode => $codesPart) {
                $this->design->assign($individualShortCode, $codesPart);
            }
        }
        $this->design->assign('global_banners', $this->totalBannersHtml);
    }
    
    public function metadataGetParts(array $parts = [])
    {
        $shortCodeParts = [];
        if (!empty($this->shortCodesParts)) {
            foreach ($this->shortCodesParts as $individualShortCode => $codesPart) {
                $shortCodeParts['{$' . $individualShortCode . '}'] = $codesPart;
            }
        }
        $parts = array_merge($parts, $shortCodeParts);
        return $parts;
    }
    
    public function init()
    {
        // Встановлюємо директорію HTML із модуля
        $this->design->setModuleDir(__CLASS__);

        $showOnFilter = $this->bannersHelper->getShowOnFilter();
        
        if ($this->design->getVar('product')) {
            $bannersFilter = [
                'visible' => true,
                'show_all_products' => true,
            ];
        } else {
            $bannersFilter = [
                'visible' => true,
                'show_on' => $showOnFilter,
            ];
        }

        $banners = $this->bannersHelper->getBanners($bannersFilter);

        if (!empty($banners)) {
            foreach ($banners as $banner) {
                if (!empty($banner->settings)) {
                    $banner->settings = unserialize($banner->settings, ['allowed_classes' => [BannerSettingsDTO::class, BannerImageSettingsDTO::class]]);
                } else {
                    $banner->settings = new BannerSettingsDTO();
                }
                $this->design->assign('banner_data', $banner);
                // Якщо банер позначено як шорткод, передамо таку змінну в дизайн
                if (!empty($banner->as_individual_shortcode)) {
                    $bannerHtml = $this->design->fetch('show_banner.tpl');
                    $this->shortCodesParts['banner_shortcode_' . $banner->group_name] = $bannerHtml;
                } else {
                    $this->totalBannersHtml .= $this->design->fetch('show_banner.tpl');
                }
            }
        }
        
        // Повернемо назад стандартну директорію шаблонів
        $this->design->rollbackTemplatesDir();
    }
}