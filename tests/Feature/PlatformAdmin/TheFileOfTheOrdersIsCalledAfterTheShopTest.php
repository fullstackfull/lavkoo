<?php

namespace Tests\Feature\PlatformAdmin;

use App\Services\PlatformAdmin\PlatformOrderExport;
use App\Services\PlatformAdmin\PlatformWindow;
use App\Services\Settings\NameOfTheShop;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBusinessPages;
use Tests\TestCase;

/** The file of the orders an owner takes from the control app was called after the platform in every shop (DEF-PORT-222). */
class TheFileOfTheOrdersIsCalledAfterTheShopTest extends TestCase
{
    use BuildsBusinessPages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBusinessPageTables();
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function names(): array
    {
        return [
            'in Latin letters' => ['SY Cosmetics', 'sy-cosmetics-orders-'],
            'in Latin letters with an accent' => ['Beauté & Co.', 'beaute-co-orders-'],
            'in both' => ['صيدلية الكويت Pharmacy KW', 'pharmacy-kw-orders-'],
            'in Arabic alone' => ['صيدلية الكويت', 'orders-'],
        ];
    }

    #[DataProvider('names')]
    public function test_the_file_begins_with_the_name_the_shop_wrote_in_its_panel(string $shop, string $beginning): void
    {
        $this->theShopIsCalled($shop);

        $file = app(PlatformOrderExport::class)->fileName(market: 'IQ', window: PlatformWindow::resolve(from: '2026-10-19', to: '2026-11-17', defaultDays: 30, maxDays: 90));

        $this->assertSame("{$beginning}iq-2026-10-19-to-2026-11-17.csv", $file);
    }

    public function test_a_shop_without_a_name_in_its_panel_goes_by_that_of_its_installation(): void
    {
        config(['app.name' => 'IRQ Cosmetics']);
        $this->theShopIsCalled('');
        $this->assertSame('IRQ Cosmetics', NameOfTheShop::said());

        config(['app.name' => 'Laravel']);
        $this->assertNotContains(NameOfTheShop::said(), ['', 'Laravel']);
    }

    private function theShopIsCalled(string $name): void
    {
        cache()->flush();
        DB::table('business_settings')->updateOrInsert(['type' => 'company_name'], ['value' => $name]);
    }
}
