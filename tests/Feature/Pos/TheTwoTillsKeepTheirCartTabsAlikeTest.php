<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The cart tabs of a till: a line comes off the counter, a counter is cleared, a tab is resumed, a new tab is opened.
 *
 * The last four twins of the two `POS\CartController`s, characterized from both panels' own routes before they became one method
 * each. Three of them differ in nothing but a name:
 *
 *   `removeCart`            the cart partial, `admin-views.pos.partials._cart` against `vendor-views....`
 *   `changeCart`            the redirect's route, `admin.pos.index` against `POS::INDEX[ROUTE]` = `vendor.pos.index`
 *   `addNewCartId`          that same route, and it carries the one real comment of the four: `session(null)` returns the
 *                           SessionManager rather than null, so `count($cart)` on a till whose session has no cart yet was a
 *                           fatal and a new tab could never be opened. The guard, and the comment, move with the method.
 *
 * The fourth was not a twin. `clearSessionCartIds` at the ADMIN till refuses an already-empty counter
 * (`ToastMagic::warning('The cart is already empty')` and an early return) and flashes `Cart_has_been_cleared` when it does clear one.
 * The VENDOR copy did neither: it forgot the three session keys and redirected in silence, whether there was anything on the
 * counter or not. Measured at both tills before anything moved, and the admin's answer is the one that is kept -- a cashier who
 * presses Clear is told what happened -- so the vendor till GAINS those two messages here. Nothing else about the action changes:
 * the same three keys are forgotten, and the redirect is the panel's own index as it always was.
 */
final class TheTwoTillsKeepTheirCartTabsAlikeTest extends PosTillTestCase
{
    private const IN_HOUSE = 941;

    private const THE_SELLERS = 942;

