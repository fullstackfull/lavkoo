<?php

namespace Tests\Feature\Refund;

use App\Services\Customer\WalletMinorUnit;
use App\Services\Pos\HowATillCountsASale;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * A counter sale paid from the wallet is the one order whose cancellation has always given the money back, so it is the one with a figure
 * to preserve (e:331).
 *
 * The figures below are not worked out here. They were printed by the admin panel's own cancellation as it stood before the amount moved
 * into one service, for a sale nothing had touched, and they carry what that shop's money does to it: the sale is taken into the shop's
 * currency, cut at the decimals the shop shows, and divided back. The till takes a wallet sale through the same two steps, so this is also
 * what the wallet was debited.
 *
 * Two things around the figure did change, and both were payments the platform never owed: a sale that was cancelled, reopened and
 * cancelled again came back twice, and so did a sale the refund desk had already given back.
 */
class ACancelledCounterSaleGivesBackTodaysFigureTest extends TestCase
{
    use RestoresLanguageFiles;

    private const SALES = [100.0, 10.01, 10.019, 0.335, 0.58, 0.004, 37.5375, 99.999, 1234.56789, 12.3456789012];

    /** What each of those sales came back as, by the decimals the shop shows. */
    private const IN_ONE_CURRENCY = [
        0 => [100.0, 10.0, 10.0, 0.0, 0.0, 0.0, 37.0, 99.0, 1234.0, 12.0],
        2 => [100.0, 10.01, 10.01, 0.33, 0.58, 0.0, 37.53, 99.99, 1234.56, 12.34],
        3 => [100.0, 10.01, 10.019, 0.335, 0.58, 0.004, 37.537, 99.999, 1234.567, 12.345],
    ];

    /** The same, in a shop that keeps dollars and shows riyals at 3.75. */
    private const CONVERTED = [
        0 => [
            100.0, 9.8666666666667, 9.8666666666667, 0.26666666666667, 0.53333333333333,
            0.0, 37.333333333333, 99.733333333333, 1234.4, 12.266666666667,
        ],
        2 => [
            100.0, 10.008, 10.018666666667, 0.33333333333333, 0.57866666666667,
            0.0026666666666667, 37.536, 99.997333333333, 1234.5653333333, 12.344,
        ],
        3 => [
            100.0, 10.009866666667, 10.018933333333, 0.33493333333333, 0.58,
            0.004, 37.537333333333, 99.998933333333, 1234.5677333333, 12.3456,
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        Event::fake();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function underRule(string $rule): void
    {
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => $rule]);
    }

    private function theShopShows(int $decimals): void
    {
        WalletTables::setSetting('decimal_point_settings', (string) $decimals);
    }

    private function theShopKeepsDollarsAndShowsRiyals(int $decimals): void
    {
        WalletTables::addCurrency(code: 'USD', exchangeRate: 1.0);
        $riyal = WalletTables::addCurrency(code: 'SAR', exchangeRate: 3.75);
        WalletTables::setSetting('currency_model', 'multi_currency');
        WalletTables::setSetting('system_default_currency', (string) $riyal);
        $this->theShopShows($decimals);
        session()->flush();
    }

