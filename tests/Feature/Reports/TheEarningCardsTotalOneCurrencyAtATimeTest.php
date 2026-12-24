<?php

namespace Tests\Feature\Reports;

use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Admin\Reports\WhatThePlatformEarnedInBlocks;
use Tests\TestCase;

/**
 * The four cards above the admin earning table total ONE currency, not all of them added together.
 *
 * The sixth surface of owner-register decision §3.7, and the one `axis-d:145` names as what keeps it open: the table beneath these
 * cards has been per-currency since the earning filter was split into one pass per currency, while the cards above it added every
 * pass together and printed the sum under the panel's own symbol. On a six-market platform that is riyals plus dinars under a symbol
 * that says otherwise -- and the page contradicted itself, because its own table said so line by line.
 *
 * What is under test is the half that can be wrong: WHICH passes are added, which are kept apart, and which keys are money at all.
 * `WhatThePlatformEarnedInBlocks` is that half with no database in it; the passes themselves are five date branches of SQL covered by
 * the report's own screen test.
 *
 * Pinned here:
 *   1. **The default does not move**: off the decision there is exactly ONE block whose currency is null, holding the sum the cards
 *      have always shown -- and a null currency makes `orderMoney()` fall through to `setCurrencySymbol(amount:
 *      usdToDefaultCurrency(...), currencyCode: getCurrencyCode())`, the expression those four cards held before.
 *   2. **On the decision each pass is its own block**, carrying its own currency and its own four figures.
 *   3. **The two COUNTS are not money**: products and shops come back the same from every pass, so the sum holds one pass's count
 *      rather than that count multiplied by the number of currencies.
 *   4. **The sum does not move with the reading**, because the chart below the cards still plots one series -- decided 2026-12-22 --
 *      and reads that sum.
 *   5. **The per-duration map is added label by label**, and a bucket one pass has and another has not contributes only its own side.
 *   6. **A Saudi install sees what it saw**: one currency is one pass, so the sum and the single block are the same figures under
 *      either reading.
 *   7. **One currency at two rates stays two blocks**, as everywhere in this decision: two rates print in two different currencies.
 *   8. **An empty window still yields a block under either reading**, so the cards never render blank.
 *   9. **The payment-statistics panel beside them reads through the same service**, which is the SEVENTH surface of the same decision.
 */
