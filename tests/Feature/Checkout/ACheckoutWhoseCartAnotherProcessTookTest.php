<?php

namespace Tests\Feature\Checkout;

use App\Enums\Address\AddressChannel;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use ErrorException;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Address\ApiAddressTestCase;

/**
 * What happens to a checkout whose cart another process has already turned into an order (M-663's neighbour, found 2026-12-02).
 *
 * CI run 46874463062 failed two wallet races -- `WalletCheckoutConcurrencyTest` and `WalletBalanceCurrencyConcurrencyTest` -- and the
 * loser of each did not refuse: it DIED, with `Undefined array key 0` at `app/Utils/Helpers.php:606`, through
 * `OrderManager::getOrderAddData` and `Helpers::sales_commission_before_order`. Both races assert that both workers come back `ok`, one
 * having placed the order and one having refused, so a PHP error in the loser is a failure of the race and of the checkout.
 *
 * **The condition, measured rather than guessed.** `generateOrder` reads the cart list BEFORE its transaction and then, inside, asks
 * `sales_commission_before_order` for the commission of the cart group -- which RE-QUERIES the cart. The winner's checkout has deleted
 * those rows by then, so the second read finds nothing and `$carts[0]` is an undefined index. The first read is stale and the second is
 * empty, and nothing between them says "somebody else has already checked this cart out".
 *
 * **FIXED, 2026-12-02, by option A of owner-decisions item 16: the checkout PLACES NOTHING for a group that is gone.** `generateOrder`
 * now asks, inside its transaction and per group, whether that group's rows are still in the cart, and skips a group whose rows another
 * process has taken. A checkout left with no group places no order and returns no ids, which is an outcome every caller already
 * understands -- the `empty` result the placement paths and the concurrency harness both name -- and it is the only answer that cannot
 * double-charge, because the wallet debit and the order write are both skipped with the group.
 *
 * **Option B landed on 2026-12-02 too** (owner-decisions item 16): a checkout that placed nothing because its groups were gone sets
 * `OrderRefused::CART_CHANGED`, which every one of the seven placement paths already reads, and the wallet debit is guarded on
 * `$orderPlacedIds !== []` so a checkout that wrote no order takes no money.
 * {@see WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest} is that half.
 *
 * This file keeps the CAUSE pinned where it was found: `sales_commission_before_order` still throws for an empty group, and nothing
 * should reach it with one.
 *
 * **CORRECTED 2026-12-02. What this file does not do, and the real reason.** It does not exercise the guard, and the account that stood
 * here was wrong: it said "the window this test opens is an earlier transaction than the placement one". Measured instead of asserted --
 * every `carts` select of this scenario is logged at transaction level 0 and the one `TransactionBeginning` follows the last of them --
 * `generateOrder` opens exactly ONE transaction and opens it after its cart read, so the listener below fires in the right place. What
 * makes the loop never run is something else: no customer is signed in, so `Helpers::getCustomerInformation()` finds nobody and the cart
 * list comes back EMPTY whichever read ran first. The case therefore still pins the OUTCOME and not the guard, and it still passes with
 * the guard and without it -- but for the reason given here.
 *
 * The guard's teeth are in {@see WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest}, whose shopper IS signed in: take
 * `theCartGroupIsStillThere` out and 5 of its 9 cases error with this file's own `Undefined array key 0`, deterministically, on SQLite,
 * with no timing in it. On the real races as well: `WalletCheckoutConcurrencyTest` and `WalletBalanceCurrencyConcurrencyTest` on MariaDB
 * 10.11.14 pass 6 of 6 runs with the guard and fail 2 of 6 without it, both failures being the same error.
 */
class ACheckoutWhoseCartAnotherProcessTookTest extends ApiAddressTestCase
{
    private const GROUP = 'group-for-a-cart-that-is-gone';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
    }

    public function test_asking_for_the_commission_of_a_cart_group_that_another_checkout_has_emptied_throws(): void
    {
        $this->assertSame(0, DB::table('carts')->where('cart_group_id', self::GROUP)->count(), 'the cart group starts empty, as the loser of the race finds it');

        $this->expectException(ErrorException::class);
        $this->expectExceptionMessage('Undefined array key 0');

        Helpers::sales_commission_before_order(self::GROUP, 0);
    }

    /**
     * What the fix guarantees: a checkout whose only cart group is gone places NO order and leaves no trace.
     *
     * The "does not throw" half matters as much as the count: the race's loser used to meet a 500 at the point where it could not tell
     * whether it had been charged.
     */
    public function test_a_checkout_whose_cart_group_is_gone_places_no_order_and_does_not_throw(): void
    {
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);
        $group = (string) DB::table('carts')->where('customer_id', $customer->id)->value('cart_group_id');
        DB::table('cart_shippings')->insert(['cart_group_id' => $group, 'shipping_method_id' => 1, 'shipping_cost' => 0]);
        $ordersBefore = DB::table('orders')->count();

        // The cart goes at the first transaction this checkout opens, which IS the placement transaction and is opened after the cart
        // list is read -- measured, see the class docblock. MEASURED LIMIT all the same: nobody is signed in here, so the list this
        // checkout reads is empty whatever the window, and the loop the guard sits in never runs. This case pins the OUTCOME (no order,
        // no throw) and not the guard; the guard's own teeth are in WhatACustomerIsToldWhenTheirCartWasAlreadyOrderedTest, where the
        // shopper is signed in and removing it errors 5 of 9 cases with this file's `Undefined array key 0`.
        Event::listen(TransactionBeginning::class, function () use ($group): void {
            DB::table('carts')->where('cart_group_id', $group)->delete();
        });

        $placed = OrderManager::generateOrder(data: [
            'is_guest' => 0,
            'customer_id' => $customer->id,
            'address_channel' => AddressChannel::Api,
            'order_status' => 'confirmed',
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
            'transaction_ref' => '',
            'requestObj' => request(),
        ]);

        $this->assertSame([], $placed, 'a checkout whose cart another process took placed an order out of its stale copy');
        $this->assertSame(0, DB::table('carts')->where('cart_group_id', $group)->count(), 'the window the race opens was not actually opened');
        $this->assertSame($ordersBefore, DB::table('orders')->count(), 'an order row was written for a cart that was not there');
    }

    /** And with the cart still there it answers a number, so the case above is about the EMPTY group and not about the call itself. */
    public function test_the_same_question_about_a_cart_that_is_still_there_is_answered(): void
    {
        DB::table('products')->insert([
            'id' => 9100, 'name' => 'A product', 'added_by' => 'admin', 'user_id' => 1, 'unit_price' => 100, 'current_stock' => 5,
        ]);
        DB::table('carts')->insert([
            'customer_id' => 1, 'is_guest' => 0, 'cart_group_id' => self::GROUP, 'product_id' => 9100, 'quantity' => 1,
            'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertIsNumeric(Helpers::sales_commission_before_order(self::GROUP, 0));
    }
}
