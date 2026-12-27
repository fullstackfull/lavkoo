<?php

namespace Tests\Feature\SellerV3;

use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Marketplace\SellerMarketTotals;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTaxReportWorld;
use Tests\TestCase;

/**
 * The VAT report the seller's app reads, `GET /api/v3/seller/get-vat-tax-report-list` (D1-06, §3.7).
 *
 * The released build has one number for the tax of the window, one for the sales of it and one for each tax, and no field that says what
 * money they are in. All three added dinars to riyals. Those keys keep their names and types, and what tells the currencies apart stands
 * beside them.
 *
 *  - Each order is answered ITS tax, and one that names its currency is answered that name beside it. No setting decides that, as none does
 *    on the panels.
 *  - The totals follow {@see HowATotalOverManyCurrenciesIsPrinted}: the numbers of before on its default, and on a block per currency a row
 *    for each currency, with the platform's own money alone in the keys the released build reads.
 */
class TheVatReportKeepsEachCurrencyApartTest extends TestCase
{
    use BuildsTaxReportWorld;

    /** Every key the released build looks for, in the order it is answered. */
    private const KEYS_OF_BEFORE = [
        'total_tax', 'total_orders', 'total_order_amount', 'total_size', 'limit', 'offset', 'type_wise_taxes_list', 'order_transactions',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildTaxReportWorld();
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::AS_TODAY]);
    }

    /**
     * A Saudi seller's answer of today, whole: the keys and the totals. What moved is the tax beside each order, which is
     * that order's own.
     */
    public function test_an_answer_about_riyals_is_the_one_it_was(): void
    {
        $this->sellInRiyals();
        DB::enableQueryLog();

        $answer = $this->asTheVendorsApp()->assertOk()->json();

        $reads = array_filter(DB::getQueryLog(), static fn (array $sent): bool => str_contains($sent['query'], 'order_transactions'));
        $this->assertCount(1, $reads, 'the window is read once');
        $this->assertSame(self::KEYS_OF_BEFORE, array_keys($answer));
        $this->assertTotals(tax: 23.0939, orderAmount: 173.1103, taxes: [
            'Order Tax' => ['VAT' => 18.333, 'Municipality Fee' => 3.7609], 'Tax On Delivery Charge' => ['VAT' => 1.0],
        ], answer: $answer);

        foreach ($answer['order_transactions'] as $row) {
            $this->assertSame(['total_vat_amount', 'all_vat_groups'], array_keys($row['vat_amount_formats']));
        }
        $this->assertSame(['8.0505', '15.0434'], $this->taxOfEachOrder($answer));
    }

    /** A Saudi platform of one currency records its riyals: the totals of before, and beside each order the money it names and its own tax. */
    #[DataProvider('readings')]
    public function test_an_answer_about_recorded_riyals_totals_what_it_did(string $reading): void
    {
        $this->runASingleCurrencyPlatform();
        $this->sellInRiyals(recorded: 'SAR');
        $this->printEachTotal($reading);

        $answer = $this->asTheVendorsApp()->assertOk()->json();

        $this->assertTotals(tax: 23.0939, orderAmount: 173.1103, taxes: [
            'Order Tax' => ['VAT' => 18.333, 'Municipality Fee' => 3.7609], 'Tax On Delivery Charge' => ['VAT' => 1.0],
        ], answer: $answer);
        $this->assertSame([['8.0505', 'SAR'], ['15.0434', 'SAR']], array_map(
            static fn (array $row): array => [$row['vat_amount_formats']['total_vat_amount'], $row['vat_amount_formats']['currency_code']],
            $answer['order_transactions'],
        ));
    }

    /**
     * The Kuwaiti order is answered its own tax, 1.646 dinars, and as text, because the released build reads this key into a string without converting it.
     */
    #[DataProvider('readings')]
    public function test_an_order_that_names_its_currency_is_answered_its_own_tax_in_it(string $reading): void
    {
        $this->sellInRiyals();
        $this->sellInDinars();
        $this->sell(order: 204, shop: self::SHOP, money: [7.6737, 0, 0, 1.0011], in: 'KWD', theTransactionRecordsIt: false);
        $this->printEachTotal($reading);

        $rows = array_column($this->asTheVendorsApp()->assertOk()->json('order_transactions'), 'vat_amount_formats', 'order_id');

        $this->assertSame([204, 201, 102, 101], array_keys($rows));
        $this->assertSame(['KWD', 'KWD'], [$rows[201]['currency_code'], $rows[204]['currency_code']]);
        $this->assertSame('1.646', $rows[201]['total_vat_amount']);
        $this->assertSame([1.2345, 0.4115], array_column($rows[201]['all_vat_groups'][0]['data'], 'tax_amount'));
        $this->assertSame('1.0011', $rows[204]['total_vat_amount'], 'the order names the currency and carries the tax where its rows do not');
        $this->assertArrayNotHasKey('currency_code', $rows[101], 'an order that records no currency was given one');
    }

    /**
     * A currency beside an amount says the amount is in it as it stands. A record the platform does not honour, at a rate other than one or in
     * a currency it no longer has, leaves the amount in the unit the platform stores: the panels print 56.25 riyals for this tax of 15, so a
     * 15 with SAR beside it would be a wrong amount. The row names no currency then, and is read as one that records none.
     */
    #[DataProvider('recordsThatAreNotHonoured')]
    public function test_a_row_names_no_currency_its_amounts_are_not_in(string $code, float $rate): void
    {
        $this->sell(order: 301, shop: self::SHOP, money: [100, 10, 5, 15], in: $code, taxes: ['basic' => [self::VAT => 15]]);
        foreach (['orders', 'order_transactions'] as $table) {
            DB::table($table)->update(['currency_rate' => $rate]);
        }
        $this->assertSame(['375.00SR', '56.25SR'], array_slice($this->amountsOn($this->asTheVendor('get-vat-report')), 0, 2));

        foreach (self::readings() as [$reading]) {
            $this->printEachTotal($reading);
            $answer = $this->asTheVendorsApp()->assertOk()->json();

            $this->assertSame(['total_vat_amount', 'all_vat_groups'], array_keys($answer['order_transactions'][0]['vat_amount_formats']), $reading);
            $this->assertSame(['15'], $this->taxOfEachOrder($answer), $reading);
        }
        $this->assertEquals([['currency_code' => 'SAR', 'total_orders' => 1, 'total_order_amount' => 375, 'total_tax' => 56.25]],
            $answer['totals_by_currency']);
    }

    /** @return array<string, array{0: string, 1: float}> */
    public static function recordsThatAreNotHonoured(): array
    {
        return ['riyals at a rate' => ['SAR', 3.75], 'a currency the platform does not have' => ['XYZ', 1.0]];
    }

    /** Dinars in the window change none of the totals until the setting is on, and add no key. */
    public function test_the_default_reading_keeps_the_numbers_of_before(): void
    {
        $this->sellInRiyals();
        $this->sellInDinars();

        $answer = $this->asTheVendorsApp()->assertOk()->json();

        $this->assertSame(self::KEYS_OF_BEFORE, array_keys($answer));
        $this->assertTotals(tax: 24.7399, orderAmount: 185.7299, taxes: [
            'Order Tax' => ['VAT' => 19.5675, 'Municipality Fee' => 4.1724], 'Tax On Delivery Charge' => ['VAT' => 1.0],
        ], answer: $answer);
        $this->assertArrayNotHasKey('total_amount_by_currency', $answer['type_wise_taxes_list'][0]['data'][0]);
        $this->assertSame(['1.646', '8.0505', '15.0434'], $this->taxOfEachOrder($answer), 'a seller is told his own orders\' tax, not the platform\'s');
    }

    /** With the setting on, the window is answered once for each currency, and no key of the released build adds one to another. */
    public function test_a_block_per_currency_answers_each_currency_beside_the_keys_of_before(): void
    {
        $this->sellInRiyals();
        $this->sellInDinars();
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $answer = $this->asTheVendorsApp()->assertOk()->json();

        $this->assertSame([...self::KEYS_OF_BEFORE, 'totals_by_currency', 'totals_refused_because'], array_keys($answer));
        $this->assertSame([
            ['currency_code' => 'KWD', 'total_orders' => 1, 'total_order_amount' => 12.619, 'total_tax' => 1.646],
            ['currency_code' => 'SAR', 'total_orders' => 2, 'total_order_amount' => 649.16, 'total_tax' => 86.6],
        ], $answer['totals_by_currency']);
        $this->assertSame(SellerMarketTotals::CURRENCIES_DIFFER, $answer['totals_refused_because']);
        $this->assertSame([
            [['currency_code' => 'KWD', 'total_amount' => 1.234], ['currency_code' => 'SAR', 'total_amount' => 68.74]],
            [['currency_code' => 'KWD', 'total_amount' => 0.411], ['currency_code' => 'SAR', 'total_amount' => 14.1]],
        ], array_column($answer['type_wise_taxes_list'][0]['data'], 'total_amount_by_currency'));

        $this->assertSame(3, $answer['total_orders'], 'orders are counted, whatever money each was sold in');
        $this->assertTotals(tax: 23.0939, orderAmount: 173.1103, taxes: [
            'Order Tax' => ['VAT' => 18.333, 'Municipality Fee' => 3.7609], 'Tax On Delivery Charge' => ['VAT' => 1.0],
        ], answer: $answer);
        $this->assertSame(['1.646', '8.0505', '15.0434'], $this->taxOfEachOrder($answer));
    }

    public function test_a_tax_of_the_same_name_is_answered_once_for_each_rate(): void
    {
        $this->sellInRiyals();
        $this->sellInDinars();
        DB::table('order_taxes')->where('order_id', 201)->where('tax_name', 'VAT')->update(['tax_rate' => 5]);
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $vat = array_filter($this->asTheVendorsApp()->assertOk()->json('type_wise_taxes_list')[0]['data'], fn (array $tax): bool => $tax['name'] === 'VAT');

        $this->assertEqualsCanonicalizing([[5.0, ['KWD']], [15.0, ['SAR']]], array_map(
            fn (array $tax): array => [(float) $tax['tax_rate'], array_values(array_unique(array_column(array_filter($tax['total_amount_by_currency'], fn (array $amount): bool => $amount['total_amount'] > 0), 'currency_code')))],
            array_values($vat),
        ));
    }

    /** A tax only the Kuwaiti orders were charged is no riyals at all. It is a number still: the released build formats it without asking. */
    public function test_a_tax_that_no_riyal_order_was_charged_is_zero_and_not_nothing(): void
    {
        $this->sellInRiyals();
        $this->sell(order: 201, shop: self::SHOP, money: [12.6196, 1.0645, 1.2505, 0.0625], in: 'KWD',
            taxes: ['tax_on_packaging' => [self::MUNICIPALITY_FEE => 0.0625]]);
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $onPackaging = $this->asTheVendorsApp()->assertOk()->json('type_wise_taxes_list')[2];

        $this->assertSame('Tax On Packaging', $onPackaging['name']);
        $this->assertSame(0, $onPackaging['data'][0]['total_amount']);
        $this->assertSame([['currency_code' => 'KWD', 'total_amount' => 0.062]], $onPackaging['data'][0]['total_amount_by_currency']);
    }

    /** A window in one currency is whole in the keys of before, whichever currency that is, and nothing is refused. */
    public function test_a_window_in_one_currency_is_not_split(): void
    {
        $this->sellInDinars();
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $answer = $this->asTheVendorsApp()->assertOk()->json();

        $this->assertTotals(tax: 1.646, orderAmount: 12.6196, taxes: [
            'Order Tax' => ['VAT' => 1.2345, 'Municipality Fee' => 0.4115],
        ], answer: $answer);
        $this->assertSame([['currency_code' => 'KWD', 'total_orders' => 1, 'total_order_amount' => 12.619, 'total_tax' => 1.646]],
            $answer['totals_by_currency']);
        $this->assertNull($answer['totals_refused_because']);
    }

    /** A window nobody bought anything in was sold in no currency: the keys of before say zero, and none is named beside them. */
    public function test_a_window_without_a_sale_names_no_currency(): void
    {
        $this->printEachTotal(HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY);

        $answer = $this->asTheVendorsApp()->assertOk()->json();

        $this->assertSame([0, 0, 0], [$answer['total_tax'], $answer['total_orders'], $answer['total_order_amount']]);
        $this->assertSame([[], null], [$answer['totals_by_currency'], $answer['totals_refused_because']]);
    }

    /** What `VatReportModel.fromJson` does with each key: a value it takes without converting has to be of the type it declares. */
    #[DataProvider('readings')]
    public function test_the_released_build_can_still_read_every_answer(string $reading): void
    {
        $this->printEachTotal($reading);
        $this->assertReleasedBuildReads($this->asTheVendorsApp()->assertOk()->json(), orders: 0);

        $this->sellInRiyals();
        $this->sellInDinars();
        $this->assertReleasedBuildReads($this->asTheVendorsApp()->assertOk()->json(), orders: 3);
    }

    /** @return list<string> the tax beside each order, the newest order first */
    private function taxOfEachOrder(array $answer): array
    {
        return array_column(array_column($answer['order_transactions'], 'vat_amount_formats'), 'total_vat_amount');
    }

    private function assertReleasedBuildReads(array $answer, int $orders): void
    {
        $this->assertSame(['10', '1'], [$answer['limit'], $answer['offset']], '`int.tryParse` takes a string and throws on a number');
        $this->assertSame([$orders, $orders], [$answer['total_orders'], $answer['total_size']]);
        $this->assertCount($orders, $answer['order_transactions']);
        $this->assertIsArray($answer['type_wise_taxes_list']);

        foreach (['total_tax', 'total_order_amount'] as $key) {
            $this->assertTrue(is_int($answer[$key]) || is_float($answer[$key]), $key . ' is not a number');
        }
        foreach (array_merge(...array_column($answer['type_wise_taxes_list'], 'data')) as $tax) {
            $this->assertIsString($tax['name']);
            $this->assertIsNumeric($tax['tax_rate']);
            $this->assertIsNumeric($tax['total_amount'], '`convertPrice(price!)` throws where a tax has no number');
        }
        foreach ($answer['order_transactions'] as $row) {
            $this->assertIsNumeric($row['order_amount']);
            $this->assertIsNumeric($row['tax']);
            $this->assertIsString($row['vat_amount_formats']['total_vat_amount'], 'a `String?` throws on a number');
            $this->assertIsArray($row['vat_amount_formats']['all_vat_groups']);
        }
    }

    /** @param array<string, array<string, float>> $taxes what each tax came to, under what it was charged on */
    private function assertTotals(float $tax, float $orderAmount, array $taxes, array $answer): void
    {
        $this->assertEqualsWithDelta($tax, $answer['total_tax'], 0.00001);
        $this->assertEqualsWithDelta($orderAmount, $answer['total_order_amount'], 0.00001);
        $this->assertEqualsWithDelta($taxes, array_map(
            static fn (array $chargedOn): array => array_column($chargedOn, 'total_amount', 'name'),
            array_column($answer['type_wise_taxes_list'], 'data', 'name'),
        ), 0.00001);
    }
}
