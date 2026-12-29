<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/**
 * A sheet holds a day and the program that opens it names the month. A CSV holds the name itself, and its writer knows only the English ones: under an Arabic head that ran from
 * "4 ديسمبر 2026" every row said "8 December 2026".
 */
class ADayInACsvIsSaidInTheLanguageOfItsReaderTest extends TestCase
{
    use BuildsTaxReportWorld;

    /** The column and the row of the first order below the head of the file. */
    private const DAY_OF_THE_FIRST_ORDER = 'C6';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTaxReportWorld();
        $this->sellInRiyals();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function whoAsks(): array
    {
        return ['the seller' => ['asTheVendor', 'get-vat-report-export?'], 'the platform' => ['asTheAdmin', 'vendor-tax-export?shop_id=7&']];
    }

    #[DataProvider('whoAsks')]
    public function test_an_arabic_file_names_the_month_in_arabic(string $as, string $address): void
    {
        $this->read(language: 'sa', locale: 'ar', direction: 'rtl');

        $this->assertSame($this->dayOfTheOrder(), $this->cellsOf($this->{$as}($address . 'export_type=csv'))[self::DAY_OF_THE_FIRST_ORDER]);
        $this->assertMatchesRegularExpression('/^\d+ \p{Arabic}+(?: \p{Arabic}+)? 2026$/u', $this->dayOfTheOrder());
    }

    public function test_an_english_file_says_what_it_said(): void
    {
        $this->read(language: 'en', locale: 'en', direction: 'ltr');

        $this->assertSame('8 Dec 2026', $this->cellsOf($this->asTheVendor('get-vat-report-export?export_type=csv'))[self::DAY_OF_THE_FIRST_ORDER]);
    }

    public function test_in_a_sheet_the_day_stays_one_that_can_be_sorted(): void
    {
        $this->read(language: 'sa', locale: 'ar', direction: 'rtl');

        $sheet = $this->sheet(download: $this->asTheVendor('get-vat-report-export?export_type=excel'));

        $this->assertIsNumeric($sheet->getCell(self::DAY_OF_THE_FIRST_ORDER)->getValue());
    }

    private function read(string $language, string $locale, string $direction): void
    {
        session(['local' => $language, 'direction' => $direction]);
        app()->setLocale($locale);
    }

    private function dayOfTheOrder(): string
    {
        return dateForItsReaders(date: DB::table('orders')->where('id', 102)->value('created_at'), format: 'j F Y');
    }

    private function sheet(TestResponse $download): Worksheet
    {
        return IOFactory::load($download->assertOk()->baseResponse->getFile()->getPathname())->getActiveSheet();
    }
}
