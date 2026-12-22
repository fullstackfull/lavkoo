<?php

namespace Tests\Feature\Reports;

use App\Models\Order;
use App\Services\Reports\HowTheOrdersWerePaid;
use App\Services\Reports\TotalsInCurrencyBlocks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsReportScreenSales;

/**
 * Which block of a per-currency total an order is counted in, asked of the two classes the report screens print their totals from.
 *
 * What a block must not do is lose money: a period's blocks add up to the period, whatever was written down as an order's currency. Codes come from a
 * snapshot, a backfill, a marketplace channel and a staging seeder, and the two engines this runs on do not agree on whether 'kwd' is 'KWD'. So the
 * records here are the awkward ones, and what the screens look like is {@see EveryReportScreenTotalsOneCurrencyAtATimeTest}'s subject.
 */
class EveryOrderOfAPeriodFallsInOneBlockOfItsTotalsTest extends ApiAddressTestCase
{
    use BuildsReportScreenSales;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildReportScreenWorld();
        $this->printABlockPerCurrency();
    }

    public function test_a_code_is_one_currency_however_it_was_written_down(): void
    {
        foreach (['KWD', 'kwd', ' KWD ', 'Kwd'] as $nth => $code) {
            $this->sell(101 + $nth, 10.0, ['currency_code' => $code, 'currency_rate' => 1]);
        }

        $this->assertSame([['KWD', 40.0]], $this->paidPerBlock());
        $this->assertSame([['KWD', 40.0]], $this->orderedPerBlock());
    }

    /** A rate the platform does not honour is printed at the operator's own, so such an order is not in the money its code names. */
    public function test_one_currency_recorded_at_two_rates_is_two_blocks(): void
    {
        $this->sell(101, 10.0, self::DINARS);
        $this->sell(102, 20.0, ['currency_code' => 'KWD', 'currency_rate' => 12.2]);
        $this->sell(103, 40.0, ['currency_code' => 'KWD', 'currency_rate' => 12.2]);
        $this->sell(104, 80.0, ['currency_code' => 'KWD', 'currency_rate' => null]);

        $this->assertSame([['KWD', 80.0], ['KWD', 10.0], ['KWD', 60.0]], $this->paidPerBlock());
        $this->assertSame([['KWD', 80.0], ['KWD', 10.0], ['KWD', 60.0]], $this->orderedPerBlock());
    }

    public function test_the_orders_that_name_no_currency_come_last_and_a_code_nobody_knows_is_still_counted(): void
    {
        $this->sell(101, 1.0);
        $this->sell(102, 2.0, ['currency_code' => '', 'currency_rate' => 1]);
        $this->sell(103, 4.0, ['currency_code' => '  ', 'currency_rate' => null]);
        $this->sell(104, 8.0, ['currency_code' => 'XTS', 'currency_rate' => 1]);
        $this->sell(105, 16.0, self::RIYALS);
        $this->sell(106, 32.0, self::DINARS);

        $this->assertSame([['KWD', 32.0], ['SAR', 16.0], ['XTS', 8.0], [null, 7.0]], $this->paidPerBlock());
        $this->assertSame([['KWD', 32.0], ['SAR', 16.0], ['XTS', 8.0], [null, 7.0]], $this->orderedPerBlock());
    }

    /**
     * The currencies are those of the very orders the figures are summed over, so an order is counted by whatever it holds: one whose payment method
     * nobody recorded pays into no figure and still has a block, and one that was only ever returned takes its own currency's total below zero.
     */
    public function test_the_blocks_add_up_to_the_period_whatever_an_order_holds(): void
    {
        $this->sell(101, 10.0, self::DINARS);
        $this->sell(102, 20.0, self::RIYALS, ['payment_method' => 'stripe']);
        $this->sell(103, 40.0, ['currency_code' => 'AED', 'currency_rate' => 1], ['payment_method' => null]);
        $this->editTheOrder(101, ['order_due_amount' => 3.5, 'order_due_payment_method' => 'wallet', 'order_due_payment_status' => 'paid']);
        $this->editTheOrder(102, ['order_due_amount' => 5, 'order_due_payment_method' => 'stripe', 'order_due_payment_status' => 'unpaid']);
        $this->editTheOrder(103, ['order_return_amount' => 7.25, 'order_return_payment_status' => 'returned']);

        $paid = app(HowTheOrdersWerePaid::class)->ofOrders(orders: Order::query());

        $this->assertSame([['AED', -7.25], ['KWD', 13.5], ['SAR', 20.0]], $this->paidPerBlock());
        $this->assertSame(['AED' => 7.25, 'KWD' => 0.0, 'SAR' => 0.0], $this->figurePerBlock($paid['statistics_blocks'], 'return_amount'));

        $this->printABlockPerCurrency(on: false);
        $theOneSet = app(HowTheOrdersWerePaid::class)->ofOrders(orders: Order::query());

        $this->assertEquals($theOneSet['statistics'], $paid['statistics'], 'the ring is drawn from the same six figures either way');
        $this->assertCount(1, $theOneSet['statistics_blocks']);
        $this->assertSame($theOneSet['statistics'], $theOneSet['statistics_blocks'][0]['statistics']);
    }

    /** A block is found from the query that is handed in, so whatever that was narrowed to holds for every block of it. */
    public function test_what_the_query_was_narrowed_to_is_never_widened_by_a_block(): void
    {
        $this->sell(101, 10.0, self::DINARS);
        $this->sell(102, 20.0, self::DINARS, ['seller_id' => self::SECOND_VENDOR]);
        $this->sell(103, 40.0, self::RIYALS, ['seller_id' => self::SECOND_VENDOR]);

        $theFirst = Order::query()->where('seller_id', self::FIRST_VENDOR);
        $theSecond = Order::query()->where('seller_id', self::SECOND_VENDOR);

        $this->assertSame([['KWD', 10.0]], $this->paidPerBlock($theFirst));
        $this->assertSame([['KWD', 20.0], ['SAR', 40.0]], $this->paidPerBlock($theSecond));
        $this->assertSame([['KWD', 10.0]], $this->paidPerBlock($theFirst), 'the query that was handed in is still the caller\'s own');
    }

    /** The columns came with a migration. Until it has run every order is an order that records no currency, and the panel says what it said. */
    public function test_a_platform_whose_orders_have_nowhere_to_record_a_currency_prints_its_one_total(): void
    {
        $this->sell(101, 10.0);
        $this->sell(102, 20.0);
        Schema::table('orders', static fn ($table) => $table->dropColumn(['currency_code', 'currency_rate']));

        $this->assertSame([[null, 30.0]], $this->paidPerBlock());
        $this->assertSame([[null, 30.0]], $this->orderedPerBlock());
    }

    /** @return list<array{?string, float}> the currency and the total of each block of the payment panel, in the order they are printed */
    private function paidPerBlock(mixed $orders = null): array
    {
        $paid = app(HowTheOrdersWerePaid::class)->ofOrders(orders: $orders ?? Order::query());

        return $this->totalsOf(blocks: $paid['statistics_blocks'], figure: 'total_payment');
    }

    /** @return list<array{?string, float}> the same for a card that is one sum over the orders */
    private function orderedPerBlock(): array
    {
        $ordered = app(TotalsInCurrencyBlocks::class)->ofOrders(sums: ['ordered' => ['orders' => Order::query(), 'column' => 'order_amount']]);

        return $this->totalsOf(blocks: $ordered['statistics_blocks'], figure: 'ordered');
    }

    private function totalsOf(array $blocks, string $figure): array
    {
        return array_map(static fn (array $block): array => [$block['currency_code'], (float) $block['statistics'][$figure]], $blocks);
    }

    private function figurePerBlock(array $blocks, string $figure): array
    {
        return array_column($this->totalsOf(blocks: $blocks, figure: $figure), 1, 0);
    }
}
