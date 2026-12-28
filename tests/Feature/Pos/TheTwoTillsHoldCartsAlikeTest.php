<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The carts a cashier has put aside, and the cancelling of one, as each panel's own screen asks for them.
 *
 * `getAllHoldOrdersView()` and `cancelOrder()` were the last pure twins of the two POS order controllers. Diffed in sequence
 * they differed in nothing but the order of three statements and the name of the view: the admin copies wrote
 * `'admin-views.pos.partials._view-hold-orders'` and the vendor copies `POSOrder::HOLD_ORDERS[VIEW]` and
 * `POSOrder::CANCEL_ORDER[VIEW]`, which are the same partial under `vendor-views`. The customer filter -- a case-insensitive
 * `str_contains` over each held cart's `customerName` -- and the cancel -- `session()->remove($request['cart_id'])` -- were
 * written out twice each, character for character.
 *
 * These statements are written against each panel's own routes before the collapse, so that what the screens answer is pinned
 * by measurement rather than by reading: the held carts come back with their figures and a cart NOT on hold is not drawn (the
 * partial itself asks `@if($singleCart['customerOnHold'])`), each panel renders its own generation of the partial, the filter
 * narrows by the customer at the counter, and a cancelled cart leaves the session while the others stay.
 */
class TheTwoTillsHoldCartsAlikeTest extends PosTillTestCase
{
    private const PRODUCT = 961;

    private const DANA = 44;

