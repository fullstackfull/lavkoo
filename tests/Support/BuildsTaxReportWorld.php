<?php

namespace Tests\Support;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\Localization;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\Seller;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * The delivered sales the tax reports of `Modules/TaxModule` are made of: two vendors' shops and the in-house one, each selling in the
 * platform's own money and in dinars, with the transaction a settlement leaves and the tax rows a checkout files.
 *
 * It is a world, not a measurement. The amounts have more decimals than either currency prints, on purpose: a tax row is stored as it was
 * worked out ({@see \App\Utils\OrderManager::getAddOrderTaxDetails()} rounds nothing), and a report whose parts are printed apart from
 * their total shows it only when there is something left over to lose.
 *
 * The currency columns come from the two REAL migrations, so a test may leave them out to be a database that has not run them.
 */
trait BuildsTaxReportWorld
{
    use BuildsStaffReportWorld;
    use BuildsTaxModuleWorld;

    protected const IN_HOUSE_SHOP = 1;

    protected const SHOP = 7;

    protected const VENDOR = 31;

    protected const OTHER_SHOP = 8;

    protected const OTHER_VENDOR = 32;

    protected const VENDOR_TOKEN = 'vendor-31-token-that-is-longer-than-thirty-characters';

    /** The query of the platform's own report: the whole fiscal year, both rates on every income. */
    protected const EVERY_SOURCE = 'date_range_type=this_fiscal_year&calculate_tax_on=all_source&tax_rate[]=1&tax_rate[]=2';

    /** The same with rates of its own for each income: the fee alone on a delivery charge, both on a commission. */
    protected const EACH_SOURCE = 'date_range_type=this_fiscal_year&calculate_tax_on=individual_source'
        . '&tax_on_delivery_charge_commission[]=2&tax_on_order_commission[]=1&tax_on_order_commission[]=2';

    /** An amount as these worlds print it: riyals to two places, dinars to three, and the sign after it. */
    private const AMOUNT = '-?[\d,]+\.\d+(?:SR|KD|\$)';

    private int $taxSetupId;

    /** @return array<string, array{0: string}> the two answers to how a figure over many orders is printed */
    public static function readings(): array
    {
        return [
            'on the default reading' => [HowATotalOverManyCurrenciesIsPrinted::AS_TODAY],
            'on a block per currency' => [HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY],
        ];
    }