    /** @return array<string, array{0: string, 1: int}> */
    public static function theTwoTills(): array
    {
        return [
            'the admin till' => [self::ADMIN_TILL, self::IN_HOUSE],
            'the vendor till' => [self::VENDOR_TILL, self::THE_SELLERS],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelfProduct(id: self::IN_HOUSE, stock: 9, till: self::ADMIN_TILL);
        $this->shelfProduct(id: self::THE_SELLERS, stock: 9, till: self::VENDOR_TILL);
    }

    private function panelPrefix(string $till): string
    {
        return $till === self::ADMIN_TILL ? '/admin' : '/vendor';
    }

    private function theTillsOwnIndex(string $till): string
    {
        return $this->panelPrefix($till) . '/pos';
    }

    /** @return array<string, string> the flash bag as type => message */
    private function theFlashes(): array
    {
        $bag = [];

        foreach (session('laravel-toaster-magic::messages', []) as $message) {
            $bag[$message['type']] = $message['message'] ?? '';
        }

        return $bag;
    }

    #[DataProvider('theTwoTills')]
    public function test_a_line_comes_off_the_counter_and_the_panels_own_cart_comes_back(string $till, int $ownProduct): void
    {
        $this->givenCartAtTill($till, [$ownProduct => 2]);

        $response = $this->actingAtTill($till)->post($this->panelPrefix($till) . '/pos/cart-remove', [
            'id' => $ownProduct,
            'variant' => null,
        ]);
        $response->assertOk();

        $answer = $response->json();
        $ownSaleRoute = $till === self::ADMIN_TILL ? '/admin/pos/order-place' : '/vendor/pos/order-place';

        $this->assertArrayHasKey('view', $answer);
        $this->assertArrayHasKey('productCounts', $answer);
        $this->assertStringContainsString('action="' . url($ownSaleRoute) . '"', $answer['view'], "the cart that comes back is this till's");
        $this->assertSame([], array_filter(session('walk-in-customer-1'), 'is_array'), 'the line is off the counter');
    }

    #[DataProvider('theTwoTills')]
    public function test_a_line_of_another_variant_is_left_where_it_is(string $till, int $ownProduct): void
    {
        $this->givenCartAtTill($till, [$ownProduct => ['quantity' => 1, 'variant' => 'Red-M']]);

        $this->actingAtTill($till)->post($this->panelPrefix($till) . '/pos/cart-remove', [
            'id' => $ownProduct,
            'variant' => 'Blue-L',
        ])->assertOk();

        $this->assertCount(1, array_filter(session('walk-in-customer-1'), 'is_array'), 'only the named variant comes off');
    }

    #[DataProvider('theTwoTills')]
    public function test_clearing_a_counter_that_has_a_line_empties_it_and_says_so(string $till, int $ownProduct): void
    {
        $this->givenCartAtTill($till, [$ownProduct => 1]);

        $response = $this->actingAtTill($till)->get($this->panelPrefix($till) . '/pos/clear-cart-ids');

        $response->assertRedirect($this->theTillsOwnIndex($till));
        $this->assertNull(session(SessionKey::CURRENT_USER), 'the counter is forgotten');
        $this->assertNull(session(SessionKey::CART_NAME), 'and so is its list of tabs');
        $this->assertSame('Cart has been cleared', $this->theFlashes()['success'] ?? null);
    }

    #[DataProvider('theTwoTills')]
    public function test_clearing_a_counter_that_is_already_empty_clears_nothing_and_warns(string $till): void
    {
        $this->withSession([
            SessionKey::CURRENT_USER => 'walk-in-customer-1',
            SessionKey::CART_NAME => ['walk-in-customer-1'],
            'walk-in-customer-1' => [],
        ]);

        $response = $this->actingAtTill($till)->get($this->panelPrefix($till) . '/pos/clear-cart-ids');

        $response->assertRedirect($this->theTillsOwnIndex($till));
        $this->assertSame('walk-in-customer-1', session(SessionKey::CURRENT_USER), 'an empty counter is left where it is');
        $this->assertSame('The cart is already empty', $this->theFlashes()['warning'] ?? null);
    }

    #[DataProvider('theTwoTills')]
    public function test_resuming_a_held_tab_moves_the_counter_to_it(string $till, int $ownProduct): void
    {
        $this->givenCartAtTill($till, [$ownProduct => 1]);

        $response = $this->actingAtTill($till)->post($this->panelPrefix($till) . '/pos/change-cart', [
            'cart_id' => 'saved-customer-77',
        ]);

        $response->assertRedirect($this->theTillsOwnIndex($till));
        $this->assertSame('saved-customer-77', session(SessionKey::CURRENT_USER));
        $this->assertSame('saved-customer-77 Order is now resumed', $this->theFlashes()['success'] ?? null);
    }

    #[DataProvider('theTwoTills')]
    public function test_a_new_tab_holds_the_counter_that_was_open(string $till, int $ownProduct): void
    {
        $open = $this->givenCartAtTill($till, [$ownProduct => 1]);

        $response = $this->actingAtTill($till)->get($this->panelPrefix($till) . '/pos/new-cart-id');

        $response->assertRedirect($this->theTillsOwnIndex($till));
        $this->assertSame('This order is now on hold', $this->theFlashes()['success'] ?? null);
        $this->assertTrue(session($open)[0]['customerOnHold'], 'the counter that was open is held');
        $this->assertContains($open, session(SessionKey::CART_NAME));
        $this->assertGreaterThan(1, count(session(SessionKey::CART_NAME)), 'and a tab was opened beside it');
    }

    /** The `session(null)` guard: a till whose session holds no cart at all must answer, not fatal. */
    #[DataProvider('theTwoTills')]
    public function test_a_new_tab_on_a_till_with_no_cart_at_all_is_refused_and_opens_nothing(string $till): void
    {
        $response = $this->actingAtTill($till)->get($this->panelPrefix($till) . '/pos/new-cart-id');

        $response->assertRedirect($this->theTillsOwnIndex($till));
        $this->assertSame('Cart is empty', $this->theFlashes()['error'] ?? null);
        $this->assertNull(session(SessionKey::CART_NAME), 'nothing was opened');
    }
}