    private const OMAR = 45;

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin till' => [self::ADMIN_TILL], 'the vendor till' => [self::VENDOR_TILL]];
    }

    /**
     * Three carts at the one till: two held for named customers, and the walk-in at the counter, which is not held.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function threeCartsAt(string $till): array
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 30, till: $till, price: 100.0);
        DB::table('users')->insert([
            ['id' => self::DANA, 'f_name' => 'Dana', 'l_name' => 'Al Saleh', 'phone' => '0500000044'],
            ['id' => self::OMAR, 'f_name' => 'Omar', 'l_name' => 'Nasser', 'phone' => '0500000045'],
        ]);

        $atTheCounter = 'walk-in-customer-1';
        $danas = 'saved-customer-' . self::DANA;
        $omars = 'saved-customer-' . self::OMAR;

        $this->withSession([
            SessionKey::CURRENT_USER => $atTheCounter,
            SessionKey::CART_NAME => [$atTheCounter, $danas, $omars],
            $atTheCounter => [$this->line(quantity: 1, customerId: 0, onHold: false), 'add_to_cart_time' => now()],
            $danas => [$this->line(quantity: 3, customerId: self::DANA, onHold: true), 'add_to_cart_time' => now()],
            $omars => [$this->line(quantity: 2, customerId: self::OMAR, onHold: true), 'add_to_cart_time' => now()],
        ]);

        return [$atTheCounter, $danas, $omars];
    }

    /** @return array<string, mixed> */
    private function line(int $quantity, int $customerId, bool $onHold): array
    {
        return [
            'id' => self::PRODUCT, 'name' => 'Product ' . self::PRODUCT, 'quantity' => $quantity, 'price' => 100.0,
            'discount' => 0, 'tax' => 0, 'variant' => null, 'variations' => [], 'productType' => 'physical',
            'customerId' => $customerId, 'customerOnHold' => $onHold, 'image' => null, 'maximum_order_quantity' => 1000,
        ];
    }

    private function holdOrdersUrl(string $till): string
    {
        return ($till === self::ADMIN_TILL ? '/admin' : '/vendor') . '/pos/view-hold-orders';
    }

    private function cancelUrl(string $till): string
    {
        return ($till === self::ADMIN_TILL ? '/admin' : '/vendor') . '/pos/cancel-order';
    }

    /** The class that says which panel's Blade tree drew the answer: the two trees style the same two buttons differently. */
    private function ownPartialMarkerOf(string $till): string
    {
        return $till === self::ADMIN_TILL ? 'class="k-held"' : 'btn-soft-warning';
    }

    #[DataProvider('tills')]
    public function test_the_carts_put_aside_come_back_with_their_figures(string $till): void
    {
        $this->threeCartsAt($till);

        $answer = $this->actingAtTill($till)->post($this->holdOrdersUrl($till));

        $answer->assertOk();
        $this->assertSame('inactive', $answer->json('flag'));
        $this->assertSame(2, (int) $answer->json('totalHoldOrders'), 'the carts on hold are counted, and only those');

        $view = (string) $answer->json('view');
        $this->assertStringContainsString('Dana Al Saleh', $view);
        $this->assertStringContainsString('Omar Nasser', $view);
        $this->assertStringContainsString('300', $view, 'the held cart\'s own total is not printed');
        $this->assertStringNotContainsString('Walk-In Customer', $view, 'the cart at the counter is not one put aside');
    }

    #[DataProvider('tills')]
    public function test_each_till_draws_the_panels_own_copy_of_the_partial(string $till): void
    {
        $this->threeCartsAt($till);

        $answer = $this->actingAtTill($till)->post($this->holdOrdersUrl($till));

        $this->assertStringContainsString($this->ownPartialMarkerOf($till), (string) $answer->json('view'),
            'the till drew the other panel\'s generation of the hold-carts partial');
    }

    /** The keys of the lines stay as they were when one is taken out, so a cart that waits may have no line under its first key. */
    #[DataProvider('tills')]
    public function test_a_waiting_cart_whose_first_line_was_taken_out_is_still_counted(string $till): void
    {
        [, $danas] = $this->threeCartsAt($till);
        $this->withSession([$danas => [1 => $this->line(quantity: 3, customerId: self::DANA, onHold: true), 'add_to_cart_time' => now()]]);

        $this->assertSame(2, (int) $this->actingAtTill($till)->post($this->holdOrdersUrl($till))->assertOk()->json('totalHoldOrders'));
    }

    #[DataProvider('tills')]
    public function test_the_customer_filter_narrows_the_carts_to_the_one_asked_for(string $till): void
    {
        $this->threeCartsAt($till);

        $answer = $this->actingAtTill($till)->post($this->holdOrdersUrl($till), ['customer' => 'dana']);

        $view = (string) $answer->json('view');
        $this->assertStringContainsString('Dana Al Saleh', $view, 'the filter dropped the customer it was given');
        $this->assertStringNotContainsString('Omar Nasser', $view, 'the filter left a cart whose customer was not asked for');
    }

    #[DataProvider('tills')]
    public function test_a_cancelled_cart_leaves_the_session_and_the_others_stay(string $till): void
    {
        [$atTheCounter, $danas, $omars] = $this->threeCartsAt($till);

        $answer = $this->actingAtTill($till)->post($this->cancelUrl($till), ['cart_id' => $danas]);

        $answer->assertOk();
        $this->assertSame('success', $answer->json('status'));
        $this->assertStringContainsString($danas, (string) $answer->json('message'));
        $this->assertFalse(session()->has($danas), 'the cancelled cart is still in the session');
        $this->assertTrue(session()->has($omars), 'cancelling one cart took another aside cart away too');
        $this->assertTrue(session()->has($atTheCounter), 'cancelling an aside cart emptied the counter');
    }

    /** What a cashier agreed with a customer lies beside the lines of the cart, under names of its own: putting the cart aside kept the lines and dropped it. */
    #[DataProvider('tills')]
    public function test_a_cart_put_aside_and_taken_up_again_keeps_its_coupon_and_its_discount(string $till): void
    {
        [$atTheCounter] = $this->threeCartsAt($till);
        $agreed = ['ext_discount' => 12.5, 'ext_discount_type' => 'amount', 'coupon_discount' => 5, 'coupon_code' => 'KEPT', 'coupon_bearer' => 'seller'];
        $this->withSession([$atTheCounter => session($atTheCounter) + $agreed]);
        $panel = $till === self::ADMIN_TILL ? '/admin' : '/vendor';

        $this->actingAtTill($till)->get("$panel/pos/new-cart-id")->assertRedirect();
        $this->assertNotSame($atTheCounter, session(SessionKey::CURRENT_USER));
        $this->assertTrue(session($atTheCounter)[0]['customerOnHold']);

        $this->actingAtTill($till)->get("$panel/pos/change-cart?cart_id=$atTheCounter")->assertRedirect();
        $this->actingAtTill($till)->get("$panel/pos/get-cart-ids")->assertOk();

        $this->assertSame($atTheCounter, session(SessionKey::CURRENT_USER));
        $this->assertFalse(session($atTheCounter)[0]['customerOnHold']);
        $this->assertSame($agreed, array_intersect_key(session($atTheCounter), $agreed));
    }
}
