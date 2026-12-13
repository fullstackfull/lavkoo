<?php

namespace Tests\Feature\Pos;

use App\Enums\SessionKey;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Picking the customer at the counter answers with the panel's own two panels of markup, and the vendor till's was the admin's.
 *
 * `POSController::changeCustomer` is the same method in both panels -- it names the cart after the customer picked, re-reads the
 * counter, and answers `view` (the customer header) and `cart_view` (the cart panel) for the panel's own JavaScript to drop in. The
 * two copies differ in the customer header's partial, `_admin-pos-customer-info` against `_vendor-pos-customer-info`, and in nothing
 * else -- because the VENDOR copy named `admin-views.pos.partials._cart` for its cart panel, the same string the admin copy names.
 *
 * MEASURED, before anything was changed, through each panel's own route with a line on the counter and customer 55 picked. Both
 * answers carried the SAME 18,154 bytes of cart markup, whose form is
 * `action="http://localhost/admin/pos/order-place"` and whose item list collapses with `data-bs-toggle`:
 *
 *   admin  cart_view  action=/admin/pos/order-place  data-bs-toggle  18,154 bytes
 *   vendor cart_view  action=/admin/pos/order-place  data-bs-toggle  18,154 bytes
 *
 * `public/assets/back-end/js/vendor/pos-script.js:146` drops that straight into `#cart-summary`, which is where
 * `vendor-views.pos.partials._cart-summary` includes the vendor's OWN cart partial. So after a vendor cashier picked a customer, the
 * cart panel on the screen was the admin panel's: its Place Order button posted to `admin.pos.place-order`, a route in the group
 * `['prefix' => 'admin', 'middleware' => ['admin', 'actch:admin_panel']]` that a signed-in seller is not admitted to, and its item
 * list carried Bootstrap 5 collapse attributes into a Bootstrap 4 page (`.claude/rules/auction-ui.md`: the two themes are fully
 * separate and markup is never copied across). The vendor's own `removeCart` had always answered `vendor-views.pos.partials._cart`,
 * so one action of the pair disagreed with the rest of its own till.
 *
 * The statements below are written so the vendor's `cart_view` one is RED on the tree that measured it and green once each panel
 * answers its own partial, and so the admin's answer is pinned where it already was.
 */
final class TheTwoTillsChangeTheCounterCustomerAlikeTest extends PosTillTestCase
{
    private const IN_HOUSE = 931;

    private const THE_SELLERS = 932;

    private const THE_CUSTOMER = 55;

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

        $this->shelfProduct(id: self::IN_HOUSE, stock: 5, till: self::ADMIN_TILL);
        $this->shelfProduct(id: self::THE_SELLERS, stock: 5, till: self::VENDOR_TILL);

        DB::table('users')->insert([
            'id' => self::THE_CUSTOMER, 'f_name' => 'Dana', 'l_name' => 'Khalil', 'email' => 'dana@example.test', 'phone' => '900900',
        ]);
    }

    /** @return array<string, mixed> */
    private function pickTheCustomerAt(string $till, int $ownProduct, int $customerId = self::THE_CUSTOMER): array
    {
        $this->givenCartAtTill($till, [$ownProduct => 1]);

        $url = ($till === self::ADMIN_TILL ? '/admin' : '/vendor') . '/pos/change-customer';
        $response = $this->actingAtTill($till)->post($url, ['user_id' => $customerId]);
        $response->assertOk();

        return $response->json();
    }

    #[DataProvider('theTwoTills')]
    public function test_the_customer_header_that_comes_back_is_the_chosen_customers(string $till, int $ownProduct): void
    {
        $answer = $this->pickTheCustomerAt($till, $ownProduct);

        $this->assertArrayHasKey('view', $answer);
        $this->assertStringContainsString('Dana Khalil', $answer['view']);
        $this->assertStringContainsString('tel:900900', $answer['view']);
    }

    /** Each panel's header is drawn from its OWN partial, which is the difference the two copies always had. */
    #[DataProvider('theTwoTills')]
    public function test_the_customer_header_is_the_panels_own_partial(string $till, int $ownProduct): void
    {
        $header = $this->pickTheCustomerAt($till, $ownProduct)['view'];

        $till === self::ADMIN_TILL
            ? $this->assertStringContainsString('class="text-dark fw-semibold"', $header, "the admin's name line carries both classes")
            : $this->assertStringContainsString('class="fw-semibold"', $header, "the vendor's name line carries one");
    }

    /** THE DEFECT: the cart panel a till answers with must be that till's own, because its form posts the sale. */
    #[DataProvider('theTwoTills')]
    public function test_the_cart_panel_that_comes_back_can_place_this_tills_sale(string $till, int $ownProduct): void
    {
        $cartPanel = $this->pickTheCustomerAt($till, $ownProduct)['cart_view'];

        $ownSaleRoute = $till === self::ADMIN_TILL ? '/admin/pos/order-place' : '/vendor/pos/order-place';
        $theOthersSaleRoute = $till === self::ADMIN_TILL ? '/vendor/pos/order-place' : '/admin/pos/order-place';

        $this->assertStringContainsString(
            'action="' . url($ownSaleRoute) . '"',
            $cartPanel,
            'the Place Order button of this till must post to this till',
        );
        $this->assertStringNotContainsString('action="' . url($theOthersSaleRoute) . '"', $cartPanel);
    }

    /** And it must be the theme's own markup: the two trees are different Bootstrap. */
    #[DataProvider('theTwoTills')]
    public function test_the_cart_panel_collapses_the_way_its_own_theme_does(string $till, int $ownProduct): void
    {
        $cartPanel = $this->pickTheCustomerAt($till, $ownProduct)['cart_view'];

        if ($till === self::ADMIN_TILL) {
            $this->assertStringContainsString('data-bs-toggle="collapse"', $cartPanel);
            $this->assertStringNotContainsString('data-toggle="collapse"', $cartPanel);

            return;
        }

        $this->assertStringContainsString('data-toggle="collapse"', $cartPanel);
        $this->assertStringNotContainsString('data-bs-toggle="collapse"', $cartPanel);
    }

    /** The cart the counter is now on is the chosen customer's, which is what the whole action is for. */
    #[DataProvider('theTwoTills')]
    public function test_the_counter_moves_to_the_chosen_customers_cart(string $till, int $ownProduct): void
    {
        $this->pickTheCustomerAt($till, $ownProduct);

        $this->assertSame('saved-customer-' . self::THE_CUSTOMER, session(SessionKey::CURRENT_USER));
    }

    /** A walk-in is a new counter of its own, not customer zero. */
    #[DataProvider('theTwoTills')]
    public function test_a_walk_in_moves_the_counter_to_a_walk_in_cart(string $till, int $ownProduct): void
    {
        $answer = $this->pickTheCustomerAt($till, $ownProduct, customerId: 0);

        $this->assertArrayHasKey('cart_view', $answer);
        $this->assertStringStartsWith('walk-in-customer-', (string) session(SessionKey::CURRENT_USER));
    }
}
