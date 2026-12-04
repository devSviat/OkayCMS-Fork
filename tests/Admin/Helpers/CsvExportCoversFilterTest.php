<?php

namespace Admin\Helpers;

use Okay\Admin\Helpers\BackendOrdersHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** Кнопка CSV-експорту списку замовлень зʼявляється, лише коли експорт застосує весь фільтр списку. */
class CsvExportCoversFilterTest extends TestCase
{
    public function testCoreFiltersAreExported(): void
    {
        $this->assertTrue($this->helper()->csvExportCoversFilter([
            'page' => 1,
            'limit' => 40,
            'status_id' => 2,
            'label' => 3,
            'from_date' => '01.11.2026',
            'to_date' => null,
            'user_id' => 9,
        ]));
    }

    #[DataProvider('unexportedFilters')]
    public function testFilterUnknownToExportHidesIt(string $key, mixed $value): void
    {
        $this->assertFalse($this->helper()->csvExportCoversFilter(['page' => 1, 'limit' => 40, $key => $value]));
    }

    public static function unexportedFilters(): array
    {
        return [
            'пошук' => ['keyword', 'Іван'],
            'id від розширення (бренд, номер відправлення)' => ['id', [7, 9]],
            'фільтр перевізника' => ['np_waybill_group', 'arrived'],
        ];
    }

    private function helper(): BackendOrdersHelper
    {
        return (new ReflectionClass(BackendOrdersHelper::class))->newInstanceWithoutConstructor();
    }
}
