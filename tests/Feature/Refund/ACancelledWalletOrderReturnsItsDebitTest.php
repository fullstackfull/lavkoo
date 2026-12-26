<?php

namespace Tests\Feature\Refund;

use App\Models\Admin;
use App\Models\User;
use App\Services\Refund\WhenACancellationRefundsTheWallet;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Refund\CancelsPlacedOrders;
use Tests\Support\Refund\RefundFlows;
use Tests\Support\Wallet\WalletTables;

/**
 * e:331: "An admin-cancelled non-POS wallet-paid order returns its debit exactly once", on orders the application itself wrote.
 *
 * Every order here is paid from the wallet at the checkout the app calls and cancelled through the route a panel posts to. The measure is
 * the customer's own: the wallet ends where it stood before the checkout, and one ledger row says why.
 *
 * It has to be driven, because the rule was built and proved against a row no checkout writes. A website order says `pay_by_wallet` and
 * holds a `paid_amount` of 0; the rule asked for `wallet` and gave back the paid amount, so on a real order it answered nothing, under all
 * three of its settings, while its own tests were green.
 *
 * Option C is the owner's answer and ships off, so each test names the rule it is about.
 */
class ACancelledWalletOrderReturnsItsDebitTest extends ApiAddressTestCase
{
    use CancelsPlacedOrders;

