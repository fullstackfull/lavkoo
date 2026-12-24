<?php

namespace Tests\Feature\Marketplace;

use App\Services\Analytics\Analytics;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Analytics\EventRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\FollowsASaleThroughTheSellersAccounts;

/**
 * "A Kuwait order keeps three decimals, all money helpers agree, and Saudi arithmetic is unchanged" (d:146), asked of one sale through its whole life.
 *
 * ## The sale in dinars
 *
 * 12.345 less 0.125, taxed at 5% and charged a commission of 7.5%: a sale of 12.220, a tax of 0.611, a commission of 0.9165 that is 0.917 in any coin, and
 * 11.303 for the seller. It is placed from the customer's app, saved again from the seller's, delivered and returned from the panel, and after each step
 * every place that holds or shows a figure of it is read. They used to disagree in four ways, each measured on the base commit with this file: the order said
 * 0.917 and the books 0.9165; every screen of the seller's cut to two decimals (0.92, 11.30, a price of 12.35); the order itself fell to 0.92 once its seller
 * had saved it again unchanged; and its line lost its tax in the same moment.
 *
 * ## The sale in riyals
 *
 * The same life for 100.55 riyals at 15%, once with a discount of 2.15 and once without, which is the sale whose commission has a fourth decimal. The figures
 * are the base commit's, read there by this fixture, and they are written out in full because "unchanged" is a claim about every one of them. FOUR are not the
 * base commit's, and each was a defect with nothing to do with decimals:
 *
 *   - the tax of a line whose order was saved again: 0 on the base commit, whose edit read the tax of the line as a property of an array;
 *   - what a refund of such an order pays back, 98.40 without its tax on the base commit, and so what is left in the wallet: 1007.38 there, and here the
 *     992.62 that the refund of an order nobody edited leaves on both;
 *   - the net a reconciliation counts after a refund, 83.64 on the base commit, which took the commission given BACK off what the sale had earned;
 *   - the lines a return shows, on the base commit the commission that was charged in the place of the two lines the refund wrote.
 *
 * An order that is not edited, and not returned, has none of the four: `test_a_saudi_order_nobody_edits_...` lives it with no correction in the way.
 */
class EveryMoneyHelperSaysOneFigureOfAnOrderTest extends ApiAddressTestCase
{
    use FollowsASaleThroughTheSellersAccounts;

    /** The sale in dinars. The last six are the same money under the names that totals give it. */
    private const DINARS = [
        'price' => 12.345, 'discount' => 0.125, 'sale' => 12.22, 'tax' => 0.611, 'total' => 12.831, 'commission' => 0.917, 'net' => 11.303,
        'credits' => 12.22, 'debits' => 0.917, 'credits less debits' => 11.303, 'balance' => 11.303, 'delivered' => 12.22, 'credited' => 11.303,
    ];

    /** Which figures each place tells of a delivered sale: a place that stops telling one fails like a place that tells a wrong one. */
    private const WHERE_IT_IS_TOLD = [
        'the order' => ['total', 'tax', 'commission'],
        'its line' => ['price', 'discount', 'tax', 'sale'],
        'the commission recorded for the line' => ['sale', 'commission', 'net'],
        'the ledger' => ['sale', 'commission', 'net'],
        'the payment' => ['total', 'tax', 'commission', 'net'],
        'the wallet' => ['tax', 'commission', 'net'],
        'the breakdown' => ['total', 'price', 'discount', 'tax', 'sale', 'commission', 'net'],
        'the rule in the breakdown' => ['sale', 'commission'],
        'the ledger in the breakdown' => ['sale', 'commission'],
        'the lines of the statement' => ['sale', 'commission', 'net'],
        'the totals of the statement' => ['credits', 'debits', 'credits less debits', 'balance'],
        'the reconciliation' => ['delivered', 'commission', 'net', 'credited'],
        'the payout screen' => ['balance'],
        'the overview' => ['balance'],
        'the briefing' => ['balance'],
        'the fee preview' => ['price', 'discount', 'sale', 'commission', 'net'],
    ];

    /** What the base commit says of a delivered sale of 100.55 less 2.15 riyals. */
    private const RIYALS_WITH_A_DISCOUNT = [
        'the order' => ['total' => 113.16, 'tax' => 14.76, 'commission' => 7.38],
        'its line' => ['price' => 100.55, 'discount' => 2.15, 'tax' => 14.76, 'sale' => 98.4],
        'the commission recorded for the line' => ['sale' => 98.4, 'commission' => 7.38, 'net' => 91.02],
        'the ledger' => ['sale' => 98.4, 'commission' => 7.38, 'net' => 91.02],
        'the payment' => ['total' => 113.16, 'tax' => 14.76, 'commission' => 7.38, 'net' => 91.02],
        'the wallet' => ['tax' => 14.76, 'commission' => 7.38, 'net' => 91.02],
        'the breakdown' => ['total' => 113.16, 'price' => 100.55, 'discount' => 2.15, 'tax' => 14.76, 'sale' => 98.4, 'commission' => 7.38, 'net' => 91.02],
        'the rule in the breakdown' => ['sale' => 98.4, 'commission' => 7.38],
        'the ledger in the breakdown' => ['sale' => 98.4, 'commission' => 7.38],
        'the lines of the statement' => ['sale' => 98.4, 'commission' => 7.38, 'net' => 91.02],
        'the totals of the statement' => ['credits' => 98.4, 'debits' => 7.38, 'credits less debits' => 91.02, 'balance' => 91.02],
        'the reconciliation' => ['delivered' => 98.4, 'commission' => 7.38, 'net' => 91.02, 'credited' => 91.02],
        'the payout screen' => ['balance' => 91.02],
        'the overview' => ['balance' => 91.02],
        'the briefing' => ['balance' => 91.02],
        'the fee preview' => ['price' => 100.55, 'discount' => 2.15, 'sale' => 98.4, 'commission' => 7.38, 'net' => 91.02],
    ];

