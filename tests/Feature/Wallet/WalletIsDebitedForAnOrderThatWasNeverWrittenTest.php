<?php

namespace Tests\Feature\Wallet;

use App\Enums\Address\AddressChannel;
use App\Models\User;
use App\Services\Customer\WalletOrderDebit;
use App\Utils\OrderManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsWalletCheckoutWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A CHARACTERISATION of a defect awaiting the owner, not a fix and not a statement of what ought to happen: a wallet checkout whose cart
 * another checkout cleared **takes the money and writes no order**, and the refusal the customer is then given does not give it back.
 *
 * **Where it is written.** `OrderManager::generateOrder()` reads the cart TWICE. The checkout reads it first -- the API endpoint at
 * `OrderController::placeOrderByWallet()` calls `processOrderGenerateData()` itself, sums `order_amount_with_tax` into the amount it will
 * debit, and refuses an empty cart there (`OrderController.php:561-563`, which is the window
 * {@see EmptyCartWalletOrderTest} covers and which is sound). `generateOrder()` then reads the cart AGAIN for itself, at
 * `OrderManager.php:2017`, OUTSIDE the transaction it is about to open at `OrderManager.php:2076`. Nothing compares the two reads and
 * nothing refuses the second one for being empty, so when it comes back empty:
 *
 *   1. the order loop at `OrderManager.php:2169` has nothing to iterate and writes no order row;
 *   2. nothing throws, so the transaction runs to its end;
 *   3. the wallet debit at `OrderManager.php:2322-2327` is reached all the same -- it asks whether `$walletPayment` was requested and
 *      never whether an order was written -- and `CustomerManager::create_wallet_transaction()` writes the debit and the new balance;
 *   4. the transaction COMMITS. The one line below the debit, `OrderManager.php:2332`, already asks the question the debit does not:
 *      `$orderPlacedIds === [] ? $checkoutSubmit?->release() : ...`;
 *   5. the refusal is decided by the CALLER, after that commit, from the empty id list -- `OrderController.php:618` for the app and
 *      `WebController.php:1048` for the website. There is no rollback left to undo anything.
 *
 * So the answer to "is the debit outside the transaction the refusal rolls back, or inside one that commits before the refusal is
 * decided?" is the second, measured: the debit is inside `generateOrder`'s own transaction, that transaction commits NORMALLY because
 * nothing in it failed, and the refusal is a caller's `return` that happens afterwards.
 *
 * The contrast is what locates the boundary, and both halves of it are measured here. A refusal raised INSIDE the transaction -- a line
 * out of stock, or a coupon past its cap -- rolls the debit back with everything else and the balance is untouched
 * ({@see self::test_a_refusal_raised_inside_the_transaction_takes_the_debit_back_with_it}). A refusal decided by the caller AFTER the
 * commit cannot. `WebController.php:1049-1052` states the first case as though it were the whole rule -- "generateOrder returns [] after
 * rolling back its transaction ... so the customer was charged nothing" -- which is true of the two refusals it names and false of this
 * third one.
 *
 * **What it costs, measured and not inferred.** Three outcomes, all on this page, none of them a double-spend of the kind the wallet
 * lock was built to stop:
 *
 *  - a customer whose balance still covers the amount is **debited in full for an order that does not exist**: 100.00 becomes 89.99, no
 *    `orders` row, stock untouched, and a 403 telling them their cart is out of stock. That is the serious one, and it needs no race at
 *    all -- two tabs, a retried request or a slow network reach it;
 *  - a customer whose balance the winner of a race has already emptied is debited 0.00 and left with a `wallet_transactions` row of
 *    `order_place` / `order payment` standing behind no order. That is the row the MariaDB race left in
 *    `WalletBalanceCurrencyConcurrencyTest` (`wallet_transactions => 1` expected, 2 found): no money moves, and what it costs is the
 *    ledger's meaning, because `App\Services\Wallet\Reconciliation\WalletPaymentMatcher` and every wallet figure in the admin and
 *    vendor reports read `order_place` as a customer paying for an order;
 *  - the overdraft guard is what decides which of the two: `WalletOverdraft::refuses()` only refuses a debit that is `> 0`, so a zero
 *    debit is always written, and a full debit is written whenever what is left still covers it.
 *
 * **Why it is driven by hand.** The race version fails about 2 runs in 12 and only on an engine, which guards nothing. Each test here
 * clears the cart rows exactly as `CartManager::cartCleanByCartGroupIds()` does -- which `generateOrder` calls at
 * `OrderManager.php:2721`, AFTER its own transaction has committed -- between the checkout's read of the cart and the order writer's.
 * There is no timing in any of it, so every assertion holds on both engines, and the same technique as
 * {@see CommissionReReadsTheClearedCartTest}, which is the OTHER consequence of this one window: that one is what happens when
 * `generateOrder`'s re-read still SEES the cart and the delete lands later, inside the transaction.
 *
 * **No production code is changed by this file.** The recommendation is
 * `docs/gcc/WALLET-DEBIT-WITHOUT-AN-ORDER-FIX-RECOMMENDATION.md`; the fix needs the owner's word because the debit is on the money path
 * of every wallet checkout on this platform, the app's and the website's. Every test below asserts what the code does TODAY, so a fix
 * turns this file red and the assertions have to be rewritten to the new behaviour. That rewrite is the proof the fix worked.
 */
