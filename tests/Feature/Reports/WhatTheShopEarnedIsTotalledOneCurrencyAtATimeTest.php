<?php

namespace Tests\Feature\Reports;

use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use App\Services\Admin\Reports\WhatTheStoreEarnedInBlocks;
use Tests\TestCase;

/**
 * The shop's earning card totals ONE currency, not all of them added together.
 *
 * The fifth and last surface of owner-register decision §3.7. The order summary documents were the first (27 of 32 cells),
 * the two expense summary documents the fourth, and this is the vendor product-sale report's earning card -- four sums over
 * three tables, with no currency in any GROUP BY, so on a six-market platform the figure is riyals plus dinars under a
 * symbol that says otherwise.
 *
 * What is under test is the half that can be wrong: WHICH summed rows are added into WHICH block, and in what order the
 * blocks are read. `blocksFromRows()` is that half with no database in it. The other half is `blocks()`, three `selectRaw`
 * calls and one `groupBy`, whose shape is visible at a glance and which is covered by the report's own screen test.
 *
 * Pinned here:
 *   1. **The default does not move**: off the decision there is one block whose currency is null, holding the figure the
 *      card has always shown -- and a null currency makes `orderMoney()` fall through to
 *      `setCurrencySymbol(amount: usdToDefaultCurrency(...), currencyCode: getCurrencyCode())`, the expression the view used
 *      before. Saudi has one currency and therefore one block, so a Saudi install sees exactly what it saw.
 *   2. **Each currency is totalled alone**, over all four sums and not just the first.
 *   3. **A currency present in one list and absent from another still gets its block**, with the missing part counted as
 *      nothing rather than dropping the whole block -- a market can earn shipping without bearing a refund.
 *   4. **The reader's order**: recorded currencies first in code order, the rows recording none last.
 *   5. **One currency at two rates is two blocks**, as everywhere else in this decision: the same code at a second rate
 *      prints in different money, so merging them would put two currencies under one caption.
 *   6. **An empty period still prints a block**, so the card never renders blank.
 */
