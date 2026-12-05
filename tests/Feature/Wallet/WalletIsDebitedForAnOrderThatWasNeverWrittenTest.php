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
 * **FIXED 2026-12-02 by owner-decisions item 16. This file was a characterisation of the defect and is now the proof it is gone.**
 *
 * It said so itself, in its own last paragraph: "Every test below asserts what the code does TODAY, so a fix turns this file red and the
 * assertions have to be rewritten to the new behaviour. That rewrite is the proof the fix worked." The fix turned four of its six cases
 * red; this is that rewrite, and the figures the old assertions carried are kept below so what changed can be read rather than taken on
 * trust.
 *
 * **The defect.** A wallet checkout whose cart another checkout had already cleared TOOK THE MONEY AND WROTE NO ORDER. `generateOrder()`
 * reads the cart twice -- the endpoint reads it to work out the amount, `generateOrder` reads it again for itself outside its
 * transaction -- and nothing compared the two or refused the second for being empty. So the order loop had nothing to iterate, nothing
 * threw, the wallet debit was reached all the same (it asked whether a wallet payment was REQUESTED and never whether an order was
 * WRITTEN), the transaction committed normally, and the refusal was a caller's `return` after that commit, with no rollback left to undo
 * anything. It needed no race: two tabs, a retried request or a slow network reached it.
 *
 * **The fix, two conditions of one line each.**
 *
 *   1. `OrderManager::theCartGroupIsStillThere()`, asked inside the transaction per cart group (option A): a group whose rows another
 *      checkout has taken is skipped instead of being ordered out of a stale copy. That is what stopped the loser of the real wallet
 *      races dying with `Undefined array key 0` out of `Helpers::sales_commission_before_order`, which is where this window was found.
 *   2. `$walletPayment !== null && $orderPlacedIds !== []` on the debit (option B's money half, and the owner's words are
 *      "ممنوع إنشاء طلب أو خصم محفظة مرتين"): the debit pays for the orders THIS checkout wrote, so a checkout that wrote none takes
 *      nothing.
 *
 * **Why the condition is `$orderPlacedIds !== []` and not "the cart was still there".** A multi-vendor cart can place one group and find
 * another gone. That customer HAS an order and must pay for it, so the question the debit has to ask is not whether anything was lost
 * but whether anything was written. The line directly under it already asked exactly that --
 * `$orderPlacedIds === [] ? $checkoutSubmit?->release() : ...` -- which is why the fix reads as one more use of a question the
 * transaction was already asking.
 *
 * **Why the races could not have found the serious half.** In `WalletCheckoutConcurrencyTest` and
 * `WalletBalanceCurrencyConcurrencyTest` the winner takes the WHOLE balance, so the loser's debit is refused for want of funds and the
 * balance is protected by arithmetic rather than by any rule. The customer who is charged in full for an order that does not exist is
 * the one with room left in their wallet -- 100.00 becoming 89.99, below -- and that case has no second process in it at all.
 *
 * **The teeth, measured.** Take `&& $orderPlacedIds !== []` back out and three of the cases below go red with exactly the figures the
 * old assertions carried: `wallet_transactions => 1, debited => '10.010000', wallet_balance => '0.000000'` for the cleared cart,
 * `=> '89.990000'` for the balance that still covered it, and a zero-value `order_place` row for the shape the MariaDB race left. Take
 * `theCartGroupIsStillThere` out as well and the wallet races fail 2 runs in 6 on MariaDB 10.11.14 with `Undefined array key 0`.
 *
 * What is NOT claimed here: that a refused checkout now tells the customer why. The message is
 * {@see \Tests\Feature\Checkout\WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest}, which covers the other half of item 16; in every
 * reproducer below the cart is cleared BEFORE `generateOrder` is called, so its own read comes up empty, the group loop never runs, and
 * there is no gone group for it to count. The refusal those customers meet is the stock sentence their surface has always printed.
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
            'the guard on the debit refuses a checkout that DID place an order, which would leave every wallet order unpaid',
        );
    }

    /**
     * A refusal raised INSIDE the transaction rolls the debit back with the order.
     *
     * This half always worked, and it is kept because it is what locates the boundary: the line goes out of stock between the two reads,
     * the conditional decrement refuses, the transaction rolls back, and `generateOrder` answers with the same empty list as the
     * reproducers below. The defect was never about this refusal; it was about the one the caller decides AFTER the commit, which has no
     * rollback to rely on and now does not need one.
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
            'the refusal inside the transaction stopped taking the debit back with it',
        );
    }

    /**
     * THE REPRODUCER, rewritten to the fixed behaviour: the cart is cleared between the checkout's read of it and the order writer's, no
     * order is written, and **nothing is taken**.
     *
     * Asserted as the one array so the three figures are read together. What it said before the fix, for comparison:
     * `['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 1, 'debited' => '10.010000', 'wallet_balance' => '0.000000']` -- the
     * whole balance gone, one ledger row saying an order had been paid for, and no order anywhere.
     */
    public function test_a_cart_cleared_between_the_two_reads_writes_no_order_and_takes_nothing(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: self::PRICE, price: self::PRICE);
        $amount = $this->theAmountTheCheckoutWorkedOut();
        $this->clearTheCartAsTheWinningCheckoutDoes(customerId: $customer->id);

        $orderIds = $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: $amount);

        $this->assertSame([], $orderIds, 'the order writer answers a refusal, which OrderController.php:618 turns into a 403');
        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 0, 'debited' => '0.000000', 'wallet_balance' => '10.010000'],
            $this->walletLedgerOf($customer->id),
            'a refused wallet checkout is charging the customer again: the guard on the debit has gone',
        );
    }

    /**
     * The serious half, and the one no race could have found: a customer with room left in their wallet keeps every fils of it.
     *
     * 100.00 stays 100.00 for the order that was not placed. What it said before the fix: `'debited' => '10.010000'`,
     * `'wallet_balance' => '89.990000'` -- charged in full for an order that does not exist and stock that was never taken. One request
     * does it; there is no second process in this test.
     */
    public function test_a_balance_that_still_covers_the_amount_is_not_charged_for_an_order_that_does_not_exist(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: '100.00', price: self::PRICE);
        $amount = $this->theAmountTheCheckoutWorkedOut();
        $this->clearTheCartAsTheWinningCheckoutDoes(customerId: $customer->id);

        $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: $amount);

        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 0, 'debited' => '0.000000', 'wallet_balance' => '100.000000'],
            $this->walletLedgerOf($customer->id),
            'the customer with room left in their wallet is charged in full again for an order that does not exist',
        );
        $this->assertSame(10, (int) DB::table('products')->where('id', 1)->value('current_stock'), 'and nothing was reserved for the money');
    }

    /**
     * The row the MariaDB race left is not written any more: no zero-value `order_place` entry standing behind no order.
     *
     * It cost no money -- the winner had already emptied the balance, and a zero debit is never refused because
     * `WalletOverdraft::refuses()` requires `$debit > 0` -- but it cost the ledger's meaning, because
     * `App\Services\Wallet\Reconciliation\WalletPaymentMatcher` and every wallet figure in the admin and vendor reports read
     * `order_place` as a customer paying for an order. What it said before the fix: `'wallet_transactions' => 1`, and the row's own
     * `transaction_type` and `reference` were asserted to be `order_place` and `order payment`.
     */
    public function test_the_zero_value_row_the_race_left_is_no_longer_written(): void
    {
        $customer = $this->shopperTheCheckoutIsServing(walletBalance: self::PRICE, price: self::PRICE);
        $this->clearTheCartAsTheWinningCheckoutDoes(customerId: $customer->id);

        $this->placeTheOrderTheCheckoutAskedFor(customerId: $customer->id, amount: 0.0);

        $this->assertSame(
            ['orders' => 0, 'paid_orders' => 0, 'wallet_transactions' => 0, 'debited' => '0.000000', 'wallet_balance' => '10.010000'],
            $this->walletLedgerOf($customer->id),
            'the refused checkout writes a ledger row again, which the wallet reconciliation reads as an order being paid for',
        );
        $this->assertNull(
            DB::table('wallet_transactions')->where('user_id', $customer->id)->first(),
            'a wallet transaction exists for a checkout that placed no order',
        );
    }

    /**
     * The code, so this file's account of WHERE the fix is cannot go stale: the debit now asks whether an order was written, and it asks
     * it with the same expression the line under it has always used.
     */
    public function test_the_debit_is_asked_whether_an_order_was_written(): void
    {
        $orderWriter = (string) file_get_contents(base_path('app/Utils/OrderManager.php'));

        $this->assertStringContainsString(
            "if (\$walletPayment !== null && \$orderPlacedIds !== []) {\n                    \$walletDebit = CustomerManager::create_wallet_transaction(",
            $orderWriter,
            'the wallet debit no longer asks whether this checkout placed anything: a cart cleared between the two reads takes the money again',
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
