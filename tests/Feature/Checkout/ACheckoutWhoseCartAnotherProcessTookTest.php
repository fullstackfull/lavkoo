<?php

namespace Tests\Feature\Checkout;

use App\Utils\Helpers;
use ErrorException;
use Illuminate\Support\Facades\DB;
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
 * **Why this is pinned rather than fixed here.** The honest behaviour is a REFUSAL -- a cart another process consumed cannot be checked
 * out twice -- and a refusal has to be one the callers understand. The wallet paths throw `WalletPaymentRefused`, which the wallet
 * checkout catches; the cash, offline and digital paths have no such thing, and the same race on them would produce the same error. So
 * the fix is a refusal shape across every checkout path, which is a decision about checkout semantics on a money path, and this test is
 * the reproducer it should be built against. It asserts TODAY's behaviour, so whoever fixes it will see this go red and will be looking
 * at the one place that has to change.
 *
 * It is deterministic, unlike the races that found it: the cart is emptied by this test rather than by another process.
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
