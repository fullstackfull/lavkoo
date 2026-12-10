<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Both panels take the cashier's extra discount off the counter with the same method, and this is what they answer for it.
 *
 * `Admin\POS\POSController::updateDiscount` and `Vendor\POS\POSController::updateDiscount` are the same 61-line method twice.
 * Diffed in sequence, the differences are the view each renders (the literal `'admin-views.pos.partials._cart'` against the
 * vendor's `POS::CART[VIEW]`, which is `'vendor-views.pos.partials._cart'`), one blank line -- and ONE key: the admin copy's
 * empty-cart answer carries `'cart' => "empty"` beside `'extraDiscount' => "empty"`, and the vendor copy's does not.
 *
 * That key is read. BOTH panels load the same script, `public/assets/back-end/js/admin/pos-script.js`, and it decides what to
 * tell the cashier with `data.cart === "empty"` -- "please add product in cart before applying discount". At a vendor till the
 * key never arrived, so that message could not fire and the branch fell through to the wrong one. The collapse keeps the admin
 * key for both panels, which is additive: nothing that read the vendor's answer loses anything.
 *
 * Written before the collapse, against each panel's own route.
 */
class TheTwoTillsDiscountACartAlikeTest extends PosTillTestCase
{
    private const PRODUCT = 871;

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    private function discountUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/update-discount' : '/vendor/pos/update-discount';
    }

    /** A counter with one line on it: 2 units at 100, so the goods come to 200. */
    private function counterOf(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 2, 'price' => 100.0]]);
    }

    #[DataProvider('tills')]
    public function test_a_discount_the_goods_can_carry_is_taken_and_kept_on_the_cart(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'percent', 'discount' => 10]);

        $response->assertOk();
        $this->assertSame('success', $response->json('extraDiscount'));
        $this->assertSame(20.0, (float) $response->json('extraDiscountAmount'), '10 per cent of 200');

        $cart = session('walk-in-customer-1');
        $this->assertSame(10, (int) $cart['ext_discount']);
        $this->assertSame('percent', $cart['ext_discount_type']);
        $this->assertStringContainsString(
            $till === self::ADMIN_TILL ? 'admin/pos' : 'vendor/pos',
            $response->json('view'),
            "the rendered cart is the panel's own partial",
        );
    }

    #[DataProvider('tills')]
    public function test_a_percentage_outside_nought_to_a_hundred_is_refused_alike(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'percent', 'discount' => 150]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey('ext_discount', (array) session('walk-in-customer-1'), 'nothing was written to the cart');
    }

    #[DataProvider('tills')]
    public function test_a_flat_discount_larger_than_the_goods_is_refused_alike(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'flat', 'discount' => 500]);

        $response->assertOk();
        $this->assertSame('amount_low', $response->json('extraDiscount'));
        $this->assertArrayNotHasKey('ext_discount', (array) session('walk-in-customer-1'));
    }

    /**
     * The one deliberate change: the key the shared script reads is sent by both tills.
     *
     * Measured before the collapse: the admin answer was `{"extraDiscount":"empty","cart":"empty",...}` and the vendor's
     * `{"extraDiscount":"empty",...}`, so `data.cart === "empty"` was false at a vendor till and the cashier was told
     * something else.
     */
    #[DataProvider('tills')]
    public function test_an_empty_counter_answers_the_key_the_panels_own_script_reads(string $till): void
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);
        $this->withSession([
            SessionKey::CURRENT_USER => 'walk-in-customer-1',
            SessionKey::CART_NAME => ['walk-in-customer-1'],
            'walk-in-customer-1' => [],
        ]);

        $response = $this->actingAtTill($till)->postJson($this->discountUrl($till), ['type' => 'flat', 'discount' => 5]);

        $response->assertOk();
        $this->assertSame('empty', $response->json('extraDiscount'));
        $this->assertSame('empty', $response->json('cart'), 'the key `data.cart === "empty"` the panels\' own script reads');
    }
}
