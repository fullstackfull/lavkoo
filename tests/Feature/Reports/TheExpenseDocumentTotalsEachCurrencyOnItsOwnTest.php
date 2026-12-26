<?php

namespace Tests\Feature\Reports;

use App\Services\Admin\Reports\ExpenseReportService;
use App\Services\Admin\Reports\HowATotalOverManyCurrenciesIsPrinted;
use Tests\TestCase;

/**
 * The expense summary documents print their labelled totals once per currency the period's orders were sold in.
 *
 * The expense half of owner-register decision §3.7, whose order half is {@see ASummaryDocumentTotalsEachCurrencyOnItsOwnTest} and whose
 * recorded reasoning is `DECISIONS.md`, "Owner-register decision §3.7". Both documents had the same defect: the screen they summarise
 * prints every row in the money its own order was sold in, and the documents added riyals to dinars.
 *
 * Nothing here touches the database: `expenseBorneByInBlocks()` reads five columns and one relation off each order and nothing else, so
 * the orders are plain objects and the arithmetic is the whole subject. The pseudo-order a block carries is what the VIEW then renders
 * through `orderMoney()`, and that rendering is the order document's own case, not repeated here.
 */
class TheExpenseDocumentTotalsEachCurrencyOnItsOwnTest extends TestCase
{
    private const SAUDI = 'SAR';

    private const KUWAIT = 'KWD';

    /** The default reading: one block, no currency, and the figures the document has always printed. */
    public function test_the_default_reading_prints_one_block_in_no_particular_currency(): void
    {
        config(['gcc.reports.how_a_total_over_many_currencies_is_printed' => 'as_today']);
        $orders = [
            $this->anOrderCosting(self::SAUDI, couponDiscount: 100),
            $this->anOrderCosting(self::KUWAIT, couponDiscount: 30),
        ];

        $blocks = $this->blocksOf($orders);

        $this->assertCount(1, $blocks, 'the default reading split a money document into blocks, which is a change to a Saudi document');
        $this->assertNull($blocks[0]['currency_code'], 'the one block of the default reading names a currency, so the view would print it');
        $this->assertNull($blocks[0]['currency_rate']);
        $this->assertSame(
            $this->service()->expenseBorneBy(orders: $orders, couponBearer: 'inhouse'),
            $blocks[0]['totals'],
            'the default reading no longer prints the figures the document has always printed',
        );
        $this->assertSame(130.0, $blocks[0]['totals']['coupon_discount']);
    }

    /** And on the decision, each currency is totalled alone. */
    public function test_each_currency_is_totalled_on_its_own(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf([
            $this->anOrderCosting(self::SAUDI, couponDiscount: 100),
            $this->anOrderCosting(self::SAUDI, couponDiscount: 50),
            $this->anOrderCosting(self::KUWAIT, couponDiscount: 30),
        ]);

        $this->assertSame(
            [self::KUWAIT => 30.0, self::SAUDI => 150.0],
            $this->couponDiscountByCurrency($blocks),
            'a block carries expense that was not borne on an order sold in its own currency',
        );
    }

    /** Every one of the five figures is grouped, not just the one the first case reads. */
    public function test_all_five_figures_are_grouped_and_none_leaks_into_another_currency(): void
    {
        $this->printABlockPerCurrency();

        // Two orders per currency, because an order carries ONE coupon: the service counts a free-delivery coupon as free delivery
        // and an ordinary one as coupon discount, so one order cannot exercise both figures and pretending otherwise would be the
        // test asserting arithmetic the code does not do. The over-amount discount and the referral ride along on either order.
        $blocks = $this->blocksOf([
            $this->anOrderCosting(self::SAUDI, couponDiscount: 100, referral: 10),
            $this->anOrderCosting(self::SAUDI, freeDeliveryCoupon: 60, freeOverAmount: 25),
            $this->anOrderCosting(self::KUWAIT, couponDiscount: 3, referral: 4),
            $this->anOrderCosting(self::KUWAIT, freeDeliveryCoupon: 2, freeOverAmount: 1),
        ]);

        $byCode = $this->blocksByCode($blocks);

        $this->assertSame(100.0, $byCode[self::SAUDI]['coupon_discount']);
        $this->assertSame(60.0, $byCode[self::SAUDI]['free_delivery_coupon']);
        $this->assertSame(25.0, $byCode[self::SAUDI]['free_over_amount_discount']);
        $this->assertSame(10.0, $byCode[self::SAUDI]['referral_discount']);
        $this->assertSame(195.0, $byCode[self::SAUDI]['total_expense'], 'the four parts of one block do not sum to its own total');

        $this->assertSame(3.0, $byCode[self::KUWAIT]['coupon_discount']);
        $this->assertSame(2.0, $byCode[self::KUWAIT]['free_delivery_coupon']);
        $this->assertSame(1.0, $byCode[self::KUWAIT]['free_over_amount_discount']);
        $this->assertSame(4.0, $byCode[self::KUWAIT]['referral_discount']);
        $this->assertSame(10.0, $byCode[self::KUWAIT]['total_expense']);
    }

