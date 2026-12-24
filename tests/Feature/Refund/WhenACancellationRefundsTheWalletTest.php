<?php

namespace Tests\Feature\Refund;

use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * E-13's last criterion, finding E04-F10: whether an admin cancelling a wallet-paid order pays the customer back.
 *
 * Today a POS sale paid with the wallet refunds itself and anything else does not, and only the POS half had ever been pinned, so the
 * half that IS the finding -- a customer whose money stays with the platform until a person remembers -- could have moved without a test
 * noticing. It is pinned here. Which answer is right is the owner's: automatic means an operator's click moves money, manual means a
 * forgotten refund is never made (docs/gcc/OPEN-FINANCIAL-DECISIONS.md section 3). So the two other answers are proved reachable by one
 * setting, with their references and their idempotency, and the default adopts none of them.
 *
 * Every refund here is written by the real admin controller through the real wallet writer, not by a fixture. The ORDER is a fixture, and
 * once was one no checkout writes: it said `wallet` and held a `paid_amount`, where both checkouts say `pay_by_wallet` and leave the paid
 * amount at 0. The rule was green against it and gave nothing back on a real order (e:331). So the rows below are the ones the checkouts
 * leave, and what an order gives back is measured on orders they really wrote, in {@see ACancelledWalletOrderReturnsItsDebitTest}.
 */
class WhenACancellationRefundsTheWalletTest extends TestCase
{
    use RestoresLanguageFiles;

    private const CARD = 'ssl_commerz';

    /** What the website's and the app's checkouts write. A till writes `wallet`. */
    private const WALLET_AT_A_CHECKOUT = 'pay_by_wallet';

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

    /** An order the customer has actually paid for, which its payment status says and nothing else: what the options newly cover is paid money. */
    private function paidOrder(string $orderType, string $paymentMethod): void
    {
        RefundFlows::seedOrderLine(orderStatus: 'confirmed', orderType: $orderType, paymentMethod: $paymentMethod);
    }

    /** @return list<string> */
    private static function everyRule(): array
    {
        return [
            WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY,
            WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION,
            WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY,
        ];
    }

    private function refundsWritten(): array
    {
        return DB::table('wallet_transactions')->where('transaction_type', 'order_refund')->get()->all();
    }

    public function test_the_rule_in_force_is_todays_behaviour_until_the_owner_chooses(): void
    {
        $this->assertSame(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY, WhenACancellationRefundsTheWallet::rule());
    }

    /** A typo in the environment cannot start moving money by itself. */
    public function test_an_unrecognised_rule_is_read_as_todays_behaviour(): void
    {
        $this->underRule('refund_everything_always');

        $this->assertSame(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY, WhenACancellationRefundsTheWallet::rule());
    }

    public function test_today_a_pos_wallet_cancel_pays_the_customer_back(): void
    {
        $this->paidOrder(orderType: 'POS', paymentMethod: 'wallet');

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }

    /**
     * The finding, pinned: the same money, paid the same way, on an order that did not come from the counter, stays with the platform.
     * This test is what makes answering the question a visible change rather than a silent one.
     */
    public function test_today_a_non_pos_wallet_cancel_leaves_the_debit_with_the_platform(): void
    {
        $this->paidOrder(orderType: 'default_type', paymentMethod: self::WALLET_AT_A_CHECKOUT);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([], $this->refundsWritten(), 'nothing is credited, and a person has to refund it by hand');
        $this->assertSame(0.0, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }

    public function test_option_a_pays_back_a_non_pos_cancellation_of_a_paid_order(): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        $this->paidOrder(orderType: 'default_type', paymentMethod: self::CARD);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame('order_cancel_' . RefundFlows::ORDER_ID, $this->refundsWritten()[0]->reference);
    }

