<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\Support\ReadsAFileAsExcelDoes;
use Tests\TestCase;

/** The CSV of a tax report had no mark at its head, so Excel read an Arabic one in the code page of the computer and showed signs nobody can read. */
class ATaxFileOpensInExcelInTheLettersItWasWrittenInTest extends TestCase
{
    use BuildsTaxReportWorld;
    use ReadsAFileAsExcelDoes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTaxReportWorld();
        $this->sellInRiyals();
        DB::table('shops')->where('id', self::SHOP)->update(['name' => 'ركن العطور']);
        session(['local' => 'sa', 'direction' => 'rtl']);
        app()->setLocale('sa');
    }

    /** @return array<string, array{0: string, 1: string}> who asks and for what */
    public static function files(): array
    {
        return [
            'the taxes of a seller, in his own panel' => ['seller', 'get-vat-report-export?export_type=csv'],
            'the taxes of a seller, in the panel of the platform' => ['staff', 'vendor-tax-export?shop_id=7&export_type=csv'],
            'the taxes of all sellers' => ['staff', 'vendor-wise-taxes-export?export_type=csv'],
            'the taxes of the platform' => ['staff', 'admin-tax-report-export?' . self::EVERY_SOURCE . '&export_type=csv'],
            'the orders behind an income of the platform' => ['staff', 'tax-details-report-export?source=admin_commission&' . self::EVERY_SOURCE . '&export_type=csv'],
        ];
    }

    #[DataProvider('files')]
    public function test_the_arabic_of_a_tax_file_is_read_as_arabic(string $whoAsks, string $address): void
    {
        $file = $whoAsks === 'staff' ? $this->asTheAdmin($address) : $this->asTheVendor($address);

        $read = $this->asExcelReads(file: $this->bytesOf($file));

        $this->assertMatchesRegularExpression('/\p{Arabic}{3}/u', $read);
        $this->assertStringNotContainsString('Ø', $read);
    }

    public function test_the_name_of_a_shop_stands_in_its_file_as_it_is_written(): void
    {
        $this->assertStringContainsString('ركن العطور', $this->asExcelReads(file: $this->bytesOf($this->asTheVendor('get-vat-report-export?export_type=csv'))));
    }

    public function test_the_mark_is_no_letter_of_the_first_cell(): void
    {
        $cells = $this->cellsOf($this->asTheVendor('get-vat-report-export?export_type=csv'));

        $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $cells['A1']);
    }

    private function bytesOf(TestResponse $download): string
    {
        $download->assertOk();

        return (string) file_get_contents($download->baseResponse->getFile()->getPathname());
    }
}
