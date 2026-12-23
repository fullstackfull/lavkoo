<?php

namespace Tests\Feature\Refund;

use App\Events\RefundEvent;
use App\Models\Admin;
use App\Models\User;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsTheRefundPayoutWorld;

/**
 * D1-10, criterion 4, the second pair of money paths: what CANCELLING a paid order hands the buyer back.
 *
 * Of the six paths on this platform that return money to a customer, two already ask what the customer actually paid -- the refund
 * desk's wallet credit and the record on the refund transaction (Tests\Feature\Storefront\RefundGivesBackTheOriginalPaymentTest).
 * The two cancellations, the admin panel's and the vendor panel's, are one rule in one place, so both are answered by one change and
 * both are measured here on the admin's route.
 *
 * Nothing here is a stub. A customer fills a cart, pays through the real gateway payment route, the gateway's success hook builds the
 * order, the rate is moved the way an operator moves it, and an administrator cancels through the route their screen posts to.
 *
 * What the platform did before this change, through exactly these routes: an order stored as 100 was paid for with 375.00 SAR at a rate
 * of 3.75, and cancelling it credited the buyer 100 -- which at the rate of the day of the cancellation, 3.00, is 300.00 SAR. The buyer
 * paid 375 and got 300 back. The first test pins that as the behaviour the switch leaves untouched, and the second shows the figure the
 * switch answers instead.
 */
class ACancellationGivesBackTheOriginalPaymentTest extends ApiAddressTestCase
{
    use BuildsTheRefundPayoutWorld;

    private const RATE_AT_THE_SALE = 3.75;

    private const RATE_AT_THE_CANCELLATION = 3.00;

    private const CANCEL = '/admin/orders/status';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-18 09:00:00');
        Event::fake([RefundEvent::class]);
        $this->buildTheRefundPayoutWorld();
        // The cancel route reads the order's edit history before it does anything else. The table is declared by its own migration rather
        // than by a tenth copy of it in a fixture (tests/Unit/Architecture/InlineTablesDoNotDivergeFurtherFromProductionTest).
        (require database_path('migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        // And the flag the stock restore flips on each line, exactly as production declares it (2021_04_17_134848) and the shared cart
        // fixture does not. One column, added the way the shared world adds the three order-edit columns, not a copy of a CREATE TABLE.
        if (!Schema::hasColumn('order_details', 'is_stock_decreased')) {
            Schema::table('order_details', static function (Blueprint $table): void {
                $table->boolean('is_stock_decreased')->default(1);
            });
        }
        $this->turnCompanyAccountsOn();
        // The option that reaches a card-paid order. It is not the one that was taken: under `wallet_payments_only` a cancellation returns the
        // wallet's own payment, and ARefundReturnsExactlyTheAmountPaidTest is where that rule gives back exactly what was paid.
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('order_edit_histories');
        $this->dropTheRefundPayoutWorld();
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * A Saudi sale paid through the real gateway route, with the rate standing where it stood on the day of the sale.
     *
     * @return array{0: User, 1: int} who bought and the order they paid for
     */
    private function aPaidSaudiOrder(string $transaction, ?string $currentCurrency = null): array
    {
        $this->theShopConvertsAtTheRateOfTheDay('SAR');
        $this->theRateOfBecomes('SAR', self::RATE_AT_THE_SALE);
        $this->anAccountFor('SA', $this->aCompanyIn('SA')->id);

        [$customer, $orderId] = $this->payFrom('SA', [1], $transaction, self::GATEWAY, $currentCurrency);

        return [$customer, (int) $orderId];
    }

    /** The administrator cancels, through the route their screen posts to. */
    private function cancelItThroughTheAdminScreen(int $orderId): TestResponse
    {
        return $this->actingAs(Admin::findOrFail(1), 'admin')->postJson(self::CANCEL, ['id' => $orderId, 'order_status' => 'canceled']);
    }

    /**
     * The customer asks for their line back and the administrator approves it, both through the routes the app and the screen post to.
     *
     * @return int the refund request that was approved
     */
    private function refundTheWholeOrderThroughTheDesk(User $customer, int $orderId): int
    {
        foreach (DB::table('order_details')->where('order_id', $orderId)->orderBy('id')->pluck('id') as $line) {
            $this->askForRefund($customer, 'SA', (int) $line);
        }

        $refund = (int) DB::table('refund_requests')->where('order_id', $orderId)->orderBy('id')->value('id');
        $this->refundItThroughTheAdminScreen($refund)->assertOk();

        return $refund;
    }

    /** What the order is stored as, which is the figure the old path converts at the rate of the day. */
    private function theStoredAmountOf(int $orderId): float
    {
        return (float) DB::table('orders')->where('id', $orderId)->value('order_amount');
    }

    // ---- the switch off: exactly what cancelling did before --------------------------------------------------------------------------

    /**
     * The behaviour this change leaves alone, measured rather than described: a 375.00 SAR payment cancelled at a rate of 3.00 credits
     * the buyer the stored amount, which is 300.00 SAR of what they can spend. 75.00 SAR of their own money does not come back.
     */
    public function test_with_the_switch_off_a_cancellation_gives_back_the_conversion_of_today_and_not_what_was_paid(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-OFF');
        $this->assertSame(['375.00', 'SAR'], $this->whatWasPaid('TXN-CANCEL-OFF'), 'the gateway took the order\'s amount at the rate of the day of the sale');

        $this->theRateOfBecomes('SAR', self::RATE_AT_THE_CANCELLATION);
        $this->cancelItThroughTheAdminScreen($orderId)->assertOk();

        $credits = $this->theWalletCreditsOf($customer);
        $this->assertCount(1, $credits, 'the cancellation paid the wallet back once');
        $this->assertEqualsWithDelta($this->theStoredAmountOf($orderId), (float) $credits[0]['credit'], 0.000001, 'the stored amount, as it always was');
        $this->assertEqualsWithDelta(300.0, (float) $credits[0]['credit'] * self::RATE_AT_THE_CANCELLATION, 0.000001, 'which is 300.00 SAR of a 375.00 SAR payment');
    }

    /**
     * And the switch cannot start paying refunds by itself: under the rule in force as shipped, a card-paid order's cancellation writes
     * nothing at all, with the payout on exactly as with it off. What the payout decides is the FIGURE, never whether there is one.
     */
    public function test_the_rule_as_shipped_writes_nothing_whether_the_payout_is_on_or_off(): void
    {
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY]);
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-SHIPPED');

        $this->turnTheOriginalPaymentPayoutOn();
        $this->cancelItThroughTheAdminScreen($orderId);

        $this->assertSame([], $this->theWalletCreditsOf($customer), 'the rule in force refunds a POS wallet sale and nothing else');
    }

