<?php

namespace Tests\Feature\Refund;

use App\Services\RefundStatusService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * The admin refund, return-amount and order-status flows, each run twice one after the other.
 *
 * Every test name starts with test_current_behaviour: it pins what the code does today. A pass says the check-then-write guard
 * holds for a repeat that arrives after the first write committed. It does not say the guard holds for two requests that
 * OVERLAP: those races are RF-01, RF-03, RF-04 and IDEM-08, and they are proven -- not pending -- in
 * tests/Feature/Concurrency/RefundConcurrencyTest.php, which races four processes against the claims in
 * `App\Services\Refund\RefundClaims` and passes on MySQL 8.0, MariaDB 11.4.2 and MariaDB 10.11.14. It skips only where a run
 * has no real engine, since SQLite in memory is private to one process. What was left to the owner is the intended behaviour, E-13,
 * and not any of those four races; each finding is in docs/wallet/refund-loyalty-idempotency-proposals.md, and what a cancellation
 * gives back has since been answered (docs/gcc/DECISIONS.md, financial decision 3).
 */
class RefundSequentialGuardCharacterizationTest extends TestCase
{
    use RestoresLanguageFiles;

    private string $languageFilesBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberLanguageFiles();
        $this->languageFilesBefore = $this->languageFilesFingerprint();
        RefundFlows::createTables();
        RefundFlows::seedSettingsAndCustomer();
        Event::fake();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->assertSame($this->languageFilesBefore, $this->languageFilesFingerprint(), 'resources/lang must be unchanged');
        parent::tearDown();
    }

    /** RF-01, sequential half. See docs/wallet/refund-loyalty-idempotency-proposals.md#rf-01. */
    public function test_current_behaviour_a_second_refunded_status_is_rejected_so_the_wallet_is_credited_and_the_points_debited_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();

        $first = RefundFlows::markRefunded();
        $second = RefundFlows::markRefunded();

        $this->assertArrayHasKey('message', $first);
        $this->assertArrayHasKey('error', $second);
        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->count());
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame(1, DB::table('loyalty_point_transactions')->where('transaction_type', 'refund_order')->count());
        $this->assertSame(RefundFlows::OPENING_POINTS - RefundFlows::LINE_REWARD_POINTS, LoyaltyTables::loyaltyPointsOf(RefundFlows::CUSTOMER_ID));
        $this->assertSame(1, DB::table('refund_transactions')->count());
    }

    /** @return iterable<string, array{0: string, 1: string}> who sold the goods, and the wallets what is given back is taken from */
    public static function whoeverPaysForARefund(): iterable
    {
        yield 'the platform' => ['admin', 'admin_wallets'];
        yield 'a shop' => ['seller', 'seller_wallets'];
    }

    /** What the customer gets back leaves the earnings of whoever sold: while there is no wallet to take it from, nothing is given back. */
    #[DataProvider('whoeverPaysForARefund')]
    public function test_a_refund_that_can_be_taken_from_no_wallet_is_not_paid(string $soldBy, string $wallets): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1, sellerIs: $soldBy);
        RefundFlows::seedRefundRequest();
        DB::table($wallets)->delete();

        $this->assertThrows(static fn () => RefundFlows::markRefunded(), ModelNotFoundException::class);

        $this->assertSame('approved', DB::table('refund_requests')->value('status'));
        $this->assertSame([0, 0], [DB::table('wallet_transactions')->count(), DB::table('refund_transactions')->count()]);
        $this->assertSame(0.0, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame(RefundFlows::OPENING_POINTS, LoyaltyTables::loyaltyPointsOf(RefundFlows::CUSTOMER_ID));
    }

    /**
     * RF-02, now closed for the wallet credit: it names the refund it pays. The points debit still carries the order id, which is what the
     * loyalty ledger has always been keyed by and is a separate decision (the refund is reachable from the order).
     */
    public function test_the_refund_credit_names_its_refund_and_the_points_debit_the_order(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'delivered', sellerId: 1);
        RefundFlows::seedRefundRequest();

        RefundFlows::markRefunded();

        $this->assertSame(
            RefundStatusService::REFUND_REFERENCE_PREFIX . RefundFlows::REFUND_ID,
            DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->value('reference'),
        );
        $this->assertSame((string) RefundFlows::ORDER_ID, (string) DB::table('loyalty_point_transactions')->where('transaction_type', 'refund_order')->value('reference'));
    }

    /**
     * RF-03, sequential half. See docs/wallet/refund-loyalty-idempotency-proposals.md#rf-03.
     *
     * The controller compares the posted amount to the stored one with !==, which only matches when the driver returns the
     * decimal as a string, as MySQL does. Stringified fetches make SQLite answer the same way here.
     */
    public function test_current_behaviour_a_resubmitted_return_amount_is_rejected_so_the_wallet_is_credited_once(): void
    {
        DB::connection()->getPdo()->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: RefundFlows::RETURN_AMOUNT);
        $amount = RefundFlows::storedReturnAmount();

        RefundFlows::returnAmountToWallet(amount: $amount);
        RefundFlows::returnAmountToWallet(amount: $amount);

        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'return_order_amount_by_admin')->count());
        $this->assertSame(RefundFlows::RETURN_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame(0.0, (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('edit_return_amount'));
    }

    /**
     * **RF-07, implemented on this branch and NOT YET APPROVED.** This test pinned the defect and now pins the change,
     * because a characterisation that still passes after the behaviour moved characterises nothing.
     *
     * What it pinned: `$validated['amount'] !== $order['edit_return_amount']` is a strict comparison between an HTTP
     * value and a money column, so a driver that returns a NUMBER refused even the exact amount. This test forced
     * that case by running on SQLite, where a decimal comes back as a number; its sibling above forces the other
     * half with `PDO::ATTR_STRINGIFY_FETCHES`.
     *
     * What it pins now: the amount is accepted and the return is made, because the comparison is
     * `DecimalAmount::same()` -- exact decimal text, trailing fraction zeros dropped, no float and no assumed scale.
     *
     * **The decision is still the owner's and this branch must not merge before it.** RF-07's register entry says
     * "approve a numeric comparison. It changes which requests are accepted, so it is a refund rule change", and the
     * rule implemented here is NOT quite the one proposed there: the proposal says "rounded to the store's
     * decimals", and this rounds to nothing at all, because the Kuwaiti dinar has three decimals and a rule rounded
     * to two would call 1.234 and 1.235 KWD the same money on a six-market platform. Both readings are in
     * docs/wallet/refund-loyalty-idempotency-proposals.md#rf-07 for the owner to choose between.
     *
     * Reverting is one line in each of two controllers, and this test turns red first if anyone does.
     */
    public function test_rf07_the_exact_return_amount_is_accepted_when_the_driver_returns_a_number(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('A decimal column comes back as a string from MySQL and MariaDB, so the case needs a driver that returns a number (SQLite does).');
        }
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: RefundFlows::RETURN_AMOUNT);

        RefundFlows::returnAmountToWallet(amount: RefundFlows::storedReturnAmount());

        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'return_order_amount_by_admin')->count(), 'the exact amount is the amount owed, whatever the driver returns it as');
        $this->assertSame(0.0, (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('edit_return_amount'), 'and the return is cleared');
        $this->assertSame(RefundFlows::RETURN_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID), 'with the stored amount credited, not the posted spelling');
    }

    /** And an amount that is NOT the one owed is still refused, on the same driver: the rule is looser about spelling, not about money. */
    public function test_rf07_a_different_return_amount_is_still_refused_when_the_driver_returns_a_number(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('The companion of the test above, and it needs the same driver behaviour.');
        }
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', editReturnAmount: RefundFlows::RETURN_AMOUNT);

        RefundFlows::returnAmountToWallet(amount: (string) (RefundFlows::RETURN_AMOUNT + 0.01));

        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'nothing was paid');
        $this->assertSame(RefundFlows::RETURN_AMOUNT, (float) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('edit_return_amount'), 'and the return is still owed');
    }

    /** IDEM-08, sequential half. See docs/wallet/refund-loyalty-idempotency-proposals.md#idem-08. */
    public function test_current_behaviour_a_second_delivered_status_after_reward_delivered_writes_one_order_place_row(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed');

        RefundFlows::changeOrderStatus(status: 'delivered');
        RefundFlows::changeOrderStatus(status: 'delivered');

        $this->assertSame(1, DB::table('loyalty_point_transactions')->where('transaction_type', 'order_place')->count());
        $this->assertSame(1, (int) DB::table('order_details_rewards')->where('order_id', RefundFlows::ORDER_ID)->value('reward_delivered'));
    }

    /**
     * LF-6 as it stands: the delivery credit is recomputed from the order total, not taken from the line's recorded reward_amount.
     * See docs/wallet/refund-loyalty-idempotency-proposals.md#lf-6.
     */
    public function test_current_behaviour_the_delivery_credit_is_recomputed_from_the_order_total_not_the_recorded_line_points(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed');

        RefundFlows::changeOrderStatus(status: 'delivered');

        $credited = (float) DB::table('loyalty_point_transactions')->where('transaction_type', 'order_place')->value('credit');
        $this->assertSame(10.0, $credited, 'an order total of 100 at 10 points per 100 earns 10 points');
        $this->assertNotSame(RefundFlows::LINE_REWARD_POINTS, $credited, 'the recorded line reward was 20 points');
    }

    /** RF-04, sequential half. See docs/wallet/refund-loyalty-idempotency-proposals.md#rf-04. */
    public function test_current_behaviour_a_second_pos_cancel_finds_the_pos_order_cancel_reference_and_credits_once(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: 'POS', paymentMethod: 'wallet');

        RefundFlows::changeOrderStatus(status: 'canceled');
        RefundFlows::changeOrderStatus(status: 'canceled');

        $refunds = DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->get();
        $this->assertCount(1, $refunds);
        $this->assertSame('pos_order_cancel_' . RefundFlows::ORDER_ID, $refunds->first()->reference);
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }

    /**
     * RF-04 again, with a move between the two. The claim alone turned the repeat above away, because the order already stood at `canceled`;
     * put back to `confirmed` in between, the second cancel wins a claim of its own, and it paid the sale back a second time until the
     * ledger was asked for the reference as well (e:331).
     */
    public function test_current_behaviour_a_pos_cancel_after_the_order_was_reopened_finds_the_reference_and_credits_nothing_more(): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: 'POS', paymentMethod: 'wallet');

        RefundFlows::changeOrderStatus(status: 'canceled');
        RefundFlows::reopenedBeforeItWasRefused();
        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame('canceled', DB::table('orders')->where('id', RefundFlows::ORDER_ID)->value('order_status'));
        $this->assertSame(['pos_order_cancel_' . RefundFlows::ORDER_ID], DB::table('wallet_transactions')->pluck('reference')->all());
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }

    private function languageFilesFingerprint(): string
    {
        return (string) shell_exec('git -C ' . escapeshellarg(base_path()) . ' status --porcelain -- resources/lang');
    }
}