class TheEarningCardsTotalOneCurrencyAtATimeTest extends TestCase
{
    /**
     * The reading is a config value and `HowATotalOverManyCurrenciesIsPrinted` is final BY DESIGN, so it is driven through the setting
     * itself -- as every sibling test of this decision drives it -- rather than doubled.
     */
    private function service(bool $perCurrency): WhatThePlatformEarnedInBlocks
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => $perCurrency
            ? HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY
            : HowATotalOverManyCurrenciesIsPrinted::AS_TODAY]);

        return app(WhatThePlatformEarnedInBlocks::class);
    }

    /** One pass of the earning filter, in the shape `getInhouseEarningFormattedData()` returns and the cards read. */
    private function pass(?string $code, $rate, array $statistics): array
    {
        return ['currency_code' => $code, 'currency_rate' => $rate, 'statistics' => $statistics];
    }

    private function statistics(float $inhouse, float $commission, float $shipping, array $perDuration, int $products = 7, int $stores = 3): array
    {
        return [
            'total_inhouse_earning' => $inhouse,
            'total_commission' => $commission,
            'total_shipping_earn' => $shipping,
            'total_earning_statistics' => $perDuration,
            'total_in_house_products' => $products,
            'total_stores' => $stores,
        ];
    }

    private function twoMarkets(): array
    {
        return [
            $this->pass('SAR', 1.0, $this->statistics(inhouse: 100.0, commission: 10.0, shipping: 5.0, perDuration: ['Jan' => 60.0, 'Feb' => 55.0])),
            $this->pass('KWD', 1.0, $this->statistics(inhouse: 30.0, commission: 3.0, shipping: 2.0, perDuration: ['Jan' => 20.0, 'Feb' => 15.0])),
        ];
    }

    public function test_the_default_reading_is_one_block_in_no_currency_holding_the_sum(): void
    {
        $blocks = $this->service(perCurrency: false)->blocks(passes: $this->twoMarkets());

        self::assertCount(1, $blocks);
        self::assertNull($blocks[0]['currency_code']);
        self::assertNull($blocks[0]['currency_rate']);
        self::assertSame(130.0, $blocks[0]['statistics']['total_inhouse_earning']);
        self::assertSame(13.0, $blocks[0]['statistics']['total_commission']);
        self::assertSame(7.0, $blocks[0]['statistics']['total_shipping_earn']);
    }

    public function test_on_the_decision_each_currency_is_its_own_block_with_its_own_figures(): void
    {
        $blocks = $this->service(perCurrency: true)->blocks(passes: $this->twoMarkets());

        self::assertCount(2, $blocks);
        self::assertSame(['SAR', 'KWD'], array_column($blocks, 'currency_code'));
        self::assertSame(100.0, $blocks[0]['statistics']['total_inhouse_earning']);
        self::assertSame(30.0, $blocks[1]['statistics']['total_inhouse_earning']);
        self::assertSame(10.0, $blocks[0]['statistics']['total_commission']);
        self::assertSame(3.0, $blocks[1]['statistics']['total_commission']);
        self::assertSame(5.0, $blocks[0]['statistics']['total_shipping_earn']);
        self::assertSame(2.0, $blocks[1]['statistics']['total_shipping_earn']);
    }

    public function test_the_two_counts_are_not_multiplied_by_the_number_of_currencies(): void
    {
        $summed = $this->service(perCurrency: false)->summed(passes: $this->twoMarkets());

        self::assertSame(7, $summed['total_in_house_products']);
        self::assertSame(3, $summed['total_stores']);
        self::assertSame(
            WhatThePlatformEarnedInBlocks::COUNTS_NOT_MONEY,
            ['total_in_house_products', 'total_stores'],
            'The two keys this class refuses to add are the two it names as counts.',
        );
    }

    public function test_the_sum_the_chart_reads_is_the_same_under_either_reading(): void
    {
        $passes = $this->twoMarkets();

        self::assertSame(
            $this->service(perCurrency: false)->summed(passes: $passes),
            $this->service(perCurrency: true)->summed(passes: $passes),
            'The chart plots one series by decision, so separating the cards must not move the figure under it.',
        );
    }

    public function test_the_per_duration_buckets_are_added_label_by_label(): void
    {
        $summed = $this->service(perCurrency: false)->summed(passes: $this->twoMarkets());

        self::assertSame(['Jan' => 80.0, 'Feb' => 70.0], $summed['total_earning_statistics']);
    }

    public function test_a_bucket_only_one_currency_traded_in_keeps_that_currencys_own_figure(): void
    {
        $summed = $this->service(perCurrency: false)->summed(passes: [
            $this->pass('SAR', 1.0, $this->statistics(inhouse: 100.0, commission: 0.0, shipping: 0.0, perDuration: ['Jan' => 60.0, 'Feb' => 40.0])),
            $this->pass('KWD', 1.0, $this->statistics(inhouse: 30.0, commission: 0.0, shipping: 0.0, perDuration: ['Jan' => 20.0])),
        ]);

        self::assertSame(['Jan' => 80.0, 'Feb' => 40.0], $summed['total_earning_statistics']);
    }

    public function test_a_single_currency_install_sees_the_same_figures_under_either_reading(): void
    {
        $passes = [$this->pass('SAR', 1.0, $this->statistics(inhouse: 100.0, commission: 10.0, shipping: 5.0, perDuration: ['Jan' => 60.0]))];

        $asToday = $this->service(perCurrency: false)->blocks(passes: $passes);
        $perCurrency = $this->service(perCurrency: true)->blocks(passes: $passes);

        self::assertCount(1, $asToday);
        self::assertCount(1, $perCurrency);
        self::assertSame($asToday[0]['statistics']['total_inhouse_earning'], $perCurrency[0]['statistics']['total_inhouse_earning']);
        self::assertSame($asToday[0]['statistics']['total_commission'], $perCurrency[0]['statistics']['total_commission']);
        self::assertSame($asToday[0]['statistics']['total_shipping_earn'], $perCurrency[0]['statistics']['total_shipping_earn']);
    }

    public function test_one_currency_recorded_at_two_rates_stays_two_blocks(): void
    {
        $blocks = $this->service(perCurrency: true)->blocks(passes: [
            $this->pass('SAR', 1.0, $this->statistics(inhouse: 100.0, commission: 0.0, shipping: 0.0, perDuration: [])),
            $this->pass('SAR', 3.75, $this->statistics(inhouse: 40.0, commission: 0.0, shipping: 0.0, perDuration: [])),
        ]);

        self::assertCount(2, $blocks);
        self::assertSame([1.0, 3.75], array_column($blocks, 'currency_rate'));
        self::assertSame(100.0, $blocks[0]['statistics']['total_inhouse_earning']);
        self::assertSame(40.0, $blocks[1]['statistics']['total_inhouse_earning']);
    }

    public function test_a_window_that_holds_nothing_still_yields_a_block(): void
    {
        self::assertSame([], $this->service(perCurrency: false)->summed(passes: []));
        self::assertSame(
            [['currency_code' => null, 'currency_rate' => null, 'statistics' => []]],
            $this->service(perCurrency: false)->blocks(passes: []),
        );
        self::assertSame(
            [['currency_code' => null, 'currency_rate' => null, 'statistics' => []]],
            $this->service(perCurrency: true)->blocks(passes: []),
            'A card that disappears is a worse answer than a card reading zero, under either reading.',
        );
    }

    /**
     * The SEVENTH surface, on the same screen: the payment-statistics panel's six figures go through this same service, so the panel and
     * the cards cannot disagree about what a block is. Every one of its keys is money -- none is a count -- so every one is added, and
     * `total_payment`, which is the four payment groups less the amount returned, adds across passes to what the whole window holds.
     */
    public function test_the_payment_panels_six_figures_go_through_the_same_service(): void
    {
        $saudi = ['cash_payment' => 100.0, 'wallet_payment' => 10.0, 'offline_payment' => 5.0, 'digital_payment' => 20.0,
                  'total_payment' => 128.0, 'return_amount' => 7.0];
        $kuwait = ['cash_payment' => 30.0, 'wallet_payment' => 3.0, 'offline_payment' => 1.0, 'digital_payment' => 6.0,
                   'total_payment' => 38.0, 'return_amount' => 2.0];
        $passes = [$this->pass('SAR', 1.0, $saudi), $this->pass('KWD', 1.0, $kuwait)];

        $blocks = $this->service(perCurrency: true)->blocks(passes: $passes);
        self::assertSame(['SAR', 'KWD'], array_column($blocks, 'currency_code'));
        self::assertSame($saudi, $blocks[0]['statistics']);
        self::assertSame($kuwait, $blocks[1]['statistics']);

        $summed = $this->service(perCurrency: false)->summed(passes: $passes);
        self::assertSame(130.0, $summed['cash_payment']);
        self::assertSame(13.0, $summed['wallet_payment']);
        self::assertSame(6.0, $summed['offline_payment']);
        self::assertSame(26.0, $summed['digital_payment']);
        self::assertSame(9.0, $summed['return_amount']);
        self::assertSame(
            ($summed['cash_payment'] + $summed['wallet_payment'] + $summed['offline_payment'] + $summed['digital_payment']) - $summed['return_amount'],
            $summed['total_payment'],
            'The total is the four groups less what was returned, and adding the passes must not break that.',
        );
    }

    /**
     * The narrowing itself, which no figure test can see: the service is handed passes already separated, so dropping
     * `inEarningCurrency()` from the payment method would leave every assertion above green while every pass read the WHOLE window and
     * the panel printed the same total once per currency. Read from the source because that is where the defect would be -- a read that
     * forgot to narrow -- and the method's shape is five reads, visible at a glance.
     */
    public function test_every_read_of_the_payment_panel_is_narrowed_to_one_currency(): void
    {
        $source = (string) file_get_contents(base_path('app/Http/Controllers/Admin/ReportController.php'));
        $start = strpos($source, 'public function getAdminEarningPaymentFormattedData(');
        self::assertNotFalse($start, 'The payment method has been renamed; this guard has to be repointed, not deleted.');
        $body = substr($source, $start, (int) strpos($source, 'public function earning_common_query(') - $start);

        self::assertSame(
            substr_count($body, 'self::earning_common_query('),
            substr_count($body, '$this->inEarningCurrency(self::earning_common_query('),
            'Every read of this method must be narrowed to the pass it belongs to, or that pass totals the whole window.',
        );
        self::assertSame(5, substr_count($body, 'self::earning_common_query('), 'Five reads: four payment groups and the edit history.');
        self::assertStringContainsString('?array $earningCurrency = null', $body, 'It must still answer the whole window when asked for no currency.');
    }

    public function test_the_window_with_no_currency_recorded_reads_as_it_always_did(): void
    {
        $passes = [$this->pass(null, null, $this->statistics(inhouse: 100.0, commission: 10.0, shipping: 5.0, perDuration: ['Jan' => 60.0]))];

        foreach ([false, true] as $perCurrency) {
            $blocks = $this->service(perCurrency: $perCurrency)->blocks(passes: $passes);

            self::assertCount(1, $blocks);
            self::assertNull($blocks[0]['currency_code'], 'A window recording no currency puts none in force, under either reading.');
            self::assertSame(100.0, $blocks[0]['statistics']['total_inhouse_earning']);
        }
    }
}