    private function aSaleTheTillTookFromTheWallet(float $amount = RefundFlows::ORDER_AMOUNT): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: 'POS', paymentMethod: 'wallet', sellerId: 1);
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['order_amount' => $amount]);
    }

    private function theDeskGivesBack(float $amount): void
    {
        RefundFlows::seedRefundRequest();
        DB::table('refund_requests')->where('id', RefundFlows::REFUND_ID)->update(['amount' => $amount]);
        $this->assertArrayHasKey('message', RefundFlows::markRefunded());
    }

    /** @return list<float> what each cancellation credited */
    private function cancellationCredits(): array
    {
        return DB::table('wallet_transactions')->where('reference', 'pos_order_cancel_' . RefundFlows::ORDER_ID)
            ->pluck('credit')->map(static fn (mixed $credit): float => (float) $credit)->all();
    }

    private function wallet(): float
    {
        return WalletTables::walletBalance(RefundFlows::CUSTOMER_ID);
    }

    public static function whatEachSaleCameBackAs(): Generator
    {
        foreach (['one currency' => self::IN_ONE_CURRENCY, 'converted' => self::CONVERTED] as $shop => $byDecimals) {
            foreach ($byDecimals as $decimals => $credits) {
                foreach (self::SALES as $index => $sale) {
                    yield "{$shop}, {$decimals} decimals shown, {$sale}" => [$shop === 'converted', $decimals, $sale, $credits[$index]];
                }
            }
        }
    }

    #[DataProvider('whatEachSaleCameBackAs')]
    public function test_as_shipped_a_sale_nothing_has_touched_comes_back_as_it_always_has(
        bool $converted,
        int $decimals,
        float $sale,
        float $credit,
    ): void {
        $converted ? $this->theShopKeepsDollarsAndShowsRiyals($decimals) : $this->theShopShows($decimals);
        $this->aSaleTheTillTookFromTheWallet($sale);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([$credit], $this->cancellationCredits());
        $this->assertSame($credit, $this->wallet());
    }

    /**
     * And it is what comes back under either option too. The till debited the converted figure, so the converted figure is what the wallet
     * is short of: giving back the sale as it is stored would hand out what was cut off.
     */
    #[DataProvider('everyRule')]
    public function test_the_figure_does_not_depend_on_the_rule(string $rule): void
    {
        $this->underRule($rule);
        $this->theShopKeepsDollarsAndShowsRiyals(decimals: 2);
        $this->aSaleTheTillTookFromTheWallet(10.01);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([10.008], $this->cancellationCredits());
    }

    /** A till that counts a sale as the checkout does debits the stored figure as it stands, and that is what the wallet is short of there. */
    #[DataProvider('everyRule')]
    public function test_a_sale_of_a_till_that_follows_the_checkout_comes_back_as_it_was_taken(string $rule): void
    {
        config([HowATillCountsASale::SETTING => HowATillCountsASale::AS_THE_CHECKOUT_DOES]);
        $this->underRule($rule);
        $this->theShopKeepsDollarsAndShowsRiyals(decimals: 2);
        $this->aSaleTheTillTookFromTheWallet(10.01);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([10.01], $this->cancellationCredits());
    }

    /** What a wallet is given back is not counted again in a market's smallest coin: it is the figure that was taken, whatever is counted today. */
    public function test_the_figure_is_the_same_while_credits_are_counted_in_the_markets_smallest_coin(): void
    {
        config([WalletMinorUnit::CREDITS_SWITCH => true]);
        $this->theShopKeepsDollarsAndShowsRiyals(decimals: 2);
        $this->aSaleTheTillTookFromTheWallet(10.01);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([10.008], $this->cancellationCredits());
    }

    /** @return array<string, array{0: string}> */
    public static function everyRule(): array
    {
        return [
            'as shipped' => [WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY],
            'option A' => [WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION],
            'option C' => [WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY],
        ];
    }

    /** This paid 200 for a sale of 100, under the same reference twice: the second cancellation is a claim of its own. */
    #[DataProvider('everyRule')]
    public function test_a_sale_cancelled_reopened_and_cancelled_again_comes_back_once(string $rule): void
    {
        $this->underRule($rule);
        $this->aSaleTheTillTookFromTheWallet();

        foreach (['canceled', 'confirmed', 'canceled'] as $status) {
            RefundFlows::changeOrderStatus(status: $status);
            $this->assertSame($status, DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('order_status'));
        }

        $this->assertSame([100.0], $this->cancellationCredits());
        $this->assertSame(100.0, $this->wallet());
    }

    /** So did this one: the desk had given the whole sale back, and cancelling it gave it back again. */
    #[DataProvider('everyRule')]
    public function test_a_sale_the_desk_has_given_back_whole_does_not_come_back_again(string $rule): void
    {
        $this->underRule($rule);
        $this->aSaleTheTillTookFromTheWallet();
        $this->theDeskGivesBack(100.0);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame('canceled', DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('order_status'));
        $this->assertSame([], $this->cancellationCredits(), 'and a credit of nothing is not a record of anything');
        $this->assertSame(100.0, $this->wallet());
    }

    #[DataProvider('everyRule')]
    public function test_only_what_the_desk_has_not_given_back_comes_back(string $rule): void
    {
        $this->underRule($rule);
        $this->aSaleTheTillTookFromTheWallet();
        $this->theDeskGivesBack(40.0);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([60.0], $this->cancellationCredits());
        $this->assertSame(100.0, $this->wallet());
    }

    /** Today's rule asks what the order IS and not whether it is still marked paid, and that is left as it is. The options do ask. */
    public function test_as_shipped_a_sale_put_back_to_unpaid_still_comes_back(): void
    {
        $this->aSaleTheTillTookFromTheWallet();
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['payment_status' => 'unpaid']);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([100.0], $this->cancellationCredits());
    }
}