    /** The same without the discount: 7.5% of 100.55 is 7.54125, which the books keep to four decimals and every screen shows to two. */
    private const RIYALS_WITHOUT_ONE = [
        'the order' => ['total' => 115.6325, 'tax' => 15.0825, 'commission' => 7.54],
        'its line' => ['price' => 100.55, 'discount' => 0.0, 'tax' => 15.0825, 'sale' => 100.55],
        'the commission recorded for the line' => ['sale' => 100.55, 'commission' => 7.5413, 'net' => 93.0087],
        'the ledger' => ['sale' => 100.55, 'commission' => 7.5413, 'net' => 93.0087],
        'the payment' => ['total' => 115.6325, 'tax' => 15.0825, 'commission' => 7.54, 'net' => 93.01],
        'the wallet' => ['tax' => 15.0825, 'commission' => 7.54, 'net' => 93.01],
        'the breakdown' => ['total' => 115.63, 'price' => 100.55, 'discount' => 0.0, 'tax' => 15.08, 'sale' => 100.55, 'commission' => 7.54, 'net' => 93.01],
        'the rule in the breakdown' => ['sale' => 100.55, 'commission' => 7.54],
        'the ledger in the breakdown' => ['sale' => 100.55, 'commission' => 7.54],
        'the lines of the statement' => ['sale' => 100.55, 'commission' => 7.54, 'net' => 93.01],
        'the totals of the statement' => ['credits' => 100.55, 'debits' => 7.54, 'credits less debits' => 93.01, 'balance' => 93.01],
        'the reconciliation' => ['delivered' => 100.55, 'commission' => 7.54, 'net' => 93.01, 'credited' => 93.01],
        'the payout screen' => ['balance' => 93.0087],
        'the overview' => ['balance' => 93.0087],
        'the briefing' => ['balance' => 93.01],
        'the fee preview' => ['price' => 100.55, 'discount' => 0.0, 'sale' => 100.55, 'commission' => 7.54, 'net' => 93.01],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWorldOfASellersSale();
        $this->createTheLedgerOfTheCustomersWallet();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_every_place_says_the_same_figure_of_a_kuwaiti_order_to_the_fils(): void
    {
        $figures = array_map(
            static fn (array $named): array => array_combine($named, array_map(static fn (string $name): float => self::DINARS[$name], $named)),
            self::WHERE_IT_IS_TOLD,
        );

        $order = $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125, tax: self::MUNICIPALITY_FEE);
        $this->assertSame('KWD', DB::table('orders')->where('id', $order->id)->value('currency_code'), 'the order says what money it was sold in');
        $this->assertEverySurfaceSays($this->beforeItIsDelivered($figures), $order, 'when the order is placed');

        $this->saveTheOrderFromTheSellerApp($order);
        $this->assertEverySurfaceSays($this->beforeItIsDelivered($figures), $order, 'when its seller has saved it again');

        $this->deliverTheOrder($order);
        $this->assertEverySurfaceSays($figures, $order, 'when it is delivered');
        $this->assertTrue($this->sellerApp('get', 'seller-center/finance/reconciliation')->json('reconciles'), 'a sale credited to the fils adds up');

        $this->returnTheGoodsOf($order);
        $this->assertSame($this->whatAReturnSays(sale: 12.22, commission: 0.917, paidBack: 12.831), $this->whatIsSaidOfTheReturn($order), 'when it is returned');
        $this->assertTheStatementOfAReturnedSaleSays(movedEachWay: 13.137);
        $this->assertTrue($this->sellerApp('get', 'seller-center/finance/reconciliation')->json('reconciles'), 'a refund takes nothing from what was earned');
    }

    /** What the seller's analytics count: the event of a dinar sale named the platform's own money, and its 12.831 was read as riyals. */
    public function test_the_event_of_a_sale_is_in_the_money_of_its_order(): void
    {
        $recorder = $this->spy(EventRecorder::class);
        app()->forgetInstance(Analytics::class);

        $this->sellThroughTheCheckout(country: 'KW', productId: self::KUWAITI_PRODUCT, price: 12.345, discount: 0.125, tax: self::MUNICIPALITY_FEE);

        $recorder->shouldHaveReceived('record')->withArgs(static fn (AnalyticsEvent $event): bool => $event->name === AnalyticsEvent::ORDER_PLACED
            && [round($event->value, 6), $event->currency] === [12.831, 'KWD'])->once();
    }

