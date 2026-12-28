<?php

namespace Tests\Unit\Catalog;

use App\Services\Catalog\ProductSheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Rap2hpoutre\FastExcel\FastExcel;
use Tests\TestCase;

/** A sheet of many products that comes back wrong is answered with every line that is wrong, not with the first cell of it. */
class ASheetSaysEverythingThatIsWrongWithItAtOnceTest extends TestCase
{
    public function test_a_line_that_is_written_as_the_example_is_not_a_fault(): void
    {
        $this->assertSame([], ProductSheet::faults(rows: [ProductSheet::COLUMNS, ProductSheet::COLUMNS]));
    }

    public function test_every_empty_cell_that_has_to_be_filled_is_named_with_its_line(): void
    {
        $faults = ProductSheet::faults(rows: [
            ProductSheet::COLUMNS,
            ['unit' => '', 'unit_price' => '', 'details' => ''] + ProductSheet::COLUMNS,
            ['name' => 'Soap', 'current_stock' => ''] + ProductSheet::COLUMNS,
        ]);

        $this->assertSame(
            [[3, 'unit', 'Rose cream'], [3, 'unit_price', 'Rose cream'], [4, 'current_stock', 'Soap']],
            array_map(static fn (array $fault): array => [$fault['line'], $fault['column'], $fault['product']], $faults),
        );
    }

    public function test_a_nought_is_an_answer_and_not_an_empty_cell(): void
    {
        $this->assertSame([], ProductSheet::faults(rows: [['discount' => 0, 'status' => '0', 'current_stock' => 0] + ProductSheet::COLUMNS]));
    }

    public function test_a_column_the_sheet_does_not_know_and_one_it_lacks_are_said_once_for_the_whole_sheet(): void
    {
        $row = ['colour' => 'red'] + array_diff_key(ProductSheet::COLUMNS, ['unit' => '']);

        $faults = ProductSheet::faults(rows: [$row, $row]);

        $this->assertSame([[1, 'colour', false], [1, 'unit', false]], array_map(static fn (array $fault): array => [$fault['line'], $fault['column'], $fault['isKnown']], $faults));
    }

    /** @return array<string, array{string}> */
    public static function sheetsThatAreHandedOut(): array
    {
        return ['with examples' => ['product_bulk_format.xlsx'], 'empty' => ['product_bulk_format_without_data.xlsx']];
    }

    #[DataProvider('sheetsThatAreHandedOut')]
    public function test_the_page_draws_the_columns_of_the_sheet_it_hands_out(string $sheet): void
    {
        $lines = (new FastExcel)->withoutHeaders()->import(public_path("assets/{$sheet}"));

        $this->assertSame(array_keys(ProductSheet::COLUMNS), array_values(array_filter($lines->first(), static fn ($name): bool => $name !== '')));
    }
}
