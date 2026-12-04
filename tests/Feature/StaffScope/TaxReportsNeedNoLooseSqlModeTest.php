<?php

namespace Tests\Feature\StaffScope;

use App\Models\OrderTransaction;
use App\Models\Seller;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\TaxModule\app\Http\Controllers\Admin\Reports\VendorTaxReportController as AdminTaxReport;
use Modules\TaxModule\app\Models\SystemTaxSetup;
use Modules\TaxModule\app\Http\Controllers\Api\v3\VendorTaxReportController as SellerApiTaxReport;
use Tests\Support\BuildsStaffReportWorld;
use Tests\Support\BuildsTaxModuleWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The two tax report endpoints that asked the SERVER to stop enforcing `ONLY_FULL_GROUP_BY`, driven with the request gone.
 *
 * Both constructors ran, at REQUEST time, `SET sql_mode=(SELECT REPLACE(@@sql_mode,'ONLY_FULL_GROUP_BY',''))`. That is worse than the
 * thirty-three `'%D'` report groupings repaired on 2026-12-04, which merely survived because `config/database.php` sets `'strict' => false`:
 * these two removed the protection for their own session on every request, so a correctly configured server would not have caught them
 * either, and one of them is the SELLER-facing API v3 (`GET get-vat-tax-report-list`). `NoDirectSqlOutsideMigrationsTest` listed both as
 * "DEFECT, recorded not accepted" rather than letting its guard pass them quietly.
 *
 * **MEASURED, 2026-12-04, and the answer is that neither endpoint ever needed it.** Every `groupBy` in `Modules/TaxModule` but one is a
 * COLLECTION `groupBy` -- `$orderTransactions->groupBy('shop_id')`, `->groupBy('tax_on')`, `->groupBy('tax_name')` -- which happens in PHP
 * after the rows are fetched and cannot raise a database error at all. The one SQL grouping in the module,
 * `OrderTaxRowsReconciler::recordedTaxOf()`, groups by `order_id` and selects `order_id, SUM(tax_amount)`, which is exactly what
 * `ONLY_FULL_GROUP_BY` asks for. The only aggregate in either controller, `getVendortaxData()`'s
 * `COUNT(*), SUM(order_amount), SUM(total_tax_amount)`, has NO `GROUP BY` and selects nothing else, which a strict server accepts as one
 * group. So the statement protected nothing and both are deleted.
 *
 * This file is the proof that deleting them changed no answer: it drives the real query of each endpoint, with rows, and asserts the
 * figures. Under `DB_STRICT_TESTS=1` on MariaDB it is also the proof that nothing in these paths needs the mode relaxed -- which is the
 * claim the deletion rests on, and the reason this file lives in `tests/Feature/StaffScope`, a directory the strict-mode MariaDB job runs.
 *
 * **One thing the deletion fixes beyond the mode.** The seller API's statement carried NO driver guard, so `DB::statement('SET sql_mode=…')`
 * ran on SQLite too and threw there: that endpoint could not be driven in the default test connection at all. The admin one had the guard
 * added later. With both gone, the first case below runs on every engine.
 *
 * Saudi behaviour is untouched: no tax figure, rate, grouping or route changes here, only the session setting the two constructors sent.
 */
class TaxReportsNeedNoLooseSqlModeTest extends TestCase
{
    use BuildsStaffReportWorld;
    use BuildsTaxModuleWorld;
    use RestoresLanguageFiles;

    private const SHOP = 7;
    private const VENDOR = 31;