    /** @return iterable<string, array{float, array<string, array<string, float>>, array<string, float>}> */
    public static function saudiSales(): iterable
    {
        yield 'with a discount' => [2.15, self::RIYALS_WITH_A_DISCOUNT, [
            'sale' => 98.4, 'commission' => 7.38, 'kept' => 7.38, 'paid back' => 113.16, 'moved each way' => 105.78, 'wallet' => 992.62,
        ]];
        yield 'without one' => [0, self::RIYALS_WITHOUT_ONE, [
            'sale' => 100.55, 'commission' => 7.54, 'kept' => 7.5413, 'paid back' => 115.6325, 'moved each way' => 108.09, 'wallet' => 992.46,
        ]];
    }

    /**
     * @param array<string, array<string, float>> $figures
     * @param array<string, float> $return
     */
    #[DataProvider('saudiSales')]
    public function test_every_figure_of_a_saudi_order_is_the_figure_it_was(float $discount, array $figures, array $return): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: $discount, tax: self::VAT);
        $this->assertEverySurfaceSays($this->beforeItIsDelivered($figures), $order, 'when the order is placed');

        $this->saveTheOrderFromTheSellerApp($order);
        $this->assertEverySurfaceSays($this->beforeItIsDelivered($figures), $order, 'when its seller has saved it again');

        $this->deliverTheOrder($order);
        $this->assertEverySurfaceSays($figures, $order, 'when it is delivered');

        $this->returnTheGoodsOf($order);
        $this->assertSame(
            $this->whatAReturnSays(sale: $return['sale'], commission: $return['commission'], paidBack: $return['paid back'], keptCommission: $return['kept']),
            $this->whatIsSaidOfTheReturn($order),
            'when it is returned',
        );
        $this->assertTheStatementOfAReturnedSaleSays(movedEachWay: $return['moved each way']);
        $this->assertSame($return['wallet'], $this->leftInTheWallet());
    }

    /**
     * The life of an order nobody edits, which is almost every order.
     *
     * @param array<string, array<string, float>> $figures
     * @param array<string, float> $return
     */
    #[DataProvider('saudiSales')]
    public function test_a_saudi_order_nobody_edits_is_worth_what_it_was_at_every_step(float $discount, array $figures, array $return): void
    {
        $order = $this->sellThroughTheCheckout(country: 'SA', productId: self::SAUDI_PRODUCT, price: 100.55, discount: $discount, tax: self::VAT);
        $this->assertEverySurfaceSays($this->beforeItIsDelivered($figures), $order, 'when the order is placed');

        $this->deliverTheOrder($order);
        $this->assertEverySurfaceSays($figures, $order, 'when it is delivered');

        $this->returnTheGoodsOf($order);
        $this->assertSame($return['paid back'], round((float) DB::table('refund_requests')->value('amount'), 6), 'the customer is paid back what they paid');
        $this->assertSame($return['wallet'], $this->leftInTheWallet());
    }

    private function leftInTheWallet(): float
    {
        return round((float) DB::table('seller_wallets')->where('seller_id', self::TILL_SELLER)->value('total_earning'), 6);
    }

    /** @param array<string, array<string, float>> $expected */
    private function assertEverySurfaceSays(array $expected, object $order, string $when): void
    {
        $said = $this->whatIsSaidOfTheSale($order);
        ksort($expected);
        ksort($said);

        $this->assertSame($expected, $said, $when);
    }

    /**
     * An order that is not delivered has paid nobody, and its line counts for nothing yet among the delivered ones.
     *
     * @param array<string, array<string, float>> $figures
     * @return array<string, array<string, float>>
     */
    private function beforeItIsDelivered(array $figures): array
    {
        unset($figures['the payment'], $figures['the wallet']);
        $figures['the reconciliation']['delivered'] = 0.0;

        return $figures;
    }

    /** @return array<string, array<string, float>> */
    private function whatAReturnSays(float $sale, float $commission, float $paidBack, ?float $keptCommission = null): array
    {
        return [
            'the ledger' => ['sale' => $sale, 'commission' => $keptCommission ?? $commission, 'left' => 0.0],
            'the lines of the statement' => ['sale' => $sale, 'commission' => $commission, 'left' => 0.0],
            'the return' => ['sale' => $sale, 'commission' => $commission],
            'the commission recorded for the line' => ['commission' => $keptCommission ?? $commission],
            'the breakdown' => ['commission' => $commission],
            'the refund' => ['total' => $paidBack],
            'the money paid back' => ['total' => $paidBack],
        ];
    }

    /** What was earned and what was given back are the same money both ways, and nothing is left. */
    private function assertTheStatementOfAReturnedSaleSays(float $movedEachWay): void
    {
        $summary = $this->sellerApp('get', 'seller-center/statement')->assertOk()->json('summary');

        $this->assertEquals(['entries' => 4, 'credits' => $movedEachWay, 'debits' => $movedEachWay, 'net' => 0], $summary['range']);
        $this->assertEquals(0, $summary['buckets']['balance']);
    }
}