class WalletIsDebitedForAnOrderThatWasNeverWrittenTest extends TestCase
{
    use BuildsWalletCheckoutWorld;
    use RestoresLanguageFiles;

    private const PRICE = '10.01';

    /** What one order of {@see self::PRICE} debits, as `walletLedgerOf()` reports a sum of debits. */
    private const ORDER_DEBIT = '10.010000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildWalletCheckoutWorld();
        $this->useStoreCurrency(code: 'SAR', rate: '3.75', decimals: 2);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** The control: with the cart in place the order is written and the wallet is debited once, which is what the rest is measured against. */
    public function test_a_wallet_checkout_with_its_cart_in_place_places_one_order_and_debits_once(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: self::PRICE, price: self::PRICE);
        $amount = $this->theAmountTheCheckoutWorkedOut();

        $orderIds = $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: $amount);

        $this->assertCount(1, $orderIds);
        $this->assertSame(
            ['orders' => 1, 'paid_orders' => 1, 'wallet_transactions' => 1, 'debited' => self::ORDER_DEBIT, 'wallet_balance' => '0.000000'],
            $this->walletLedgerOf($customer->id),
        );
    }

    /**
     * The other half of the boundary: a refusal RAISED INSIDE the transaction rolls the debit back with the order.
     *
     * The line goes out of stock between the checkout's read and the write, the conditional decrement refuses, the transaction rolls
     * back and `generateOrder` answers with the same empty list as the reproducer below -- with no ledger row and the balance to the
     * cent. The two tests differ only in WHERE the refusal is decided, which is the whole finding.
     */
    public function test_a_refusal_raised_inside_the_transaction_takes_the_debit_back_with_it(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: self::PRICE, price: self::PRICE);
        $amount = $this->theAmountTheCheckoutWorkedOut();
        DB::table('products')->where('id', 1)->update(['current_stock' => 0]);

        $orderIds = $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: $amount);

        $this->assertSame([], $orderIds, 'a line that went out of stock is refused');
        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 0, 'debited' => '0.000000', 'wallet_balance' => '10.010000'],
            $this->walletLedgerOf($customer->id),
            'this is the refusal the platform gets right: inside the transaction, so the debit went back with it',
        );
    }

    /**
     * THE REPRODUCER. The cart is cleared between the checkout's read of it and the order writer's, and the checkout takes the whole
     * balance for an order it then refuses.
     *
     * Asserted as the one array so the three figures are read together: no order exists, one ledger row says one was paid for, and the
     * balance is zero. **Today's behaviour, and it is wrong** -- a refused order must leave the wallet exactly as it found it, which is
     * what the test above proves the platform already does when the refusal is raised inside the transaction.
     */
    public function test_a_cart_cleared_between_the_two_reads_debits_the_wallet_and_writes_no_order(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: self::PRICE, price: self::PRICE);
        $amount = $this->theAmountTheCheckoutWorkedOut();
        $this->clearTheCartAsTheWinningCheckoutDoes(customerId: $customer->id);

        $orderIds = $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: $amount);

        $this->assertSame([], $orderIds, 'the order writer answers a refusal, which OrderController.php:618 turns into a 403');
        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 1, 'debited' => self::ORDER_DEBIT, 'wallet_balance' => '0.000000'],
            $this->walletLedgerOf($customer->id),
            'the refused checkout no longer debits the wallet: the defect this reproducer exists for has been fixed, and these assertions '
            . 'must be rewritten to the new behaviour (no ledger row, balance 10.010000)',
        );
    }

    /**
     * And the cost of it, with the balance a real customer has: 100.00 becomes 89.99 for an order that does not exist and stock that was
     * never taken.
     *
     * This is why the finding is not "a harmless zero row". The race only writes a zero because its winner had already emptied the
     * balance and `WalletOverdraft::refuses()` then stops any debit above zero; a customer with room left in their wallet is charged the
     * full amount. One request does it -- there is no second process anywhere in this test.
     */
    public function test_a_balance_that_still_covers_the_amount_is_charged_in_full_for_an_order_that_does_not_exist(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: '100.00', price: self::PRICE);
        $amount = $this->theAmountTheCheckoutWorkedOut();
        $this->clearTheCartAsTheWinningCheckoutDoes(customerId: $customer->id);

        $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: $amount);

        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 1, 'debited' => self::ORDER_DEBIT, 'wallet_balance' => '89.990000'],
            $this->walletLedgerOf($customer->id),
            'a refused wallet order no longer charges the customer: rewrite this to the new behaviour',
        );
        $this->assertSame(10, (int) DB::table('products')->where('id', 1)->value('current_stock'), 'and nothing was reserved for the money');
    }

    /**
     * The row the MariaDB race actually left, to the column: a zero-value `order_place` / `order payment` entry standing behind no order.
     *
     * The loser of that race reaches the order writer with an amount of 0.00, because its own read of the cart had the group in memory
     * from before the winner's delete while every figure on it -- `CartManager::cart_grand_total()` among them -- was re-queried after
     * it. A zero debit is never refused (`WalletOverdraft::refuses()` requires `$debit > 0`), so the row is written and committed while
     * the balance stays exactly where the winner left it.
     */
    public function test_the_zero_value_row_the_race_leaves_is_an_order_payment_standing_behind_no_order(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: self::PRICE, price: self::PRICE);
        $this->clearTheCartAsTheWinningCheckoutDoes(customerId: $customer->id);

        $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: 0.0);

        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 1, 'debited' => '0.000000', 'wallet_balance' => '10.010000'],
            $this->walletLedgerOf($customer->id),
            'the refused checkout no longer writes a ledger row: rewrite this to the new behaviour',
        );

        $row = DB::table('wallet_transactions')->where('user_id', $customer->id)->first();
        $this->assertSame('order_place', $row->transaction_type);
        $this->assertSame('order payment', $row->reference, 'which is what every wallet figure in the reports counts as a customer paying');
        $this->assertSame(0, DB::table('orders')->count(), 'and there is no order for it to be the payment of');
    }

    /**
     * The code, so the docblock's account of WHERE this is decided cannot go stale: the debit asks whether a wallet payment was
     * requested, the line under it asks whether an order was written, and the caller turns the empty answer into a refusal afterwards.
     */
    public function test_the_debit_is_never_asked_whether_an_order_was_written(): void
    {
        $orderWriter = (string) file_get_contents(base_path('app/Utils/OrderManager.php'));

        $this->assertStringContainsString(
            "if (\$walletPayment !== null) {\n                    \$walletDebit = CustomerManager::create_wallet_transaction(",
            $orderWriter,
            'the wallet debit is no longer written under an unconditional `$walletPayment !== null`, so this finding needs re-measuring',
        );
        $this->assertStringContainsString(
            "\$orderPlacedIds === [] ? \$checkoutSubmit?->release() : \$checkoutSubmit?->record(orderIds: \$orderPlacedIds);",
            $orderWriter,
            'the line that already asks whether this transaction placed anything has moved',
        );
        $this->assertStringContainsString(
            "if (empty(\$orderIds)) {\n                return response()->json(['message' => OrderRefused::message()",
            (string) file_get_contents(base_path('app/Http/Controllers/RestAPI/v1/OrderController.php')),
            'the app no longer decides the refusal from an empty id list after generateOrder has returned',
        );
    }

    /**
     * The customer the wallet endpoint is serving, signed in, with one line in their cart. Signed in because every read of a cart on this
     * platform asks `Helpers::getCustomerInformation()` whose cart it is, so a checkout driven by hand has to be somebody's.
     */
    private function shopperTheCheckoutIsServing(string $walletBalance, string $price): User
    {
        $customer = $this->shopperWithCart(walletBalance: $walletBalance, price: $price);
        $this->actingAs($customer, 'customer');

        return $customer;
    }

    /**
     * What the API endpoint works out from the cart before it hands the order over, read the same way it reads it
     * (`OrderController::placeOrderByWallet`): the vendor-wise list, summed and rounded once at the wallet's unit.
     */
    private function theAmountTheCheckoutWorkedOut(): float
    {
        $vendorWiseCartList = OrderManager::processOrderGenerateData(data: ['coupon_code' => '', 'requestObj' => request()]);

        return WalletOrderDebit::forOrderAmount(collect($vendorWiseCartList)->sum('order_amount_with_tax'))->amountInUsd();
    }

    /** What the winning checkout of the same customer does to the cart, exactly as `CartManager::cartCleanByCartGroupIds()` does it. */
    private function clearTheCartAsTheWinningCheckoutDoes(int $customerId): void
    {
        $group = DB::table('carts')->where('customer_id', $customerId)->value('cart_group_id');

        DB::table('carts')->where('cart_group_id', $group)->where('is_checked', 1)->delete();
    }

    /** The order the wallet endpoint asks for, with the amount it worked out from the cart it read (`OrderController.php:595-611`). */
    private function placeTheOrderTheCheckoutAskedFor(int $customerId, float $amount): array
    {
        return OrderManager::generateOrder(data: [
            'is_guest' => 0,
            'guest_id' => 0,
            'customer_id' => $customerId,
            'address_channel' => AddressChannel::Api,
            'order_status' => 'confirmed',
            'payment_method' => 'pay_by_wallet',
            'payment_status' => 'paid',
            'transaction_ref' => '',
            'address_id' => null,
            'billing_address_id' => null,
            'payment_note' => null,
            'order_note' => null,
            'coupon_code' => null,
            'requestObj' => request(),
            'walletPayment' => ['customerId' => $customerId, 'amount' => $amount, 'amountInUsd' => true],
        ]);
    }
}