    private SystemTaxSetup $setup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffReportTables();
        $this->createTaxModuleTables();
        $this->createTaxRateTable();
        $this->seedTheTaxRates();
        $this->setup = $this->openTheTaxSetup();
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedBigInteger('shop_id')->nullable();
        });

        $this->aVendorWithAShop();
        $this->aDeliveredSaleOf(order: 101, amount: 100, tax: 5, taxes: [self::VAT => 3, self::MUNICIPALITY_FEE => 2]);
        $this->aDeliveredSaleOf(order: 102, amount: 200, tax: 10, taxes: [self::VAT => 10]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** The admin screen's query, which is the one the removed statement was attached to by the constructor. */
    public function test_the_admin_vendor_tax_report_answers_its_own_query_with_the_session_left_alone(): void
    {
        $transactions = app(AdminTaxReport::class)->getVendorWiseTaxes(request: new Request(['shop_id' => self::SHOP, 'dates' => null]));

        $this->assertSame([101, 102], $transactions->pluck('order_id')->sort()->values()->all());
        $this->assertSame(15.0, (float) $transactions->sum('tax'), 'both sales, their tax summed as the screen sums it');
        $this->assertSame(
            ['Municipality fee' => 2.0, 'VAT' => 13.0],
            $transactions->pluck('orderTaxes')->flatten()->groupBy('tax_name')
                ->map(static fn ($rows): float => (float) $rows->sum('tax_amount'))->sortKeys()->all(),
            'the per-tax figures the screen groups in PHP, which is why no SQL grouping was ever involved',
        );
    }

    /** The raw sum the same controller makes outside the model, which is the only aggregate either endpoint sends. */
    public function test_the_raw_sum_of_the_shop_is_one_group_and_names_nothing_it_did_not_aggregate(): void
    {
        $data = (new \ReflectionClass(AdminTaxReport::class))->getMethod('getVendortaxData');
        $data->setAccessible(true);

        $summary = $data->invoke(app(AdminTaxReport::class), self::SHOP, null, null)['summary'];

        $this->assertSame([2, 300.0, 15.0], [
            (int) $summary->total_orders,
            (float) $summary->total_order_amount,
            (float) $summary->total_tax,
        ]);
    }

    /** The seller API, whose statement had no driver guard at all, so this endpoint could not be driven on SQLite before. */
    public function test_the_seller_api_vat_report_answers_json_with_the_session_left_alone(): void
    {
        $request = new Request(['limit' => 10, 'offset' => 1]);
        $request['seller'] = Seller::findOrFail(self::VENDOR);

        $answer = json_decode(app(SellerApiTaxReport::class)->vendorWiseTaxes($request)->getContent(), true);

        $this->assertSame([2, 300.0, 15.0], [
            (int) $answer['total_orders'],
            (float) $answer['total_order_amount'],
            (float) $answer['total_tax'],
        ]);
        $this->assertSame(
            // MEASURED: `ucwords('VAT')` is 'VAT' and not 'Vat' -- the API titles each tax name with ucwords, which upper-cases first
            // letters and lowers nothing, so a rate already in capitals reaches the seller's screen in capitals.
            [['name' => 'Municipality Fee', 'total' => 2.0], ['name' => 'VAT', 'total' => 13.0]],
            collect($answer['type_wise_taxes_list'])->pluck('data')->flatten(1)
                ->map(static fn (array $row): array => ['name' => $row['name'], 'total' => (float) $row['total_amount']])
                ->sortBy('name')->values()->all(),
            'the per-tax rows of the API answer, grouped in PHP from the rows the query returned',
        );
    }

    /** The register: neither file may ask the server to stop enforcing the rule again, and no third one may start. */
    public function test_no_controller_asks_the_server_to_stop_enforcing_full_group_by(): void
    {
        $found = [];

        foreach ([AdminTaxReport::class, SellerApiTaxReport::class] as $controller) {
            $source = (string) file_get_contents((string) (new \ReflectionClass($controller))->getFileName());

            if (str_contains($source, 'sql_mode')) {
                $found[] = $controller;
            }
        }

        $this->assertSame(
            [],
            $found,
            'an endpoint that strips ONLY_FULL_GROUP_BY from its own session would not be made correct by hardening the connection, which '
            . 'is why these two were the last thing standing between the report controllers and that decision. Both queries were measured '
            . 'to need nothing of the kind by the cases above; a new one has to be measured the same way, not permitted here.',
        );
    }

    /**
     * The `taxes` table the `orderTaxes.tax` eager load reads, in the shape {@see BuildsTaxModuleWorld::seedTheTaxRates} writes.
     *
     * That trait's own comment says `taxes` "comes with the order pipeline tables", and the staff report world does not build it, so the
     * one table is made here and then seeded by the trait rather than seeded with rates invented for this file.
     */
    private function createTaxRateTable(): void
    {
        Schema::dropIfExists('taxes');
        Schema::create('taxes', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->double('tax_rate', 23, 8)->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(true);
            $table->timestamps();
        });
    }

    private function aVendorWithAShop(): void
    {
        DB::table('sellers')->updateOrInsert(['id' => self::VENDOR], ['f_name' => 'A', 'l_name' => 'Vendor', 'status' => 'approved']);
        DB::table('shops')->updateOrInsert(['id' => self::SHOP], ['seller_id' => self::VENDOR, 'author_type' => 'vendor', 'name' => 'The Shop']);
    }

    /**
     * One delivered sale of that shop, its disbursed transaction, and the tax rows the order recorded.
     *
     * @param  array<int, float>  $taxes  the amount recorded against each rate of {@see BuildsTaxModuleWorld::seedTheTaxRates}
     */
    private function aDeliveredSaleOf(int $order, float $amount, float $tax, array $taxes): void
    {
        $this->insertStaffOrder(id: $order, products: [], extra: [
            'order_status' => 'delivered',
            'order_type' => 'default_type',
            'order_amount' => $amount,
            'total_tax_amount' => $tax,
            'seller_id' => self::VENDOR,
            'seller_is' => 'seller',
        ]);
        DB::table('orders')->where('id', $order)->update(['shop_id' => self::SHOP]);

        $this->insertStaffOrderTransaction(id: $order, orderId: $order, extra: [
            'seller_id' => self::VENDOR,
            'seller_is' => 'seller',
            'shop_id' => self::SHOP,
            'status' => 'disburse',
            'order_amount' => $amount,
            'tax' => $tax,
        ]);

        foreach ($taxes as $rate => $amountOfTax) {
            $rateRow = DB::table('taxes')->where('id', $rate)->first();

            DB::table('order_taxes')->insert([
                'order_id' => $order,
                'order_type' => 'order',
                'tax_id' => $rate,
                'tax_name' => $rateRow->name,
                'tax_amount' => $amountOfTax,
                'tax_rate' => $rateRow->tax_rate,
                'tax_on' => 'basic',
                'tax_type' => 'percent',
                'tax_for' => 'tax_for_orders',
                'system_tax_setup_id' => $this->setup->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
