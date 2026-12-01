<?php


namespace Okay\Admin\Controllers;


use Giggsey\Locale\Locale;
use libphonenumber\PhoneNumberUtil;
use Okay\Admin\Helpers\BackendSettingsHelper;
use Okay\Core\BackendTranslations;
use Okay\Core\Phone;
use Okay\Helpers\BrandFeatureLandingsHelper;
use Okay\Helpers\MetaRobotsHelper;

class SettingsIndexingAdmin extends IndexAdmin
{
    /** Ті самі значення, що пропонує форма; 0 — як для категорії з брендом. */
    private const array CANONICAL_ALL_PRODUCTS_BRAND = [
        0,
        CANONICAL_BRAND_PAGE,
        CANONICAL_WITHOUT_FILTER,
        CANONICAL_WITH_FILTER,
        CANONICAL_ABSENT,
    ];

    private const array ROBOTS_ALL_PRODUCTS_BRAND = [
        0,
        ROBOTS_INDEX_FOLLOW,
        ROBOTS_NOINDEX_FOLLOW,
        ROBOTS_NOINDEX_NOFOLLOW,
    ];

    public function fetch()
    {
        if ($this->request->method('post')) {
            
            $this->settings->set('canonical_catalog_pagination', 
                $this->request->post('canonical_catalog_pagination', null, CANONICAL_FIRST_PAGE)
            );
            $this->settings->set('canonical_catalog_page_all', 
                $this->request->post('canonical_catalog_page_all', null, CANONICAL_FIRST_PAGE)
            );
            $this->settings->set('canonical_category_brand', 
                $this->request->post('canonical_category_brand', null, CANONICAL_WITHOUT_FILTER)
            );
            $this->settings->set('canonical_all_products_brand',
                self::allowedOrInherit(
                    $this->request->post('canonical_all_products_brand', 'integer'),
                    self::CANONICAL_ALL_PRODUCTS_BRAND
                )
            );
            $this->settings->set('canonical_category_features', 
                $this->request->post('canonical_category_features', null, CANONICAL_WITHOUT_FILTER)
            );
            $this->settings->set('canonical_catalog_other_filter', 
                $this->request->post('canonical_catalog_other_filter', null, CANONICAL_WITHOUT_FILTER)
            );
            $this->settings->set('canonical_catalog_filter_pagination', 
                $this->request->post('canonical_catalog_filter_pagination', null, CANONICAL_WITHOUT_FILTER_FIRST_PAGE)
            );
            
            $this->settings->set('robots_catalog_pagination', 
                $this->request->post('robots_catalog_pagination', null, ROBOTS_INDEX_FOLLOW)
            );
            $this->settings->set('robots_catalog_page_all', 
                $this->request->post('robots_catalog_page_all', null, ROBOTS_INDEX_FOLLOW)
            );
            $this->settings->set('robots_category_brand', 
                $this->request->post('robots_category_brand', null, ROBOTS_INDEX_FOLLOW)
            );
            $invalid = false;
            $number = function (string $field) use (&$invalid): ?int {
                $value = self::wholeNumber($this->request->post($field));
                $invalid = $invalid || $value === null;

                return $value;
            };

            if (($minProducts = $number('robots_category_brand_min_products')) !== null) {
                $this->settings->set('robots_category_brand_min_products', self::categoryBrandMinProducts($minProducts));
            }
            $this->settings->set('robots_all_products_brand',
                self::allowedOrInherit(
                    $this->request->post('robots_all_products_brand', 'integer'),
                    self::ROBOTS_ALL_PRODUCTS_BRAND
                )
            );
            $this->settings->set('robots_category_features', 
                $this->request->post('robots_category_features', null, ROBOTS_INDEX_FOLLOW)
            );
            $this->settings->set('robots_catalog_other_filter', 
                $this->request->post('robots_catalog_other_filter', null, ROBOTS_INDEX_FOLLOW)
            );
            $this->settings->set('robots_catalog_filter_pagination', 
                $this->request->post('robots_catalog_filter_pagination', null, ROBOTS_INDEX_FOLLOW)
            );

            foreach (['max_brands_filter_depth', 'max_other_filter_depth', 'max_features_filter_depth', 'max_features_values_filter_depth', 'max_filter_depth'] as $setting) {
                if (($depth = $number($setting)) !== null) {
                    $this->settings->set($setting, $depth);
                }
            }

            foreach (array_keys(BrandFeatureLandingsHelper::SETTINGS_MAX) as $setting) {
                if (($landings = $number($setting)) !== null) {
                    $this->settings->set($setting, self::brandFeatureLandingsSetting($setting, $landings));
                }
            }

            // Поле з літерами лишає попереднє значення: тихий 0 означав би «без обмеження».
            $this->design->assign($invalid ? 'message_error' : 'message_success', $invalid ? 'number_invalid' : 'saved');
        }
        
        $this->design->assign('brand_feature_landings_defaults', [
            'min_products' => BrandFeatureLandingsHelper::DEFAULT_MIN_PRODUCTS,
            'max_share' => BrandFeatureLandingsHelper::DEFAULT_MAX_SHARE,
        ]);

        $this->response->setContent('settings_indexing.tpl');
    }

    private static function allowedOrInherit(int $value, array $allowed): int
    {
        return in_array($value, $allowed, true) ? $value : 0;
    }

    /** 0 — без мінімуму, як MetaRobotsHelper::getCategoryBrandMinProducts() трактує значення поза межами. */
    private static function categoryBrandMinProducts(int $value): int
    {
        return $value >= 1 && $value <= MetaRobotsHelper::CATEGORY_BRAND_MIN_PRODUCTS_MAX ? $value : 0;
    }

    /** 0 — типове значення BrandFeatureLandingsHelper. */
    private static function brandFeatureLandingsSetting(string $setting, int $value): int
    {
        return $value >= 1 && $value <= BrandFeatureLandingsHelper::SETTINGS_MAX[$setting] ? $value : 0;
    }

    /** @return ?int ціле невід'ємне число; порожнє поле — 0, як і раніше; null — у полі не число */
    public static function wholeNumber(mixed $raw): ?int
    {
        if ($raw === null) {
            return 0;
        }
        if (!is_string($raw)) {
            return null;
        }
        $raw = trim($raw);
        if ($raw === '') {
            return 0;
        }

        return ctype_digit($raw) && strlen($raw) <= 9 ? (int)$raw : null;
    }
}