    /** Both words mean the wallet: the one the checkouts write, which the rule was blind to, and the one it asked for. */
    #[TestWith([self::WALLET_AT_A_CHECKOUT])]
    #[TestWith(['wallet'])]
    public function test_option_c_pays_back_a_wallet_payment(string $paymentMethod): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        $this->paidOrder(orderType: 'default_type', paymentMethod: $paymentMethod);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
        $this->assertSame('order_cancel_' . RefundFlows::ORDER_ID, $this->refundsWritten()[0]->reference);
    }

    /** A card payment has to go back the way it came in, and so does cash. */
    #[TestWith([self::CARD])]
    #[TestWith(['cash_on_delivery'])]
    #[TestWith(['offline_payment'])]
    public function test_option_c_leaves_any_other_payment_to_a_person(string $paymentMethod): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
        $this->paidOrder(orderType: 'default_type', paymentMethod: $paymentMethod);

        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame([], $this->refundsWritten());
    }

    /** Whatever the rule: an order nobody paid for has nothing to pay back, and a zero ledger row is not an audit trail. */
    public function test_neither_option_refunds_an_order_nothing_was_paid_on(): void
    {
        $unpaid = ['customer_id' => RefundFlows::CUSTOMER_ID, 'payment_status' => 'unpaid', 'order_type' => 'default_type', 'order_amount' => 100.0];

        foreach (self::everyRule() as $rule) {
            $this->underRule($rule);
            foreach ([self::CARD, self::WALLET_AT_A_CHECKOUT] as $paymentMethod) {
                $order = $unpaid + ['payment_method' => $paymentMethod];
                $this->assertSame(0.0, WhenACancellationRefundsTheWallet::storedAmountFor($order), "nothing is refunded under {$rule}");
            }
        }
    }

    /**
     * A guest order has no wallet to pay into. It is `is_guest` that says so and not an empty customer: a guest's order carries the guest's
     * own number there, and a customer may have the same one.
     */
    #[TestWith([['customer_id' => 0, 'is_guest' => 0]])]
    #[TestWith([['customer_id' => RefundFlows::CUSTOMER_ID, 'is_guest' => 1]])]
    public function test_no_rule_refunds_a_guest_order(array $whose): void
    {
        $guest = $whose + ['payment_method' => 'wallet', 'payment_status' => 'paid', 'order_type' => 'POS', 'order_amount' => 100.0];

        foreach (self::everyRule() as $rule) {
            $this->underRule($rule);
            $this->assertSame(0.0, WhenACancellationRefundsTheWallet::storedAmountFor($guest), "no wallet is credited under {$rule}");
        }
    }

    /** Only a cancellation refunds anything. Moving an order anywhere else is not a refund under any rule. */
    #[TestWith(['processing'])]
    #[TestWith(['failed'])]
    #[TestWith(['delivered'])]
    public function test_no_rule_refunds_a_status_that_is_not_a_cancellation(string $status): void
    {
        $this->paidOrder(orderType: 'POS', paymentMethod: 'wallet');

        foreach (self::everyRule() as $rule) {
            $this->underRule($rule);
            RefundFlows::changeOrderStatus(status: 'confirmed');
            RefundFlows::changeOrderStatus(status: $status);
            $this->assertSame([], $this->refundsWritten(), "moving it to {$status} pays nothing back under {$rule}");
        }
    }

    /**
     * `paid_amount` is what a TILL was handed. No checkout writes it, so it is no measure of what an order was paid: read as one, it made a
     * real order give back nothing, and here it would make this one give back 40 of the 100 its customer paid.
     */
    public function test_no_rule_reads_the_paid_amount(): void
    {
        $this->paidOrder(orderType: 'default_type', paymentMethod: self::WALLET_AT_A_CHECKOUT);
        DB::table('orders')->where('id', RefundFlows::ORDER_ID)->update(['paid_amount' => 40]);
        $order = (array) DB::table('orders')->where('id', RefundFlows::ORDER_ID)->first();

        foreach ([WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION, WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY] as $rule) {
            $this->underRule($rule);
            $this->assertSame(RefundFlows::ORDER_AMOUNT, WhenACancellationRefundsTheWallet::storedAmountFor($order), "under {$rule}");
        }
    }

    /** The reference is keyed on what the order is, never on the rule, so changing the rule cannot make one cancellation look like two. */
    public function test_the_reference_a_refund_carries_does_not_depend_on_the_rule(): void
    {
        $pos = ['id' => 7, 'order_type' => 'POS'];
        $other = ['id' => 7, 'order_type' => 'default_type'];

        foreach (self::everyRule() as $rule) {
            $this->underRule($rule);
            $this->assertSame('pos_order_cancel_7', WhenACancellationRefundsTheWallet::referenceFor($pos));
            $this->assertSame('order_cancel_7', WhenACancellationRefundsTheWallet::referenceFor($other));
            $this->assertSame(['pos_order_cancel_7', 'order_cancel_7'], WhenACancellationRefundsTheWallet::referencesOf(7), 'both are looked for');
        }
    }

    /** And the property that makes an automatic refund safe at all: one cancellation pays once, under an option as under today's rule. */
    public function test_a_second_cancellation_pays_nothing_more_under_an_option(): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        $this->paidOrder(orderType: 'default_type', paymentMethod: self::CARD);

        RefundFlows::changeOrderStatus(status: 'canceled');
        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertCount(1, $this->refundsWritten());
        $this->assertSame(RefundFlows::ORDER_AMOUNT, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }

    /** @return iterable<string, array{0: string, 1: string, 2: float}> the rule, how the order was paid, and what the platform holds of it afterwards */
    public static function whatEachRuleLeavesHeld(): iterable
    {
        yield 'as shipped, a person gives it back' => [WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY, self::WALLET_AT_A_CHECKOUT, RefundFlows::ORDER_AMOUNT];
        yield 'option C gives a wallet payment back' => [WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY, self::WALLET_AT_A_CHECKOUT, 0.0];
        yield 'option C leaves a card payment to a person' => [WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY, self::CARD, RefundFlows::ORDER_AMOUNT];
        yield 'option A gives a card payment back' => [WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION, self::CARD, 0.0];
    }

    #[DataProvider('whatEachRuleLeavesHeld')]
    public function test_what_goes_back_to_the_customer_is_not_held_for_a_delivery_any_more(string $rule, string $paymentMethod, float $held): void
    {
        $this->underRule($rule);
        $this->paidOrder(orderType: 'default_type', paymentMethod: $paymentMethod);
        RefundFlows::holdItsMoney();
        DB::table('admin_wallets')->updateOrInsert(['admin_id' => 1], ['pending_amount' => RefundFlows::ORDER_AMOUNT]);

        RefundFlows::changeOrderStatus(status: 'canceled');
        RefundFlows::changeOrderStatus(status: 'canceled');

        $this->assertSame($held, (float) DB::table('admin_wallets')->where('admin_id', 1)->value('pending_amount'));
        $this->assertSame(RefundFlows::ORDER_AMOUNT - $held, WalletTables::walletBalance(RefundFlows::CUSTOMER_ID));
    }
}