    /** Nor does the owner's answer to it reach this order: what a gateway took goes back the way it came in, and a person sends it. */
    public function test_option_c_leaves_a_gateways_payment_to_a_person_whether_the_payout_is_on_or_off(): void
    {
        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY]);
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-OPTION-C');

        $this->turnTheOriginalPaymentPayoutOn();
        $this->cancelItThroughTheAdminScreen($orderId)->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([], $this->theWalletCreditsOf($customer));
    }

    // ---- the switch on: what the buyer actually paid ---------------------------------------------------------------------------------

    /** The figure the mechanism exists for: the buyer gets back the 375.00 SAR they handed over, not today's conversion of 100. */
    public function test_a_cancellation_after_the_rate_moved_gives_back_exactly_what_the_buyer_paid(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-ON');
        $this->turnTheOriginalPaymentPayoutOn();

        $this->theRateOfBecomes('SAR', self::RATE_AT_THE_CANCELLATION);
        $this->cancelItThroughTheAdminScreen($orderId);

        $credits = $this->theWalletCreditsOf($customer);
        $this->assertCount(1, $credits);
        $this->assertEqualsWithDelta(375.0, (float) $credits[0]['credit'] * self::RATE_AT_THE_CANCELLATION, 0.000001, 'exactly the 375.00 SAR that was paid');
        $this->assertEqualsWithDelta(125.0, (float) $credits[0]['credit'], 0.000001, 'which is 125 in the amounts balances are kept in, not the 100 the stored amount converts to today');
    }

    /** A cancellation of an order with no gateway record to work from keeps the figure it has always given back. */
    public function test_a_cancellation_of_an_order_with_no_payment_record_keeps_the_old_figure(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-NO-RECORD');
        $this->turnTheOriginalPaymentPayoutOn();
        DB::table('payment_requests')->where('transaction_id', 'TXN-CANCEL-NO-RECORD')->update(['is_paid' => 0]);

        $this->theRateOfBecomes('SAR', self::RATE_AT_THE_CANCELLATION);
        $this->cancelItThroughTheAdminScreen($orderId);

        $credits = $this->theWalletCreditsOf($customer);
        $this->assertCount(1, $credits);
        $this->assertEqualsWithDelta($this->theStoredAmountOf($orderId), (float) $credits[0]['credit'], 0.000001, 'a payment that was never marked paid is not worked from');
    }

    /** And while per-company payment accounts are off, which is how the platform ships, the payout decides nothing at all. */
    public function test_the_payout_decides_nothing_while_per_company_payment_accounts_are_off(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-NO-ACCOUNTS');
        $this->turnTheOriginalPaymentPayoutOn();
        config(['gcc.storefronts.payment_accounts.enabled' => false]);
        $this->forgetWhatWasRemembered();

        $this->theRateOfBecomes('SAR', self::RATE_AT_THE_CANCELLATION);
        $this->cancelItThroughTheAdminScreen($orderId);

        $credits = $this->theWalletCreditsOf($customer);
        $this->assertCount(1, $credits);
        $this->assertEqualsWithDelta($this->theStoredAmountOf($orderId), (float) $credits[0]['credit'], 0.000001, 'both switches have to be on before the figure moves');
    }

    // ---- paying the same payment back twice ---------------------------------------------------------------------------------------

    /**
     * The property that makes an automatic cancellation refund safe to switch on at all: a payment already given back is not given back
     * again. The refund desk pays the whole order, the order is then cancelled, and the cancellation owes nothing, because the share of
     * the payment that is left is nothing.
     */
    public function test_a_cancellation_after_the_payment_was_already_given_back_gives_back_nothing(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-TWICE-ON');
        $this->turnTheOriginalPaymentPayoutOn();
        $this->refundTheWholeOrderThroughTheDesk($customer, $orderId);
        $paidBack = $this->theWalletCreditsOf($customer);
        $this->assertCount(1, $paidBack, 'the desk gave the payment back once');

        $this->cancelItThroughTheAdminScreen($orderId);

        $this->assertCount(1, $this->theWalletCreditsOf($customer), 'and cancelling the same order gives nothing further back');
    }

    /**
     * And a payment the desk has given back in PART comes back whole and once, however unevenly it was split: the cancellation is handed
     * what the desk has not given back, the payout takes the desk's part off the payment itself, and the part is not taken off twice.
     */
    public function test_a_part_the_desk_gave_back_and_the_rest_a_cancellation_does_add_up_to_the_payment(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-PARTLY');
        $this->turnTheOriginalPaymentPayoutOn();
        $this->theRateOfBecomes('SAR', self::RATE_AT_THE_CANCELLATION);
        $this->askForRefund($customer, 'SA', (int) DB::table('order_details')->where('order_id', $orderId)->value('id'));
        DB::table('refund_requests')->where('order_id', $orderId)->update(['amount' => 33.33]);
        $this->refundItThroughTheAdminScreen((int) DB::table('refund_requests')->where('order_id', $orderId)->value('id'))->assertOk();

        $this->cancelItThroughTheAdminScreen($orderId)->assertOk();

        $riyals = array_map(
            static fn (array $credit): float => round((float) $credit['credit'] * self::RATE_AT_THE_CANCELLATION, 6),
            $this->theWalletCreditsOf($customer),
        );
        $this->assertSame([124.99, 250.01], $riyals, 'the 375.00 SAR that was paid, in the two parts it went back in');
    }

    /**
     * The same sequence with the switch off. It used to credit the whole order a SECOND time, into a wallet that already had the payment,
     * and this test held that figure down as what the platform gave. Nobody owed it: what the desk has given back comes off first now,
     * whatever the switches say (e:331).
     */
    public function test_with_the_switch_off_the_same_order_is_paid_back_once_too(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-TWICE-OFF');
        $this->refundTheWholeOrderThroughTheDesk($customer, $orderId);
        $this->assertCount(1, $this->theWalletCreditsOf($customer));

        $this->cancelItThroughTheAdminScreen($orderId);

        $credits = $this->theWalletCreditsOf($customer);
        $this->assertCount(1, $credits, 'the cancellation found nothing left to give back');
        $this->assertEqualsWithDelta($this->theStoredAmountOf($orderId), (float) $credits[0]['credit'], 0.000001, 'one order, for one payment');
    }

    /**
     * The same property under the rule the platform SHIPS with, which refunds a POS sale paid with the wallet and nothing else.
     *
     * A sale whose money has already gone back used to be credited its whole amount a second time under that rule, which asked nothing at
     * all about the amount. Nothing further is owed and nothing is written: not a second payment, and not a ledger row worth zero either.
     * With both switches off the same is held in {@see ACancelledCounterSaleGivesBackTodaysFigureTest}.
     */
    public function test_a_till_sale_already_given_back_is_not_credited_again_under_the_rule_as_shipped(): void
    {
        [$customer, $orderId] = $this->aPaidSaudiOrder('TXN-CANCEL-TILL');
        DB::table('orders')->where('id', $orderId)->update([
            'order_type' => 'POS', 'payment_method' => 'wallet', 'currency_code' => 'SAR', 'currency_rate' => self::RATE_AT_THE_SALE,
        ]);
        $this->turnTheOriginalPaymentPayoutOn();
        $this->refundTheWholeOrderThroughTheDesk($customer, $orderId);
        $this->assertCount(1, $this->theWalletCreditsOf($customer), 'the desk gave the sale back once');

        config(['gcc.refunds.when_a_cancellation_refunds_the_wallet' => WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY]);
        $this->cancelItThroughTheAdminScreen($orderId);

        $this->assertCount(1, $this->theWalletCreditsOf($customer), 'and cancelling it writes nothing at all, not even a row worth nothing');
    }
}
