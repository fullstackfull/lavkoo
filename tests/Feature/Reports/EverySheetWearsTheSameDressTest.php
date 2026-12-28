<?php

namespace Tests\Feature\Reports;

use App\Exports\HouseSheet;
use App\Exports\SellerCenterSheet;
use App\Exports\SubscriberListExport;
use App\Services\Documents\SheetDress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\Support\OpensASheet;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** What the pages of the sheets write is read back out of the real file: figures one can add up, days one can sort, and text that stays text. */
final class EverySheetWearsTheSameDressTest extends TestCase
{
    use OpensASheet;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        foreach (['currencies', 'business_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('business_settings', function ($table): void {
            $table->id();
            $table->string('type');
            $table->longText('value')->nullable();
            $table->timestamps();
        });
        Schema::create('currencies', function ($table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('symbol')->nullable();
            $table->string('code')->nullable();
            $table->string('exchange_rate');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        DB::table('currencies')->insert([['name' => 'Saudi riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => '1'], ['name' => 'Kuwaiti dinar', 'symbol' => 'KWD', 'code' => 'KWD', 'exchange_rate' => '1']]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_every_export_of_the_platform_wears_it(): void
    {
        $bare = [];

        foreach ([...glob(app_path('Exports/*.php')), ...glob(base_path('Modules/*/app/Exports/*.php'))] as $file) {
            $class = str_replace(['/', '.php'], ['\\', ''], preg_replace('/^app/', 'App', Str::after($file, base_path() . '/')));

            if (!is_a($class, HouseSheet::class, true)) {
                $bare[] = $class;
            }
        }

        $this->assertSame([SellerCenterSheet::class], $bare, 'the lists of the seller center are read back in by the shop, and have no head');
    }

    public function test_figures_and_days_are_real_ones_and_read_as_they_were_written(): void
    {
        $sheet = $this->dressed(rows: [['SAR 1,250.50', 'KWD 1.250', '12.5%', '05 Dec, 2026', '7'], ['SAR 3.00', '', '0%', '27 Dec, 2026', '8']]);

        $this->assertSame(1250.5, $sheet->getCell('A4')->getValue());
        $this->assertSame('SAR 1,250.50', $this->shownIn(sheet: $sheet, cell: 'A4'));
        $this->assertSame(0.125, $sheet->getCell('C4')->getValue());
        $this->assertSame('12.5%', $this->shownIn(sheet: $sheet, cell: 'C4'));
        $this->assertSame('2026-12-05', Date::excelToDateTimeObject($sheet->getCell('D4')->getValue())->format('Y-m-d'));
        $this->assertSame('5 Dec 2026', $this->shownIn(sheet: $sheet, cell: 'D4'));
        $this->assertSame(8, $sheet->getCell('E5')->getValue());
    }

    public function test_what_is_no_figure_stays_the_text_it_was(): void
    {
        $sheet = $this->dressed(rows: [['007', '501113344', '1029253190', 'XYZ 5.00', '3 (2)'], ['12', '+966500000000', '1029253191', 'SAR 5.00', '4']]);

        foreach (['A4' => '007', 'B4' => '501113344', 'B5' => '+966500000000', 'C4' => '1029253190', 'D4' => 'XYZ 5.00', 'E4' => '3 (2)'] as $cell => $text) {
            $this->assertSame($text, $sheet->getCell($cell)->getValue(), $cell);
        }
    }

    public function test_a_name_that_begins_like_a_formula_is_a_name(): void
    {
        $sheet = $this->opened(new SubscriberListExport(['subscription' => collect([(object) ['email' => '=1+1', 'created_at' => '2026-12-05 10:00:00']])]));

        $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B5')->getDataType());
        $this->assertSame('=1+1', $sheet->getCell('B5')->getValue());
        $this->assertSame('5 Dec 2026', $this->shownIn(sheet: $sheet, cell: 'C5'));
    }

    public function test_the_head_says_what_the_sheet_is_and_when_it_was_made_and_an_empty_one_says_that_it_is(): void
    {
        $this->travelTo('2026-12-28 09:05:00');

        $sheet = $this->opened(new SubscriberListExport(['subscription' => collect()]));

        $this->assertStringContainsString('Made on 28 December 2026, 09:05', $this->shownIn(sheet: $sheet, cell: 'A1'));
        $this->assertSame('A1:C1', $sheet->getCell('A1')->getMergeRange());
        $this->assertStringEndsWith(': 0', $this->shownIn(sheet: $sheet, cell: 'C2'));
        $this->assertSame(mb_strtolower(translate('no_data_found')), mb_strtolower($this->shownIn(sheet: $sheet, cell: 'A5')));
    }

    public function test_the_sheet_of_an_arabic_reader_begins_at_the_right_and_names_its_months_in_arabic(): void
    {
        app()->setLocale('ar');
        session(['local' => 'sa', 'direction' => 'rtl']);

        $sheet = $this->dressed(rows: [['SAR 3.00', '05 Dec, 2026', 'a', 'b', 'c']]);

        $this->assertTrue($sheet->getRightToLeft());
        $this->assertSame('[$-C01]d mmmm yyyy', $sheet->getStyle('B4')->getNumberFormat()->getFormatCode());
        $this->assertSame(3, $sheet->getCell('A4')->getValue());
    }

    /** @param list<list<string>> $rows */
    private function dressed(array $rows): Worksheet
    {
        $sheet = (new Spreadsheet())->getActiveSheet();

        foreach ([['A list'], ['Filter', '', 'Period: all'], ['One', 'Two', 'Three', 'Four', 'Five'], ...$rows] as $row => $cells) {
            foreach ($cells as $column => $text) {
                $sheet->setCellValueExplicit([$column + 1, $row + 1], $text, DataType::TYPE_STRING);
            }
        }

        (new SheetDress(sheet: $sheet))->wear();

        return $sheet;
    }
}
