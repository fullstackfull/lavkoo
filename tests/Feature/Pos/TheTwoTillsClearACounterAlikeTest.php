<?php

namespace Tests\Feature\Pos;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Both panels empty the counter and re-read the cart tabs with the same two methods, and this is the HTML they answer with.
 *
 * `emptyCart()` and `getCartIds()` are the same method twice in `Admin\POS\CartController` and `Vendor\POS\CartController`,
 * except for the view each renders -- and here the two views are not the same partial for the two panels. The admin copies
 * render `pos.partials._cart-summary`, the vendor copies `pos.partials._cart`, though the vendor's own
 * `ViewPaths\Vendor\POS::SUMMARY` names its `_cart-summary` and nothing uses it.
 *
 * `_cart-summary` is not the cart: it is the WRAPPER the till's page is built from -- the customer-info block, then
 * `<div id="cart-summary">` with `_cart` inside it, then a `@push('script_2')` block. And `#cart-summary` is exactly the element
 * both panels' scripts replace with the answer: `$("#cart-summary").empty().html(data.view)`. So the admin till puts a second
 * customer-info block and a second element with the id `cart-summary` INSIDE the one it is replacing, every time a cashier
 * empties the counter; the vendor till answers with the cart alone, which is what the element is for.
 *
 * These statements measure that before the collapse and keep the vendor's answer for both panels afterwards.
 */
class TheTwoTillsClearACounterAlikeTest extends PosTillTestCase
{
    private const PRODUCT = 891;

    /** @return array<string, array{0: string}> */
    public static function tills(): array
    {
        return ['the admin panel' => [self::ADMIN_TILL], 'the vendor panel' => [self::VENDOR_TILL]];
    }

    private function emptyCartUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/cart-empty' : '/vendor/pos/cart-empty';
    }

    private function cartIdsUrl(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin/pos/get-cart-ids' : '/vendor/pos/get-cart-ids';
    }

    private function counterOf(string $till): string
    {
        $this->shelfProduct(id: self::PRODUCT, stock: 10, till: $till, price: 100.0);

        return $this->givenCartAtTill($till, [self::PRODUCT => ['quantity' => 2, 'price' => 100.0]]);
    }

    #[DataProvider('tills')]
    public function test_emptying_the_counter_clears_the_cart_and_answers_with_the_cart_alone(string $till): void
    {
        $cartId = $this->counterOf($till);

        $response = $this->actingAtTill($till)->post($this->emptyCartUrl($till));

        $response->assertOk();
        $this->assertSame([], array_values(array_filter((array) session($cartId), 'is_array')), 'the counter is empty');

        $this->assertTheAnswerIsTheCartAlone($response->json('view'));
    }

    #[DataProvider('tills')]
    public function test_re_reading_the_cart_tabs_answers_with_the_cart_alone(string $till): void
    {
        $this->counterOf($till);

        $response = $this->actingAtTill($till)->get($this->cartIdsUrl($till));

        $response->assertOk();
        $this->assertTheAnswerIsTheCartAlone($response->json('view'));
    }

    /**
     * The answer is what goes INSIDE `#cart-summary`, so it may hold neither that element nor the customer block around it.
     *
     * Counted rather than searched: a red prints two numbers instead of eighteen kilobytes of rendered cart.
     */
    private function assertTheAnswerIsTheCartAlone(mixed $view): void
    {
        $view = (string) $view;

        $this->assertNotSame('', $view, 'the answer carries the rendered cart');
        $this->assertSame(
            [0, 0],
            [substr_count($view, 'id="cart-summary"'), substr_count($view, 'pos-customer-info')],
            'the element the answer replaces, and the customer block around it, both belong to the page and not to the cart',
        );
    }
}