class WhatTheShopEarnedIsTotalledOneCurrencyAtATimeTest extends TestCase
{
    private function blocksOf(array $sellerOrders, array $courier, array $refunds, bool $perCurrency): array
    {
        // The reading is a config value and the class is final BY DESIGN, so it is driven as its sibling test drives it --
        // through the setting itself -- rather than doubled.
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => $perCurrency
            ? HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY
            : HowATotalOverManyCurrenciesIsPrinted::AS_TODAY]);

        return app(WhatTheStoreEarnedInBlocks::class)->blocksFromRows(
            sellerOrderRows: $sellerOrders,
            courierOrderRows: $courier,
            refundRows: $refunds,
        );
    }

    private function sellerRow(?string $code, $rate, float $earn, float $commission): object
    {
        return (object) ['currency_code' => $code, 'currency_rate' => $rate,
                         'earn_from_order' => $earn, 'admin_commission' => $commission];
    }

    private function courierRow(?string $code, $rate, float $shipping): object
    {
        return (object) ['currency_code' => $code, 'currency_rate' => $rate, 'shipping_earn' => $shipping];
    }

    private function refundRow(?string $code, $rate, float $amount): object
    {
        return (object) ['currency_code' => $code, 'currency_rate' => $rate, 'refund_amount' => $amount];
    }

    public function test_off_the_decision_one_block_holds_the_figure_the_card_has_always_shown(): void
    {
        $blocks = $this->blocksOf(
            sellerOrders: [$this->sellerRow(code: 'SAR', rate: 1, earn: 900.0, commission: 90.0)],
            courier: [$this->courierRow(code: 'SAR', rate: 1, shipping: 40.0)],
            refunds: [$this->refundRow(code: 'SAR', rate: 1, amount: 25.0)],
            perCurrency: false,
        );

        // blocksFromRows still groups when handed grouped rows; the DEFAULT's single-row shape is what `blocks()` passes it,
        // and the arithmetic is the same: 900 + 40 - 90 - 25.
        $this->assertCount(1, $blocks);
        $this->assertSame(825.0, $blocks[0]['total_store_earning']);
    }

    public function test_a_row_that_records_no_currency_is_the_panels_own_money_and_its_currency_is_null(): void
    {
        $blocks = $this->blocksOf(
            sellerOrders: [$this->sellerRow(code: null, rate: null, earn: 500.0, commission: 50.0)],
            courier: [$this->courierRow(code: null, rate: null, shipping: 10.0)],
            refunds: [],
            perCurrency: true,
        );

        $this->assertCount(1, $blocks);
        $this->assertNull($blocks[0]['currency_code']);
        $this->assertNull($blocks[0]['currency_rate']);
        $this->assertSame(460.0, $blocks[0]['total_store_earning']);
    }

    public function test_each_currency_is_totalled_alone_over_all_four_sums(): void
    {
        $blocks = $this->blocksOf(
            sellerOrders: [
                $this->sellerRow(code: 'SAR', rate: 1, earn: 900.0, commission: 90.0),
                $this->sellerRow(code: 'KWD', rate: 1, earn: 300.0, commission: 30.0),
            ],
            courier: [
                $this->courierRow(code: 'SAR', rate: 1, shipping: 40.0),
                $this->courierRow(code: 'KWD', rate: 1, shipping: 7.5),
            ],
            refunds: [
                $this->refundRow(code: 'SAR', rate: 1, amount: 25.0),
                $this->refundRow(code: 'KWD', rate: 1, amount: 2.5),
            ],
            perCurrency: true,
        );

        $this->assertCount(2, $blocks);
        $byCode = array_column($blocks, 'total_store_earning', 'currency_code');
        $this->assertSame(825.0, $byCode['SAR'], '900 + 40 - 90 - 25, and no dinar in it.');
        $this->assertSame(275.0, $byCode['KWD'], '300 + 7.5 - 30 - 2.5, and no riyal in it.');
    }

    public function test_a_currency_in_one_list_and_not_another_still_gets_its_block(): void
    {
        $blocks = $this->blocksOf(
            sellerOrders: [$this->sellerRow(code: 'SAR', rate: 1, earn: 100.0, commission: 10.0)],
            courier: [$this->courierRow(code: 'AED', rate: 1, shipping: 20.0)],
            refunds: [$this->refundRow(code: 'BHD', rate: 1, amount: 5.0)],
            perCurrency: true,
        );

        $byCode = array_column($blocks, 'total_store_earning', 'currency_code');
        $this->assertSame(90.0, $byCode['SAR'], 'Orders alone: the missing shipping and refund count as nothing.');
        $this->assertSame(20.0, $byCode['AED'], 'A market can earn shipping with no order sum of its own in the period.');
        $this->assertSame(-5.0, $byCode['BHD'], 'A refund alone is a negative figure, and it is NOT folded into another market.');
    }

    public function test_the_order_of_the_blocks_is_the_readers_with_the_unrecorded_last(): void
    {
        $blocks = $this->blocksOf(
            sellerOrders: [
                $this->sellerRow(code: null, rate: null, earn: 1.0, commission: 0.0),
                $this->sellerRow(code: 'SAR', rate: 1, earn: 2.0, commission: 0.0),
                $this->sellerRow(code: 'AED', rate: 1, earn: 3.0, commission: 0.0),
            ],
            courier: [],
            refunds: [],
            perCurrency: true,
        );

        $this->assertSame(['AED', 'SAR', null], array_column($blocks, 'currency_code'));
    }

    public function test_one_currency_at_two_rates_is_two_blocks(): void
    {
        $blocks = $this->blocksOf(
            sellerOrders: [
                $this->sellerRow(code: 'SAR', rate: 1, earn: 100.0, commission: 0.0),
                $this->sellerRow(code: 'SAR', rate: 3.75, earn: 200.0, commission: 0.0),
            ],
            courier: [],
            refunds: [],
            perCurrency: true,
        );

        $this->assertCount(2, $blocks, 'The same code at a second rate prints in different money and is its own block.');
        $this->assertSame([1.0, 3.75], array_column($blocks, 'currency_rate'));
        $this->assertSame([100.0, 200.0], array_column($blocks, 'total_store_earning'));
    }

    public function test_an_empty_period_still_prints_one_block_so_the_card_is_never_blank(): void
    {
        $blocks = $this->blocksOf(sellerOrders: [], courier: [], refunds: [], perCurrency: true);

        $this->assertCount(1, $blocks);
        $this->assertNull($blocks[0]['currency_code']);
        $this->assertSame(0.0, $blocks[0]['total_store_earning']);
    }
}
