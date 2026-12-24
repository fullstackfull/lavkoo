<?php

namespace Tests\Feature\Marketplace;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * An order of several lines, charged once: what its lines say, added up, is what the order says (d:146).
 *
 * The order works its commission out over all it holds, and that is what the payment records and the wallet moves. The seller's books hold one commission per
 * line. In a currency kept in whole coins each line used to be settled to the coin by itself, so half a fils was won or lost once per line: five lines of 12.345
 * dinars at 10% are a commission of 6.173, and the five lines said 1.235 each, which is 6.175. The seller's wallet held 55.552 and their statement 55.550.
 * A line's sale has the same half fils where its discount is a percentage, and there the breakdown of even one line did not add up: a price of 12.345, a
 * discount of 1.235 and a sale of 11.111.
 *
 * Two decimals are the riyal's, the books keep four of it, and nothing about an order in riyals has moved: its figures below are the base commit's.
 */
class TheLinesOfAnOrderAddUpToTheOrderTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    private const FIVE_ALIKE = [['price' => 12.345], ['price' => 12.345], ['price' => 12.345], ['price' => 12.345], ['price' => 12.345]];

    private const THREE_UNLIKE = [
        ['price' => 12.345, 'discount' => 10, 'discount_type' => 'percent'],
        ['price' => 7.777, 'discount' => 15, 'discount_type' => 'percent', 'quantity' => 3],
        ['price' => 4.005, 'discount' => 10, 'discount_type' => 'percent'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale(commissionPercentage: '10');
        DB::table('products')->update(['current_stock' => 1000]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** @return iterable<string, array{0: list<array<string, mixed>>, 1: array{float, float, float}, 2?: int}> the lines, then the sale, the commission and the net */
    public static function ordersInDinars(): iterable
    {
        yield 'five lines alike' => [self::FIVE_ALIKE, [61.725, 6.173, 55.552]];
        yield 'two lines alike' => [[['price' => 12.345], ['price' => 12.345]], [24.69, 2.469, 22.221]];
        yield 'percentages, and several units' => [self::THREE_UNLIKE, [34.546, 3.455, 31.091]];
        yield 'one line whose discount ends on half a fils' => [[['price' => 12.345, 'discount' => 10, 'discount_type' => 'percent']], [11.111, 1.111, 10.0]];
        yield 'taxed' => [self::THREE_UNLIKE, [34.546, 3.455, 31.091], self::MUNICIPALITY_FEE];
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array{float, float, float} $figures
     */
    #[DataProvider('ordersInDinars')]
    public function test_the_lines_of_an_order_in_dinars_are_the_order_to_the_fils(array $lines, array $figures, ?int $tax = null): void
    {
        $order = $this->sellSeveralThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, lines: $lines, tax: $tax);
        $this->assertSame(count($lines), DB::table('order_details')->where('order_id', $order->id)->count());
        $this->deliverTheOrder($order);

        $this->assertEveryPlaceSays($figures, decimals: 3);
        $this->assertTheBreakdownAddsUp($order);
        $this->assertTrue($this->sellerApp('get', 'seller-center/finance/reconciliation')->json('reconciles'));
    }

    /** Many orders whose prices and discounts nobody chose, so that no half of a fils falls well by luck. */
    public function test_any_order_in_dinars_adds_up(): void
    {
        mt_srand(146);

        foreach (range(1, 25) as $_) {
            $lines = array_map(static fn (): array => [
                'price' => mt_rand(500, 40000) / 1000,
                'discount' => mt_rand(0, 1) === 1 ? mt_rand(1, 60) : mt_rand(0, 400) / 1000,
                'discount_type' => 'flat',
                'quantity' => mt_rand(1, 4),
            ], range(1, mt_rand(2, 6)));
            $lines = array_map(static fn (array $line): array => $line['discount'] >= 1 ? ['discount_type' => 'percent'] + $line : $line, $lines);

            $order = $this->sellSeveralThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, lines: $lines);
            $stored = DB::table('order_details')->where('order_id', $order->id)->get();
            $sale = $stored->sum(static fn (object $line): float => $line->price * $line->qty - $line->discount);
            $booked = DB::table('order_item_commissions')->where('order_id', $order->id)->get();
            $told = json_encode($lines);

            $this->assertSame((float) DB::table('orders')->where('id', $order->id)->value('admin_commission'), round($booked->sum('commission_amount'), 6), $told);
            $this->assertSame(round(round($sale, 6), 3), round($booked->sum('commissionable_amount'), 6), $told);
            foreach ($booked as $line) {
                $this->assertGreaterThanOrEqual(0, $line->seller_net_amount, $told);
                $this->assertLessThan(0.001, abs($line->commission_amount - $line->commissionable_amount / 10), 'no line is a whole fils from its own share: ' . $told);
            }
            $this->assertTheBreakdownAddsUp($order);
        }
    }

    /**
     * What is booked is the base commit's: the order says 27.90, and the books keep the fourth decimal of each of its lines. The breakdown counted the discount
     * and the tax of three units three times over, 90.73 and 123.30.
     */
    public function test_an_order_of_several_lines_in_riyals_is_booked_as_it_was(): void
    {
        $order = $this->sellSeveralThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, lines: [
            ['price' => 100.55, 'discount' => 10, 'discount_type' => 'percent', 'quantity' => 3],
            ['price' => 7.77, 'discount' => 3, 'discount_type' => 'percent'],
        ], tax: self::VAT);
        $this->deliverTheOrder($order);

        $booked = DB::table('order_item_commissions')->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertEquals([[271.485, 27.1485, 244.3365], [7.5369, 0.7537, 6.7832]], $booked->map(
            static fn (object $line): array => [(float) $line->commissionable_amount, (float) $line->commission_amount, (float) $line->seller_net_amount],
        )->all());
        $this->assertEquals(27.9, DB::table('orders')->where('id', $order->id)->value('admin_commission'));
        $this->assertEquals(['price' => 309.42, 'discount' => 30.4, 'tax' => 41.85, 'count' => 2, 'quantity' => 4], $this->feesOf($order)['items']);
    }

    /** Nor does one line of riyals settle anything for the next: 10% of 12.7925 is kept as 1.2793 twice, as it was, and not as the two halves of 2.5585. */
    public function test_a_line_in_riyals_stands_by_itself(): void
    {
        $order = $this->sellSeveralThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, lines: [
            ['price' => 15.05, 'discount' => 15, 'discount_type' => 'percent'],
            ['price' => 15.05, 'discount' => 15, 'discount_type' => 'percent'],
        ]);

        $this->assertEquals([1.2793, 1.2793], DB::table('order_item_commissions')->orderBy('id')->pluck('commission_amount')->map(floatval(...))->all());
        $this->assertEquals(2.56, DB::table('orders')->where('id', $order->id)->value('admin_commission'));
    }

    /** @param array{float, float, float} $figures what was sold, what the marketplace takes of it, and what is left */
    private function assertEveryPlaceSays(array $figures, int $decimals): void
    {
        $order = DB::table('orders')->sole();
        $payment = DB::table('order_transactions')->sole();
        $wallet = DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->sole();
        $booked = DB::table('order_item_commissions')->get();
        $entries = DB::table('vendor_ledger_entries')->get();
        $fees = $this->feesOf($order);
        $statement = $this->sellerApp('get', 'seller-center/statement')->assertOk()->json('summary');
        $reconciliation = $this->sellerApp('get', 'seller-center/finance/reconciliation')->assertOk()->json();
        $earned = (float) $wallet->total_earning - self::EARNED_BEFORE_THE_SALE - (float) $wallet->total_tax_collected;

        [$sale, $commission, $net] = $figures;
        $this->assertEquals([
            'the order' => [$commission],
            'the payment' => [$commission, $net],
            'the wallet' => [$commission, $net],
            'the commissions of its lines' => $figures,
            'the ledger' => $figures,
            'the breakdown' => $figures,
            'the statement' => $figures,
            'the reconciliation' => [$sale, $commission, $net, $net],
        ], array_map(static fn (array $said): array => array_map(static fn (mixed $amount): float => round((float) $amount, 6), $said), [
            'the order' => [$order->admin_commission],
            // The one figure these two do not settle to the coin is what is left: the price of a unit less a percentage of it is stored whole.
            'the payment' => [$payment->admin_commission, round(round((float) $payment->seller_amount, 6), $decimals)],
            'the wallet' => [$wallet->commission_given, round(round($earned, 6), $decimals)],
            'the commissions of its lines' => [$booked->sum('commissionable_amount'), $booked->sum('commission_amount'), $booked->sum('seller_net_amount')],
            'the ledger' => [$entries->sum('credit'), $entries->sum('debit'), $entries->last()->balance_after],
            'the breakdown' => [$fees['commissionable_amount'], $fees['commission_amount'], $fees['seller_receives']],
            'the statement' => [$statement['range']['credits'], $statement['range']['debits'], $statement['buckets']['balance']],
            'the reconciliation' => [
                $reconciliation['delivered']['gross'], $reconciliation['recorded']['commission'], $reconciliation['recorded']['net'],
                $reconciliation['credited']['amount'],
            ],
        ]));
    }

    /** The price less the discount is the sale, and the sale less the commission is what the seller receives, as they are printed. */
    private function assertTheBreakdownAddsUp(object $order): void
    {
        $fees = $this->feesOf($order);

        $this->assertSame((float) $fees['commissionable_amount'], round($fees['items']['price'] - $fees['items']['discount'], 6));
        $this->assertSame((float) $fees['seller_receives'], round($fees['commissionable_amount'] - $fees['commission_amount'], 6));
    }

    /** @return array<string, mixed> */
    private function feesOf(object $order): array
    {
        return $this->sellerApp('get', 'orders/' . $order->id . '/breakdown')->assertOk()->json('fees');
    }
}
