<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/** The file was called by the name of the shop with an English ending glued to it, "دار العروسs TaxExport.xlsx", and a name with a slash in it gave an error page instead of a file. */
final class ATaxFileOfASellerIsNamedByItsShopAndItsDaysTest extends TestCase
{
    use BuildsTaxReportWorld;

    private const THE_PERIOD = '&dates=12%2F01%2F2026+-+12%2F09%2F2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTaxReportWorld();
        $this->sellInRiyals();
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> who asks, for what, and the number the file carries */
    public static function files(): array
    {
        return [
            'the seller' => ['asTheVendor', 'get-vat-report-export?', '7'],
            'the platform, of one seller' => ['asTheAdmin', 'vendor-tax-export?shop_id=7&', '7'],
            'the platform, of all sellers' => ['asTheAdmin', 'vendor-tax-export?shop_id=all&', 'all'],
        ];
    }

    #[DataProvider('files')]
    public function test_a_file_carries_the_number_of_the_shop_and_the_days_it_covers(string $whoAsks, string $address, string $number): void
    {
        foreach (['ركن العطور', 'Oud / Musk'] as $name) {
            DB::table('shops')->where('id', self::SHOP)->update(['name' => $name]);

            foreach (['excel' => 'xlsx', 'csv' => 'csv'] as $type => $ending) {
                $download = $this->{$whoAsks}($address . 'export_type=' . $type . self::THE_PERIOD)->assertOk();

                $this->assertSame("Vendor-Tax-Report-$number-2026-12-01-to-2026-12-09.$ending", $this->nameOf(download: $download), $name);
            }
        }
    }

    private function nameOf(TestResponse $download): string
    {
        return trim(str_replace('attachment; filename=', '', (string) $download->headers->get('content-disposition')), '"');
    }
}
