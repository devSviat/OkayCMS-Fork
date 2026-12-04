<?php

namespace Core\SmartyPlugins;

use Okay\Core\Settings;
use Okay\Core\SmartyPlugins\Plugins\CompactNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CompactNumberPluginTest extends TestCase
{
    #[DataProvider('compactProvider')]
    public function testCompacts(int|string $number, string $expected): void
    {
        $this->assertSame($expected, $this->plugin(',', ' ')->run($number));
    }

    public static function compactProvider(): array
    {
        return [
            'до тисячі без змін'            => [999, '999'],
            'нуль'                          => [0, '0'],
            'рівно тисяча'                  => [1000, '1K'],
            'десята нуль не пишеться'       => [1034, '1K'],
            'одна десята'                   => [6720, '6,7K'],
            'вниз, не до найближчого'       => [27384, '27,3K'],
            'float дав би 2,2K'             => [2300, '2,3K'],
            'майже десять тисяч'            => [9999, '9,9K'],
            'від сотні тисяч без десяткових' => [123456, '123K'],
            'не 1000K'                      => [999999, '999K'],
            'мільйон'                       => [1250000, '1,2M'],
            'рядок з бази'                  => ['27384', '27,3K'],
        ];
    }

    public function testFullUsesThousandsSeparator(): void
    {
        $this->assertSame('27 384', $this->plugin(',', ' ')->run(27384, true));
        $this->assertSame('27.3K', $this->plugin('.', ',')->run(27384));
    }

    private function plugin(string $decimalsPoint, string $thousandsSeparator): CompactNumber
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnMap([
            ['decimals_point', $decimalsPoint],
            ['thousands_separator', $thousandsSeparator],
        ]);

        return new CompactNumber($settings);
    }
}
