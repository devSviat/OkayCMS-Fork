<?php

namespace Okay\Core\SmartyPlugins\Plugins;

use Okay\Core\Settings;
use Okay\Core\SmartyPlugins\Modifier;

/**
 * Скорочує лічильник для вузьких блоків адмінки: 1034 → «1K», 27384 → «27,3K», 1250000 → «1,2M».
 * З `$full` повертає точне число з роздільником тисяч — для підказки до скороченого.
 * Роздільники ті самі, що в цінах магазину.
 */
class CompactNumber extends Modifier
{
    protected $tag = 'compact_number';

    private const array UNITS = [1_000_000 => 'M', 1_000 => 'K'];

    public function __construct(private readonly Settings $settings)
    {
    }

    public function run($number, $full = false): string
    {
        $number = (int)$number;
        if ($full) {
            return number_format($number, 0, '', (string)$this->settings->get('thousands_separator'));
        }

        foreach (self::UNITS as $unit => $suffix) {
            if ($number < $unit) {
                continue;
            }
            // Від сотні одиниць без десяткових, щоб ширина лишалась у межах чотирьох знаків.
            $factor = $number < 100 * $unit ? 10 : 1;
            // intdiv: обрізання вниз без похибки float (2300 / 1000 * 10 = 22,999…). Вниз, бо скорочення
            // не має перевищувати справжнє число: 999 999 — «999K», а не «1000K».
            $scaled = intdiv($number * $factor, $unit);
            $whole = intdiv($scaled, $factor);
            $fraction = $scaled % $factor;

            return $whole . ($fraction > 0 ? (string)$this->settings->get('decimals_point') . $fraction : '') . $suffix;
        }

        return (string)$number;
    }
}
