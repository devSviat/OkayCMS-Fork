<?php

namespace Admin;

use Okay\Admin\Controllers\SettingsIndexingAdmin;
use PHPUnit\Framework\TestCase;

/**
 * Числові поля «Налаштувань індексації»: літери раніше мовчки зберігались як 0, тобто
 * «без обмеження» або «типове значення». Тепер таке поле не змінюється, а сторінка про це каже.
 */
class SettingsIndexingNumbersTest extends TestCase
{
    private const string TEMPLATE = __DIR__ . '/../../backend/design/html/settings_indexing.tpl';

    private const array FIELDS = [
        'robots_category_brand_min_products',
        'max_brands_filter_depth',
        'max_other_filter_depth',
        'max_features_filter_depth',
        'max_features_values_filter_depth',
        'max_filter_depth',
        'brand_feature_landings_min_products',
        'brand_feature_landings_max_share',
    ];

    public function testOnlyWholeNumbersAreAccepted(): void
    {
        $this->assertSame(0, SettingsIndexingAdmin::wholeNumber(''), 'порожньо — як і раніше, 0');
        $this->assertSame(0, SettingsIndexingAdmin::wholeNumber(null));
        $this->assertSame(12, SettingsIndexingAdmin::wholeNumber(' 12 '));
        foreach (['вв1', '1.5', '-3', '1e3', '12a'] as $bad) {
            $this->assertNull(SettingsIndexingAdmin::wholeNumber($bad), $bad);
        }
        $this->assertNull(SettingsIndexingAdmin::wholeNumber(['1']));
    }

    public function testNumericFieldsAreNumberInputs(): void
    {
        $tpl = (string)file_get_contents(self::TEMPLATE);
        foreach (self::FIELDS as $field) {
            $this->assertMatchesRegularExpression('~<input name="' . $field . '"[^>]*type="number"[^>]*min="\d+"[^>]*step="1"~', $tpl, $field);
        }
    }

    public function testRobotsCardIsVisibleOnNarrowScreens(): void
    {
        $this->assertStringNotContainsString('hidden-md-down', (string)file_get_contents(self::TEMPLATE));
    }

    public function testPageReportsSavedAndRejectedNumbers(): void
    {
        $tpl = (string)file_get_contents(self::TEMPLATE);
        $this->assertStringContainsString("\$message_error == 'number_invalid'", $tpl);
        $this->assertStringContainsString("\$message_success == 'saved'", $tpl);
    }
}