    /** The blocks are ordered for a reader: recorded currencies first in code order, the orders recording none last. */
    public function test_the_blocks_are_ordered_for_a_reader_and_not_by_the_database(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf([
            $this->anOrderCosting(null, couponDiscount: 7),
            $this->anOrderCosting(self::SAUDI, couponDiscount: 100),
            $this->anOrderCosting(self::KUWAIT, couponDiscount: 30),
        ]);

        $this->assertSame(
            [self::KUWAIT, self::SAUDI, null],
            array_column($blocks, 'currency_code'),
            'the blocks print in an order no reader asked for',
        );
    }

    /** One currency is one block whatever case or padding the row recorded, because the renderer trims and upper-cases. */
    public function test_one_currency_is_one_block_whatever_case_it_was_recorded_in(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf([
            $this->anOrderCosting('sar', couponDiscount: 100),
            $this->anOrderCosting(' SAR ', couponDiscount: 50),
        ]);

        $this->assertCount(1, $blocks, 'one currency printed as two identical blocks');
        $this->assertSame(self::SAUDI, $blocks[0]['currency_code']);
        $this->assertSame(150.0, $blocks[0]['totals']['coupon_discount']);
    }

    /** But one currency at TWO rates is two blocks: those two states print in two different currencies. */
    public function test_a_rate_the_platform_will_not_honour_is_a_block_of_its_own(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf([
            $this->anOrderCosting(self::SAUDI, couponDiscount: 100, rate: 1),
            $this->anOrderCosting(self::SAUDI, couponDiscount: 50, rate: 3.75),
        ]);

        $this->assertCount(2, $blocks, 'one currency at two rates was merged, which prints one of them in the wrong money');
        $this->assertSame([100.0, 50.0], array_map(
            static fn (array $block): float => $block['totals']['coupon_discount'],
            $blocks,
        ));
    }

    /** A period with no expense at all still prints one block, so the document has rows rather than a hole. */
    public function test_a_period_with_no_expense_still_prints_one_block(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->blocksOf([]);

        $this->assertCount(1, $blocks);
        $this->assertNull($blocks[0]['currency_code']);
        $this->assertSame(0.0, $blocks[0]['totals']['total_expense']);
    }

    /** A vendor's own document asks the same question of the same orders, and gets the vendor's own expense. */
    public function test_the_vendors_document_groups_the_vendors_own_expense(): void
    {
        $this->printABlockPerCurrency();

        $blocks = $this->service()->expenseBorneByInBlocks(
            orders: [
                $this->anOrderCosting(self::SAUDI, couponDiscount: 100, bearer: 'seller', freeDeliveryBearer: 'seller'),
                $this->anOrderCosting(self::KUWAIT, couponDiscount: 30, bearer: 'seller', freeDeliveryBearer: 'seller'),
            ],
            couponBearer: 'seller',
        );

        $this->assertSame(
            [self::KUWAIT => 30.0, self::SAUDI => 100.0],
            $this->couponDiscountByCurrency($blocks),
        );
    }

    /** @param list<object> $orders @return array<int, array{currency_code: ?string, currency_rate: mixed, totals: array}> */
    private function blocksOf(array $orders): array
    {
        return $this->service()->expenseBorneByInBlocks(orders: $orders, couponBearer: 'inhouse');
    }

    private function service(): ExpenseReportService
    {
        return app(ExpenseReportService::class);
    }

    private function printABlockPerCurrency(): void
    {
        config([
            'gcc.reports.how_a_total_over_many_currencies_is_printed' => HowATotalOverManyCurrenciesIsPrinted::A_BLOCK_PER_CURRENCY,
        ]);
    }

    /** @return array<string, float> */
    private function couponDiscountByCurrency(array $blocks): array
    {
        $byCurrency = [];

        foreach ($blocks as $block) {
            $byCurrency[(string) $block['currency_code']] = $block['totals']['coupon_discount'];
        }

        ksort($byCurrency);

        return $byCurrency;
    }

    /** @return array<string, array<string, float>> */
    private function blocksByCode(array $blocks): array
    {
        $byCode = [];

        foreach ($blocks as $block) {
            $byCode[(string) $block['currency_code']] = $block['totals'];
        }

        return $byCode;
    }

    /**
     * One delivered order as the expense report reads it: five columns and the coupon's type, and nothing else.
     *
     * A free-delivery coupon and an ordinary one are separate arguments because the service puts them in separate figures, and an
     * order carries one coupon: giving both makes the coupon a free-delivery one and the ordinary discount is then the one ignored,
     * which is the service's own rule and not this builder's.
     */
    private function anOrderCosting(
        ?string $currencyCode,
        float|int $couponDiscount = 0,
        float|int $freeDeliveryCoupon = 0,
        float|int $freeOverAmount = 0,
        float|int $referral = 0,
        float|int|null $rate = null,
        string $bearer = 'inhouse',
        string $freeDeliveryBearer = 'admin',
    ): object {
        return (object) [
            'currency_code' => $currencyCode,
            'currency_rate' => $rate,
            'coupon_discount_bearer' => $bearer,
            'seller_is' => 'admin',
            'discount_amount' => $freeDeliveryCoupon > 0 ? $freeDeliveryCoupon : $couponDiscount,
            'coupon' => $freeDeliveryCoupon > 0 ? (object) ['coupon_type' => 'free_delivery'] : null,
            'is_shipping_free' => $freeOverAmount > 0 ? 1 : 0,
            'free_delivery_bearer' => $freeDeliveryBearer,
            'extra_discount' => $freeOverAmount,
            'refer_and_earn_discount' => $referral,
        ];
    }
}