    private const OPENING = 1000.0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        $this->buildWhatACancellationReads();
        $this->shopSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->underRule(WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY);
    }

    protected function tearDown(): void
    {
        $this->dropWhatACancellationReads();

        parent::tearDown();
    }

    private function aCustomer(): User
    {
        return $this->makeCustomer(['wallet_balance' => self::OPENING]);
    }

    private function walletOf(User $customer): float
    {
        return WalletTables::walletBalance($customer->id);
    }

    /**
     * One order of 100, paid from the wallet at the checkout.
     *
     * @return array{0: User, 1: int}
     */
    private function anOrderPaidFromTheWallet(): array
    {
        $customer = $this->aCustomer();
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 100);
        [$order] = $this->payFromTheWallet($customer);
        $this->assertSame(self::OPENING - 100, $this->walletOf($customer), 'the checkout took the order out of the wallet');

        return [$customer, $order];
    }

    /** What an operator's edit of a paid order leaves behind: the money it now lacks, or the money it now has too much of. */
    private function anEditLeaves(int $order, float $due = 0.0, float $return = 0.0): void
    {
        DB::table('orders')->where('id', $order)->update(['edited_status' => 1, 'edit_due_amount' => $due, 'edit_return_amount' => $return]);
        DB::table('order_edit_histories')->insert([
            'u_id' => fake()->uuid(), 'order_id' => $order, 'edit_by' => 'admin',
            'order_amount' => (float) DB::table('orders')->where('id', $order)->value('order_amount') + $due - $return,
            'order_due_amount' => $due, 'order_due_payment_status' => $due > 0 ? 'unpaid' : null,
            'order_return_amount' => $return, 'order_return_payment_status' => $return > 0 ? 'pending' : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The customer pays what an edit left owing from their wallet, in the app. */
    private function theDueIsPaidFromTheWallet(User $customer, int $order): void
    {
        $this->asCustomer($customer)
            ->postJson('/api/v1/edit-order/due-payment-by-wallet', ['order_id' => $order, 'payment_method' => 'wallet'])->assertOk();
    }

    /** The administrator gives an edit's return back, through the form of the order's page. */
    private function theReturnIsGivenBack(int $order, float $amount, string $method): void
    {
        $this->actingAs(Admin::findOrFail(1), 'admin')->post('/admin/orders/customer-return-amount', [
            'order_id' => $order, 'amount' => $amount, 'order_return_payment_method' => $method, 'order_return_payment_note' => 'given back',
        ])->assertRedirect();
        $this->assertSame(1, DB::table('order_edit_histories')->where('order_id', $order)->where('order_return_payment_status', 'returned')->count());
    }

    /** The refund desk gives part of an order back, through the screen it decides on. */
    private function theDeskRefunds(User $customer, int $order, float $amount, string $method): void
    {
        $refund = DB::table('refund_requests')->insertGetId([
            'order_id' => $order, 'order_details_id' => DB::table('order_details')->where('order_id', $order)->value('id'),
            'customer_id' => $customer->id, 'product_id' => 11, 'status' => 'approved', 'amount' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->refundItThroughTheAdminScreen($refund, paymentMethod: $method)->assertOk()->assertJsonMissingPath('error');
        $this->assertSame('refunded', DB::table('refund_requests')->where('id', $refund)->value('status'));
    }

    // ---- the criterion ------------------------------------------------------------------------------------------------------------------

    /** The row a checkout writes, which the rule used to be blind to in both of the columns it asked. */
    public function test_a_checkout_writes_the_order_the_rule_has_to_recognise(): void
    {
        [, $order] = $this->anOrderPaidFromTheWallet();

        $row = DB::table('orders')->where('id', $order)->first(['payment_method', 'payment_status', 'order_type', 'order_amount', 'paid_amount']);

        $this->assertSame(['pay_by_wallet', 'paid', 'default_type'], [$row->payment_method, $row->payment_status, $row->order_type]);
        $this->assertSame([100.0, 0.0], [(float) $row->order_amount, (float) $row->paid_amount], 'an order paid in full says nothing was paid on it');
    }

    /** @return array<string, array{0: string}> */
    public static function eitherPanel(): array
    {
        return ['the admin panel' => ['moveAsTheAdministrator'], 'the vendor panel' => ['moveAsTheSeller']];
    }

    #[DataProvider('eitherPanel')]
    public function test_cancelling_it_puts_the_wallet_back_where_it_stood_with_one_row(string $cancelledFrom): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();

        $this->$cancelledFrom($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame('canceled', DB::table('orders')->where('id', $order)->value('order_status'));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
        $this->assertSame([['order_cancel_' . $order, 100.0]], $this->givenBackTo($customer));
    }

    /** And as it ships, the same cancellation still leaves the debit to a person. */
    #[DataProvider('eitherPanel')]
    public function test_as_shipped_nothing_comes_back_by_itself(string $cancelledFrom): void
    {
        $this->underRule(WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();

        $this->$cancelledFrom($order, 'canceled')->assertOk()->assertExactJson(['status' => 1, 'message' => translate('status_change_successfully')]);

        $this->assertSame(self::OPENING - 100, $this->walletOf($customer));
        $this->assertSame([], $this->givenBackTo($customer));
    }

    /**
     * An order an operator had reopened and cancels again is claimed twice, and each claim is one nobody else holds. What says it has been paid
     * is the ledger.
     */
    #[DataProvider('bothOptions')]
    public function test_cancelling_it_again_after_reopening_it_pays_nothing_more(string $rule): void
    {
        $this->underRule($rule);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);
        RefundFlows::reopenedBeforeItWasRefused($order);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame(self::OPENING, $this->walletOf($customer));
        $this->assertCount(1, $this->givenBackTo($customer));
    }

    // ---- one debit for a whole checkout ----------------------------------------------------------------------------------------------------

    /** @return array<string, array{prices: array{0: float, 1: float}, debit: float, shares: array{0: float, 1: float}}> */
    public static function twoShopsOneDebit(): array
    {
        return [
            'nothing to round' => ['prices' => [100.0, 50.0], 'debit' => 150.0, 'shares' => [100.0, 50.0]],
            'both rounded down, their sum up' => ['prices' => [10.013, 20.014], 'debit' => 30.03, 'shares' => [10.01, 20.02]],
            'both rounded up, their sum once' => ['prices' => [0.335, 0.335], 'debit' => 0.67, 'shares' => [0.34, 0.33]],
            'two thirds of a cent apart' => ['prices' => [33.333, 66.666], 'debit' => 100.0, 'shares' => [33.33, 66.67]],
        ];
    }

    /**
     * Two shops' goods are two orders and one debit, rounded once. Rounding each order's own amount would give 0.68 back for a debit of
     * 0.67 and 30.02 for one of 30.03, so each order is given what it added to the rounded sum.
     *
     * @param array{0: float, 1: float} $prices
     * @param array{0: float, 1: float} $shares
     */
    #[DataProvider('twoShopsOneDebit')]
    public function test_the_orders_of_one_checkout_give_back_its_one_debit(array $prices, float $debit, array $shares): void
    {
        $customer = $this->aCustomer();
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: $prices[0]);
        $this->putInTheCartFromTheShopOf($customer, seller: 12, price: $prices[1]);
        [$first, $second] = $this->payFromTheWallet($customer);

        $this->assertSame([$debit, 1], [$this->debitedFrom($customer), DB::table('wallet_transactions')->count()], 'one debit for the two orders');
        $this->assertSame(
            $debit,
            round((float) DB::table('orders')->whereIn('id', [$first, $second])->sum('order_amount'), 2),
            'and it is the sum of what the two orders cost, rounded once',
        );

        // The second is cancelled first, by the seller it belongs to: what an order gives back does not wait for what becomes of the
        // other, and its share is counted on from an order that seller's panel would never show them.
        $this->moveAsTheSeller($second, 'canceled')->assertOk()->assertJsonPath('status', 1);
        $this->moveAsTheAdministrator($first, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([['order_cancel_' . $second, $shares[1]], ['order_cancel_' . $first, $shares[0]]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /**
     * An edit moves what an order costs and not what the checkout took for it, so the order beside it still gives back the share it had: a
     * third of a unit here, where counting on from the edited amount would give another figure.
     */
    public function test_an_edit_of_one_order_leaves_the_share_of_the_other_alone(): void
    {
        $customer = $this->aCustomer();
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 0.335);
        $this->putInTheCartFromTheShopOf($customer, seller: 12, price: 0.335);
        [$first, $second] = $this->payFromTheWallet($customer);
        $this->anEditLeaves($first, due: 5.006);
        $this->theDueIsPaidFromTheWallet($customer, $first);
        $this->assertSame([5.341, 0.335], [(float) $this->rowOf($first)['order_amount'], (float) $this->rowOf($second)['order_amount']]);

        $this->moveAsTheAdministrator($second, 'canceled')->assertOk()->assertJsonPath('status', 1);
        $this->moveAsTheAdministrator($first, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([['order_cancel_' . $second, 0.33], ['order_cancel_' . $first, 5.346]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /** @return array<string, array{due: float, return: float}> */
    public static function editsNobodyHasSettled(): array
    {
        return [
            'a due nobody has paid' => ['due' => 0.005, 'return' => 0.0],
            'a return nobody has given' => ['due' => 0.0, 'return' => 0.005],
        ];
    }

    /** Money an edit promises and nobody has moved is not in the order's amount yet, so it does not come out of what the checkout took. */
    #[DataProvider('editsNobodyHasSettled')]
    public function test_an_edit_nobody_has_settled_has_moved_no_money(float $due, float $return): void
    {
        $customer = $this->aCustomer();
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 0.335);
        $this->putInTheCartFromTheShopOf($customer, seller: 12, price: 0.335);
        [$first, $second] = $this->payFromTheWallet($customer);
        $this->anEditLeaves($first, due: $due, return: $return);

        $this->moveAsTheAdministrator($second, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([['order_cancel_' . $second, 0.33]], $this->givenBackTo($customer));
    }

    /** A referral discount comes off the orders and off the debit alike: orders of 90 and 45 are taken as 135, and 135 is what comes back. */
    public function test_a_referral_discount_lowers_the_debit_and_what_comes_back(): void
    {
        [$customer, $orders] = $this->twoOrdersOfAnInvitedCustomer();
        $this->assertSame(135.0, $this->debitedFrom($customer), 'the checkout took what the orders say');

        foreach ($orders as $order) {
            $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        }

        $this->assertSame([['order_cancel_' . $orders[0], 90.0], ['order_cancel_' . $orders[1], 45.0]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /** The debit was once taken before the discount, and an order of that time gives back the 150 its customer paid, on record or not. */
    #[DataProvider('whetherThePaymentIsOnRecord')]
    public function test_an_order_debited_before_its_referral_discount_gives_back_what_was_debited(bool $isOnRecord): void
    {
        [$customer, $orders] = $this->twoOrdersOfAnInvitedCustomer();
        DB::table('users')->where('id', $customer->id)->update(['wallet_balance' => self::OPENING - 150]);
        DB::table('wallet_transactions')->where('user_id', $customer->id)->update(['debit' => 150]);
        $isOnRecord
            ? DB::table('order_payment_shares')->update(['payment_amount' => 150])
            : DB::table('order_payment_shares')->delete();

        foreach ($orders as $order) {
            $this->moveAsTheAdministrator($order, 'canceled')->assertOk();
        }

        $this->assertSame([['order_cancel_' . $orders[0], 100.0], ['order_cancel_' . $orders[1], 50.0]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /** @return array<string, array{0: bool}> */
    public static function whetherThePaymentIsOnRecord(): array
    {
        return ['with the payment on record' => [true], 'placed before there was a record' => [false]];
    }

    /** @return array{0: User, 1: list<int>} */
    private function twoOrdersOfAnInvitedCustomer(): array
    {
        Schema::dropIfExists('order_payment_shares');
        (require database_path('migrations/2027_03_02_143000_create_order_payment_shares_table.php'))->up();
        $customer = $this->aCustomer();
        $this->theCustomerWasReferredFor($customer, percent: 10);
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 100);
        $this->putInTheCartFromTheShopOf($customer, seller: 12, price: 50);
        $orders = $this->payFromTheWallet($customer);

        $amounts = DB::table('orders')->whereIn('id', $orders)->orderBy('id')->get(['order_amount', 'refer_and_earn_discount']);
        $this->assertSame([90.0, 45.0], $amounts->map(static fn (object $order): float => (float) $order->order_amount)->all());
        $this->assertSame([10.0, 5.0], $amounts->map(static fn (object $order): float => (float) $order->refer_and_earn_discount)->all());

        return [$customer, $orders];
    }

    /** The invitation the checkout reads the discount from, in the table production has rather than the short one an address test needs. */
    private function theCustomerWasReferredFor(User $customer, float $percent): void
    {
        Schema::dropIfExists('referral_customers');
        (require database_path('migrations/2025_06_03_171327_create_referral_customers_table.php'))->up();
        DB::table('referral_customers')->insert([
            'user_id' => $customer->id, 'refer_by' => 1, 'is_used' => 0, 'customer_discount_amount' => $percent,
            'customer_discount_amount_type' => 'percentage', 'customer_discount_validity' => 30, 'customer_discount_validity_type' => 'day',
            'created_at' => now()->subDay(), 'updated_at' => now(),
        ]);
    }

    /**
     * The move and what it pays are one transaction whatever the settings say. A request that breaks after it has claimed the order and
     * before it has paid leaves the order where it stood, so that cancelling it again pays, instead of finding it cancelled already.
     */
    public function test_a_cancellation_that_breaks_before_it_pays_is_taken_back(): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $theConnectionIsLost = true;
        DB::listen(static function (QueryExecuted $query) use (&$theConnectionIsLost): void {
            if ($theConnectionIsLost && str_contains($query->sql, 'wallet_transactions')) {
                throw new RuntimeException('the connection was lost');
            }
        });

        $this->moveAsTheAdministrator($order, 'canceled')->assertStatus(500);

        $this->assertSame('confirmed', $this->rowOf($order)['order_status']);
        $theConnectionIsLost = false;
        $this->assertSame([], $this->givenBackTo($customer));

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([['order_cancel_' . $order, 100.0]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    // ---- an order that was edited after it was paid ----------------------------------------------------------------------------------------

    public function test_a_due_paid_from_the_wallet_comes_back_with_the_debit(): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->anEditLeaves($order, due: 20.5);
        $this->theDueIsPaidFromTheWallet($customer, $order);
        $this->assertSame(self::OPENING - 120.5, $this->walletOf($customer), 'the wallet paid twice for one order');

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, 120.5]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /** A due its customer has promised in cash does not stop a cancellation, and nobody has paid it: the wallet gets what the checkout took. */
    public function test_a_due_promised_in_cash_takes_nothing_off_what_comes_back(): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->anEditLeaves($order, due: 20.0);
        $this->asCustomer($customer)
            ->postJson('/api/v1/edit-order/due-payment-by-cod', ['order_id' => $order, 'payment_method' => 'cash_on_delivery'])->assertOk();

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([['order_cancel_' . $order, 100.0]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /** A due a gateway took has to go back the way it came in, so option C leaves it to a person and option A does not. */
    public function test_a_due_a_gateway_took_comes_back_only_under_option_a(): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->anEditLeaves($order, due: 20.0);
        customer_order_edit_pay_due_amount_success([
            'is_paid' => 1, 'payment_method' => 'ssl_commerz', 'transaction_id' => 'TXN-DUE',
            'additional_data' => json_encode(['order_id' => $order, 'order_amount' => 120.0]),
        ]);

        $this->assertSame(100.0, WhenACancellationRefundsTheWallet::storedAmountFor($this->rowOf($order)), 'what the wallet has in it');
        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        $this->assertSame(120.0, WhenACancellationRefundsTheWallet::storedAmountFor($this->rowOf($order)), 'and all it holds');

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, 120.0]], $this->givenBackTo($customer));
    }

    /** @return array<string, array{rule: string, givenBack: float}> */
    public static function whatEachOptionGivesOfAMixedOrder(): array
    {
        return [
            'option C, what the wallet added' => ['rule' => WhenACancellationRefundsTheWallet::WALLET_PAYMENTS_ONLY, 'givenBack' => 15.0],
            'option A, all of it' => ['rule' => WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION, 'givenBack' => 115.0],
        ];
    }

    /**
     * The other way round: an order paid in cash, a due of 20 its customer then paid from their wallet, and 5 of it given back to the wallet
     * when the order was edited again. The wallet has 15 in it. The hundred that was cash went into no wallet and comes back by hand.
     */
    #[DataProvider('whatEachOptionGivesOfAMixedOrder')]
    public function test_an_order_paid_in_cash_gives_the_wallet_back_what_the_wallet_added_to_it(string $rule, float $givenBack): void
    {
        $this->underRule($rule);
        $customer = $this->aCustomer();
        $order = $this->anOrderPaidInCash($customer);
        $this->anEditLeaves($order, due: 20.0);
        $this->theDueIsPaidFromTheWallet($customer, $order);
        $this->anEditLeaves($order, return: 5.0);
        $this->theReturnIsGivenBack($order, amount: 5.0, method: 'wallet');
        $this->assertSame(self::OPENING - 15, $this->walletOf($customer));

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, $givenBack]], $this->givenBackTo($customer));
    }

    /** An order of 100 to be paid on delivery, which the operator has recorded the money of. */
    private function anOrderPaidInCash(User $customer): int
    {
        $order = $this->anOrderToBePaidOnDelivery($customer);
        $this->actingAs(Admin::findOrFail(1), 'admin')
            ->postJson('/admin/orders/payment-status', ['id' => $order, 'payment_status' => 'paid'])->assertOk();
        $this->assertSame('paid', $this->rowOf($order)['payment_status']);

        return $order;
    }

    /** @return array<string, array{method: string, wallet: float}> */
    public static function waysAReturnIsGiven(): array
    {
        return [
            'to the wallet' => ['method' => 'wallet', 'wallet' => self::OPENING],
            'by hand' => ['method' => 'manually', 'wallet' => self::OPENING - 30],
        ];
    }

    /** Whichever way it was given, an amount the customer already has is not given a second time. */
    #[DataProvider('waysAReturnIsGiven')]
    public function test_a_return_already_given_back_is_not_given_back_again(string $method, float $wallet): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->anEditLeaves($order, return: 30.0);
        $this->theReturnIsGivenBack($order, amount: 30.0, method: $method);

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, 70.0]], $this->givenBackTo($customer));
        $this->assertSame($wallet, $this->walletOf($customer));
    }

    // ---- what the refund desk has already given back -----------------------------------------------------------------------------------

    /** @return array<string, array{method: string, wallet: float}> */
    public static function waysTheDeskPays(): array
    {
        return [
            'to the wallet' => ['method' => 'customer_wallet', 'wallet' => self::OPENING],
            'in cash' => ['method' => 'cash', 'wallet' => self::OPENING - 40],
        ];
    }

    #[DataProvider('waysTheDeskPays')]
    public function test_what_the_refund_desk_gave_back_is_not_given_back_again(string $method, float $wallet): void
    {
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->theDeskRefunds($customer, $order, amount: 40.0, method: $method);

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, 60.0]], $this->givenBackTo($customer));
        $this->assertSame($wallet, $this->walletOf($customer));
    }

    #[DataProvider('bothOptions')]
    public function test_an_order_the_desk_has_refunded_whole_gives_back_nothing_and_writes_no_empty_row(string $rule): void
    {
        $this->underRule($rule);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->theDeskRefunds($customer, $order, amount: 100.0, method: 'customer_wallet');

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer), 'the desk had already put the wallet back');
    }

    // ---- orders no option may pay a wallet for ------------------------------------------------------------------------------------------

    /** An order that is only paid for when it is delivered has nothing to give back until then. */
    #[DataProvider('bothOptions')]
    public function test_an_order_nobody_has_paid_for_gives_back_nothing(string $rule): void
    {
        $this->underRule($rule);
        $customer = $this->aCustomer();
        $order = $this->anOrderToBePaidOnDelivery($customer);

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([], $this->givenBackTo($customer));
    }

    private function anOrderToBePaidOnDelivery(User $customer): int
    {
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 100);
        [$order] = $this->asCustomer($customer)->getJson(self::PLACE_ORDER)->assertOk()->json('order_ids');
        $row = $this->rowOf($order);
        $this->assertSame(['cash_on_delivery', 'unpaid'], [$row['payment_method'], $row['payment_status']]);

        return $order;
    }

    /**
     * A guest's order carries the guest's own number in `customer_id`, counted from 1 as the customers' is. Under every rule there is, the
     * customer who happens to have that number is a stranger to it.
     */
    public function test_a_guests_order_never_pays_the_customer_who_has_the_same_number(): void
    {
        [$stranger, $order] = $this->anOrderPaidFromTheWallet();
        DB::table('orders')->where('id', $order)->update(['is_guest' => 1, 'payment_method' => 'ssl_commerz']);

        foreach (['ssl_commerz', 'pay_by_wallet', 'wallet'] as $method) {
            foreach (['default_type', 'POS'] as $type) {
                foreach ([WhenACancellationRefundsTheWallet::MANUAL_AS_TODAY, ...array_column(self::bothOptions(), 0)] as $rule) {
                    $this->underRule($rule);
                    $row = ['payment_method' => $method, 'order_type' => $type] + $this->rowOf($order);
                    $this->assertSame(0.0, WhenACancellationRefundsTheWallet::storedAmountFor($row), "{$type} by {$method} under {$rule}");
                }
            }
        }

        $this->underRule(WhenACancellationRefundsTheWallet::EVERY_PAID_CANCELLATION);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame(self::OPENING - 100, $this->walletOf($stranger), 'the stranger\'s balance has not moved');
        $this->assertSame([], $this->givenBackTo($stranger));
    }

    /** An operator who puts a payment back to unpaid has said that it never came. Who is owed what is then for a person to find out. */
    #[DataProvider('bothOptions')]
    public function test_an_order_put_back_to_unpaid_by_hand_is_left_to_a_person(string $rule): void
    {
        $this->underRule($rule);
        [$customer, $order] = $this->anOrderPaidFromTheWallet();
        $this->actingAs(Admin::findOrFail(1), 'admin')
            ->postJson('/admin/orders/payment-status', ['id' => $order, 'payment_status' => 'unpaid'])->assertOk();
        $this->assertSame('unpaid', DB::table('orders')->where('id', $order)->value('payment_status'));

        $this->moveAsTheAdministrator($order, 'canceled')->assertOk()->assertJsonPath('status', 1);

        $this->assertSame([], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING - 100, $this->walletOf($customer));
    }

    // ---- a shop that converts -----------------------------------------------------------------------------------------------------------

    /**
     * Under `multi_currency` the figure used to be taken into the shop's currency, cut at the decimals it shows, and taken back again:
     * 10.01 went out and 10.008 came home. An order a checkout took gives back the figure that was taken, whatever the rate has done since.
     */
    public function test_a_shop_that_converts_gives_back_the_figure_it_took(): void
    {
        $this->theShopConvertsAtTheRateOfTheDay('SAR');
        $this->theRateOfBecomes('SAR', 3.75);
        $customer = $this->aCustomer();
        $this->putInTheCartFromTheShopOf($customer, seller: 11, price: 10.013);
        [$order] = $this->payFromTheWallet($customer);
        $this->assertSame(10.01, $this->debitedFrom($customer));

        $this->theRateOfBecomes('SAR', 3.0);
        $this->moveAsTheAdministrator($order, 'canceled')->assertOk();

        $this->assertSame([['order_cancel_' . $order, 10.01]], $this->givenBackTo($customer));
        $this->assertSame(self::OPENING, $this->walletOf($customer));
    }

    /** @return array<string, mixed> */
    private function rowOf(int $order): array
    {
        return (array) DB::table('orders')->where('id', $order)->first();
    }
}