    protected function buildTaxReportWorld(bool $ordersRecordTheirCurrency = true): void
    {
        Http::preventStrayRequests();
        $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));

        $this->buildStaffReportTables();
        $this->createTaxModuleTables();
        Schema::dropIfExists('taxes');
        TaxesTable::createOnceAndWiden();
        $this->seedTheTaxRates();
        $this->taxSetupId = (int) $this->openTheTaxSetup()->id;

        Schema::table('orders', fn (Blueprint $table) => $table->unsignedBigInteger('shop_id')->nullable());
        Schema::table('sellers', fn (Blueprint $table) => $table->text('auth_token')->nullable());
        Schema::table('shops', fn (Blueprint $table) => $table->string('contact')->nullable());

        if ($ordersRecordTheirCurrency) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
            (require database_path('migrations/2026_11_27_100000_add_order_currency_to_order_money_rows.php'))->up();
        }

        $this->openTheThreeShops();
        $this->runAMultiCurrencyPlatform();
        $this->renderThePagesWithoutTheirShell();
        $this->primeTaxSystemCache();
    }

    /** The Saudi platform as it stands: riyals by default, amounts held in dollars and multiplied by today's rate wherever one is printed. */
    protected function runAMultiCurrencyPlatform(): void
    {
        DB::table('currencies')->delete();
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'Saudi riyal', 'symbol' => 'SR', 'code' => 'SAR', 'exchange_rate' => 3.75, 'status' => 1],
            ['id' => 2, 'name' => 'Kuwaiti dinar', 'symbol' => 'KD', 'code' => 'KWD', 'exchange_rate' => 0.307, 'status' => 1],
            ['id' => 3, 'name' => 'US dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1],
        ]);
        $this->set([
            'currency_model' => 'multi_currency', 'system_default_currency' => '1',
            'decimal_point_settings' => '2', 'currency_symbol_position' => 'right',
        ]);
    }

    /** The same platform on the single-currency model, where a stored amount is the riyal amount itself and a new Saudi order records SAR. */
    protected function runASingleCurrencyPlatform(): void
    {
        $this->set(['currency_model' => 'single_currency']);
    }

    protected function printEachTotal(string $reading): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => $reading]);
    }

    /** @param array<string, string> $settings */
    protected function set(array $settings): void
    {
        foreach ($settings as $type => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        }
        $this->primeTaxSystemCache();
    }

    private function openTheThreeShops(): void
    {
        DB::table('sellers')->insert([
            ['id' => self::VENDOR, 'f_name' => 'Nora', 'phone' => '500000031', 'status' => 'approved', 'auth_token' => self::VENDOR_TOKEN],
            ['id' => self::OTHER_VENDOR, 'f_name' => 'Fahad', 'phone' => '500000032', 'status' => 'approved', 'auth_token' => null],
        ]);
        DB::table('shops')->insert([
            ['id' => self::IN_HOUSE_SHOP, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'In-house'],
            ['id' => self::SHOP, 'seller_id' => self::VENDOR, 'author_type' => 'vendor', 'name' => 'Olaya'],
            ['id' => self::OTHER_SHOP, 'seller_id' => self::OTHER_VENDOR, 'author_type' => 'vendor', 'name' => 'Salmiya'],
        ]);
    }

    private function renderThePagesWithoutTheirShell(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutMiddleware([
            ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class, Localization::class, DetectMobile::class,
            ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
    }

    /**
     * One delivered sale, the transaction its settlement left and the tax rows its checkout filed.
     *
     * The later order is the later sale, so the lists come back in one order on every engine.
     *
     * @param array{0: float, 1: float, 2: float, 3: float} $money the order's amount, the platform's commission, the delivery charge, the tax
     * @param array<string, array<int, float>> $taxes what each rate came to, under what it was charged on
     * @param string|null $in the currency the order records, at a rate of one because its amounts ARE in it, or none
     * @param bool $theTransactionRecordsIt off for a transaction older than its currency columns, whose order alone says what it was sold in
     * @param array<string, mixed> $extra other columns of the order
     */
    protected function sell(
        int $order,
        int $shop,
        array $money,
        array $taxes = [],
        ?string $in = null,
        bool $theTransactionRecordsIt = true,
        array $extra = [],
    ): void {
        $vendor = [self::SHOP => self::VENDOR, self::OTHER_SHOP => self::OTHER_VENDOR][$shop] ?? null;
        $whose = ['seller_is' => $vendor === null ? 'admin' : 'seller', 'seller_id' => $vendor ?? 1, 'shop_id' => $shop];
        $deliveredAt = ['created_at' => now()->subDays(2)->addMinutes($order), 'updated_at' => now()->subDay()->addMinutes($order)];
        $soldIn = $in === null ? [] : ['currency_code' => $in, 'currency_rate' => 1];

        $this->insertStaffOrder(id: $order, products: [], extra: $extra + $whose + $deliveredAt + $soldIn + [
            'order_status' => 'delivered', 'payment_status' => 'paid', 'order_amount' => $money[0], 'admin_commission' => $money[1],
            'shipping_cost' => $money[2], 'total_tax_amount' => $money[3], 'shipping_responsibility' => 'inhouse_shipping',
        ]);
        $this->insertStaffOrderTransaction(id: $order, orderId: $order, extra: $whose + $deliveredAt + ($theTransactionRecordsIt ? $soldIn : []) + [
            'order_amount' => $money[0], 'admin_commission' => $money[1], 'delivery_charge' => $money[2], 'tax' => $money[3],
            'status' => 'disburse', 'delivered_by' => 'admin', 'transaction_id' => (string) (9000 + $order),
        ]);

        foreach ($taxes as $chargedOn => $amounts) {
            foreach ($amounts as $rate => $amount) {
                $this->fileTheTax(order: $order, rate: $rate, chargedOn: $chargedOn, amount: $amount);
            }
        }
    }

    /**
     * Six sales of the platform's own money. The vendor's shop sold three, the last of them at its counter; the other vendor's two are one that
     * filed no tax rows and one that did; and the in-house shop's one owes the platform no commission.
     *
     * @param string|null $recorded the currency they record: none on a platform that converts, its own on a platform of one currency
     */
    protected function sellInRiyals(?string $recorded = null): void
    {
        $this->sell(order: 101, shop: self::SHOP, money: [115.3333, 10.0125, 5.4321, 15.0434], in: $recorded,
            taxes: ['basic' => [self::VAT => 11.2825, self::MUNICIPALITY_FEE => 3.7609]]);
        $this->sell(order: 102, shop: self::SHOP, money: [57.777, 4.4445, 3.3333, 8.0505], in: $recorded,
            taxes: ['basic' => [self::VAT => 7.0505], 'tax_on_delivery_charge' => [self::VAT => 1.0]]);
        $this->sell(order: 103, shop: self::IN_HOUSE_SHOP, money: [33.4567, 0, 2.2222, 4.3639], in: $recorded,
            taxes: ['basic' => [self::VAT => 4.3639]]);
        $this->sell(order: 104, shop: self::SHOP, money: [20.1111, 1.2345, 0, 2.6232], in: $recorded,
            taxes: ['basic' => [self::VAT => 2.6232]], extra: ['order_type' => 'POS']);
        $this->sell(order: 105, shop: self::OTHER_SHOP, money: [77.7777, 7.7777, 1.1111, 9.9999], in: $recorded);
        $this->sell(order: 106, shop: self::OTHER_SHOP, money: [12.3456, 1.2345, 1.1111, 1.6104], in: $recorded,
            taxes: ['basic' => [self::MUNICIPALITY_FEE => 1.6104]]);
    }

    /** One Kuwaiti sale of each shop. The other vendor's was settled before a transaction recorded a currency, so its order alone names one. */
    protected function sellInDinars(): void
    {
        $this->sell(order: 201, shop: self::SHOP, money: [12.6196, 1.0645, 1.2505, 1.646], in: 'KWD',
            taxes: ['basic' => [self::VAT => 1.2345, self::MUNICIPALITY_FEE => 0.4115]]);
        $this->sell(order: 202, shop: self::OTHER_SHOP, money: [30.4567, 3.0459, 0.7505, 3.9725], in: 'KWD',
            taxes: ['basic' => [self::VAT => 3.9725]], theTransactionRecordsIt: false);
        $this->sell(order: 203, shop: self::IN_HOUSE_SHOP, money: [9.8765, 0.5555, 0.4445, 1.2882], in: 'KWD',
            taxes: ['basic' => [self::VAT => 1.2882]]);
    }

    private function fileTheTax(int $order, int $rate, string $chargedOn, float $amount): void
    {
        $tax = DB::table('taxes')->where('id', $rate)->first();

        DB::table('order_taxes')->insert([
            'order_id' => $order, 'order_type' => 'order', 'tax_id' => $rate, 'tax_name' => $tax->name, 'tax_rate' => $tax->tax_rate,
            'tax_amount' => $amount, 'tax_on' => $chargedOn, 'tax_type' => 'order_wise', 'tax_for' => 'tax_for_orders', 'tax_payer' => 'vendor',
            'system_tax_setup_id' => $this->taxSetupId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function asTheAdmin(string $uri): TestResponse
    {
        return $this->signInAsStaff(adminId: 1)->get('/admin/report/' . $uri);
    }

    protected function asTheVendor(string $uri): TestResponse
    {
        return $this->actingAs(Seller::query()->findOrFail(self::VENDOR), 'seller')->get('/vendor/report/' . $uri);
    }

    protected function asTheVendorsApp(string $query = 'limit=10&offset=1'): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . self::VENDOR_TOKEN, 'Accept' => 'application/json'])
            ->getJson('/api/v3/seller/get-vat-tax-report-list?' . $query);
    }

    /**
     * Every amount a page prints, in the order a reader meets them. The amounts of one figure that is printed once per currency are one entry.
     *
     * @return list<string>
     */
    protected function amountsOn(TestResponse $response): array
    {
        $response->assertOk();

        return $this->amountsIn(html_entity_decode(strip_tags(str_replace('<br>', ' + ', $response->getContent()))));
    }

    /** The panels write 1.000 KD with a space that never breaks, and a sheet makes a common one of it; what these tests are about is the amount. */
    private static function together(string $text): string
    {
        return (string) preg_replace('~(?<=\d)[\x{00A0} ](?=SR|KD|\$)~u', '', $text);
    }

    /** @return list<string> */
    protected function amountsIn(string $text): array
    {
        preg_match_all('~' . self::AMOUNT . '(?: \+ ' . self::AMOUNT . ')*~', self::together($text), $found);

        return $found[0];
    }

    /**
     * The cells of the workbook a route answered with, read back from the file itself.
     *
     * @return array<string, string> coordinate => what it prints, the empty ones left out
     */
    protected function cellsOf(TestResponse $response): array
    {
        $sheet = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        $cells = [];

        foreach ($sheet->getCoordinates(sorted: true) as $coordinate) {
            $value = trim(self::together((string) $sheet->getCell($coordinate)->getValue()));
            if ($value !== '') {
                $cells[$coordinate] = $value;
            }
        }

        return $cells;
    }
}
