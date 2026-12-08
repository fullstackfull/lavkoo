<?php

namespace Tests\Feature\Security;

use App\Http\Controllers\Web\CartController;
use App\Http\Controllers\Web\WebController;
use App\Models\User;
use App\Utils\OrderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;

/**
 * Whose cart the website reads, and whose order it orders again (A2-10).
 *
 * `carts.customer_id` holds a GUEST's id as readily as a customer's: a guest keeps the id `guest_users`' own auto-increment counter gave
 * it, and that counter's floor is 1 exactly as the customers' is. So the integer alone names two shoppers at once. The mobile API asks
 * `is_guest` as well at every one of its cart reads (`RestAPI\v1\CartController`), and `CartManager::update_cart_qty()` builds the pair
 * as one array -- but the WEBSITE's own cart reads asked for the id alone. Under them:
 *
 *  - the remove action deleted the line of whichever shopper held that id, so a signed-in customer could delete a guest's line by
 *    sending its id, and a guest could delete the line of the customer whose id matched theirs;
 *  - the list of lines the same answer carries back held the other shopper's rows;
 *  - the three gates that ask "is there anything in this cart?" counted them, so a customer with an empty cart was let into checkout and
 *    the cart page on the strength of a guest's rows.
 *
 * Ordering again is the same question twice over, and it had not asked the first one at all: `generateOrderAgain()` read the lines of
 * whatever `order_id` arrived and copied them into the caller's cart, so any signed-in customer could post a stranger's order number and
 * read back what that stranger had bought -- on a pharmacy catalogue, which medicines. Inside it, the cart group a new line joins and the
 * line it would rather update were both found by `customer_id` alone, and the second of those was WRITTEN to: the quantity went onto the
 * guest's line while the customer's own cart gained nothing.
 */
class AGuestsCartIsNotTheCustomersTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;

    private const THE_PRODUCT = 1;

    private const THE_OTHER_PRODUCT = 2;

    private const THE_ORDER = 500;

    private const A_STRANGERS_ORDER = 600;

    private const A_GUESTS_ORDER = 700;

    /** Four lines of the re-ordered product, so a quantity written to the wrong line is a figure the fixture never had. */
    private const LINES_ORDERED = 4;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();

        // The theme's view-name map and the stub partials the two cart answers render: the console never loads a theme, so the constant
        // the controllers read is absent until a test defines it.
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
    }

    // ---- the world ---------------------------------------------------------------------------------------------------------------

    /** A guest's cart line, filed under the very integer that names this customer. */
    private function theGuestsLine(int $sharedId, int $productId = self::THE_PRODUCT): int
    {
        return DB::table('carts')->insertGetId([
            'customer_id' => $sharedId, 'is_guest' => true, 'cart_group_id' => 'group-' . $sharedId . 'g', 'product_id' => $productId,
            'quantity' => 1, 'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'product_type' => 'physical',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function anOrderOf(int $id, int $customerId, bool $byAGuest = false): void
    {
        DB::table('orders')->insert([
            'id' => $id, 'customer_id' => $customerId, 'is_guest' => $byAGuest, 'seller_id' => 1, 'seller_is' => 'admin',
            'payment_status' => 'paid', 'order_status' => 'delivered', 'order_amount' => 400, 'init_order_amount' => 400,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('order_details')->insert([
            'order_id' => $id, 'product_id' => self::THE_PRODUCT, 'seller_id' => 1, 'qty' => self::LINES_ORDERED, 'price' => 100,
            'product_details' => json_encode(['name' => 'Paracetamol SA']), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orderAgain(User $customer, int $orderId): array
    {
        $this->actingAs($customer, 'customer');

        return OrderManager::generateOrderAgain(Request::create('/cart/order-again', 'POST', ['order_id' => $orderId]));
    }

    /** @return list<array{owner: int, guest: int, product: int, quantity: int}> every cart line there is, oldest first */
    private function everyCartLine(): array
    {
        return DB::table('carts')->orderBy('id')->get()
            ->map(fn ($row) => ['owner' => (int) $row->customer_id, 'guest' => (int) $row->is_guest, 'product' => (int) $row->product_id, 'quantity' => (int) $row->quantity])
            ->all();
    }

    private function remove(int $key): array
    {
        return app(CartController::class)->removeFromCart(Request::create('/cart/remove', 'POST', ['key' => $key]))->getData(true);
    }

    // ---- removing a line ---------------------------------------------------------------------------------------------------------

    public function test_a_customer_does_not_remove_the_cart_line_of_the_guest_whose_id_matches_theirs(): void
    {
        $customer = $this->makeCustomer();
        $this->cartRow($customer->id, self::THE_PRODUCT, 100);
        $guestsLine = $this->theGuestsLine($customer->id, self::THE_OTHER_PRODUCT);

        $this->actingAs($customer, 'customer');
        $this->remove($guestsLine);

        $this->assertSame(
            [
                ['owner' => (int) $customer->id, 'guest' => 0, 'product' => self::THE_PRODUCT, 'quantity' => 1],
                ['owner' => (int) $customer->id, 'guest' => 1, 'product' => self::THE_OTHER_PRODUCT, 'quantity' => 1],
            ],
            $this->everyCartLine(),
            'the guest line is not the customer\'s to delete, and nothing of their own was deleted in its place',
        );
    }

    public function test_a_customer_removes_their_own_cart_line(): void
    {
        $customer = $this->makeCustomer();
        $ownLine = $this->cartRow($customer->id, self::THE_PRODUCT, 100);
        $this->theGuestsLine($customer->id, self::THE_OTHER_PRODUCT);

        $this->actingAs($customer, 'customer');
        $this->remove($ownLine);

        $this->assertSame(
            [['owner' => (int) $customer->id, 'guest' => 1, 'product' => self::THE_OTHER_PRODUCT, 'quantity' => 1]],
            $this->everyCartLine(),
        );
    }

    public function test_the_lines_the_answer_lists_back_are_the_customers_own(): void
    {
        $customer = $this->makeCustomer();
        $ownLine = $this->cartRow($customer->id, self::THE_PRODUCT, 100);
        $theLineLeft = $this->cartRow($customer->id, self::THE_OTHER_PRODUCT, 250, group: 'group-second');
        $this->theGuestsLine($customer->id, self::THE_OTHER_PRODUCT);

        $this->actingAs($customer, 'customer');
        $answer = $this->remove($ownLine);

        $this->assertSame([$theLineLeft], array_column($answer['cartList'], 'id'), 'the guest\'s line is not in the cart this answer lists back');
    }

    public function test_a_guest_does_not_remove_the_cart_line_of_the_customer_whose_id_matches_theirs(): void
    {
        $customer = $this->makeCustomer();
        $ownLine = $this->cartRow($customer->id, self::THE_PRODUCT, 100);
        $this->theGuestsLine($customer->id, self::THE_OTHER_PRODUCT);

        session()->put('guest_id', $customer->id);
        $this->remove($ownLine);

        $this->assertSame(
            [
                ['owner' => (int) $customer->id, 'guest' => 0, 'product' => self::THE_PRODUCT, 'quantity' => 1],
                ['owner' => (int) $customer->id, 'guest' => 1, 'product' => self::THE_OTHER_PRODUCT, 'quantity' => 1],
            ],
            $this->everyCartLine(),
            'the customer\'s line is not the guest\'s to delete, and the guest\'s own line was not deleted in its place',
        );
    }

    public function test_a_guest_removes_their_own_cart_line(): void
    {
        $customer = $this->makeCustomer();
        $this->cartRow($customer->id, self::THE_PRODUCT, 100);
        $theGuestsLine = $this->theGuestsLine($customer->id, self::THE_OTHER_PRODUCT);

        session()->put('guest_id', $customer->id);
        $this->remove($theGuestsLine);

        $this->assertSame(
            [['owner' => (int) $customer->id, 'guest' => 0, 'product' => self::THE_PRODUCT, 'quantity' => 1]],
            $this->everyCartLine(),
        );
    }

    // ---- the gate in front of the cart page --------------------------------------------------------------------------------------

    public function test_the_cart_page_turns_away_a_customer_whose_only_lines_belong_to_the_guest_of_the_same_id(): void
    {
        $customer = $this->makeCustomer();
        $this->theGuestsLine($customer->id);

        $this->actingAs($customer, 'customer');
        $response = app(WebController::class)->shop_cart(Request::create('/shop-cart'));

        $this->assertSame('customer/auth/login', str_replace(url('/') . '/', '', $response->getTargetUrl()));
    }

    public function test_the_cart_page_opens_for_a_customer_with_a_line_of_their_own(): void
    {
        $customer = $this->makeCustomer();
        $this->cartRow($customer->id, self::THE_PRODUCT, 100);

        $this->actingAs($customer, 'customer');
        $response = app(WebController::class)->shop_cart(Request::create('/shop-cart'));

        $this->assertStringContainsString('cart-list-stub', $response->render());
    }

    // ---- ordering again ----------------------------------------------------------------------------------------------------------

    public function test_ordering_again_takes_nothing_from_a_strangers_order(): void
    {
        $customer = $this->makeCustomer();
        $stranger = $this->makeCustomer(['email' => 'stranger@example.test']);
        $this->anOrderOf(id: self::A_STRANGERS_ORDER, customerId: $stranger->id);

        $taken = $this->orderAgain($customer, self::A_STRANGERS_ORDER);

        $this->assertSame(['lines' => 0, 'added' => 0], ['lines' => $taken['order_product_count'], 'added' => $taken['add_to_cart_count']]);
        $this->assertSame([], $this->everyCartLine(), 'nothing of the stranger\'s order reached a cart');
    }

    public function test_ordering_again_takes_nothing_from_a_guests_order_of_the_same_id(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderOf(id: self::A_GUESTS_ORDER, customerId: $customer->id, byAGuest: true);

        $taken = $this->orderAgain($customer, self::A_GUESTS_ORDER);

        $this->assertSame(['lines' => 0, 'added' => 0], ['lines' => $taken['order_product_count'], 'added' => $taken['add_to_cart_count']]);
        $this->assertSame([], $this->everyCartLine());
    }

    public function test_ordering_again_from_their_own_order_fills_their_own_cart(): void
    {
        $customer = $this->makeCustomer();
        $this->anOrderOf(id: self::THE_ORDER, customerId: $customer->id);

        $taken = $this->orderAgain($customer, self::THE_ORDER);

        $this->assertSame(['lines' => 1, 'added' => 1], ['lines' => $taken['order_product_count'], 'added' => $taken['add_to_cart_count']]);
        $this->assertSame(
            [['owner' => (int) $customer->id, 'guest' => 0, 'product' => self::THE_PRODUCT, 'quantity' => self::LINES_ORDERED]],
            $this->everyCartLine(),
        );
    }

    /**
     * The line the re-order would rather update than add, found by `customer_id` alone, was the guest's -- and it was written to, so the
     * quantity landed on the guest's line and the customer's own cart gained nothing while the answer said the item had been added.
     */
    public function test_ordering_again_adds_a_line_of_the_customers_own_beside_the_guests_line_of_that_product(): void
    {
        $customer = $this->makeCustomer();
        $this->theGuestsLine($customer->id);
        $this->anOrderOf(id: self::THE_ORDER, customerId: $customer->id);

        $taken = $this->orderAgain($customer, self::THE_ORDER);

        $this->assertSame(1, $taken['add_to_cart_count']);
        $this->assertSame(
            [
                ['owner' => (int) $customer->id, 'guest' => 1, 'product' => self::THE_PRODUCT, 'quantity' => 1],
                ['owner' => (int) $customer->id, 'guest' => 0, 'product' => self::THE_PRODUCT, 'quantity' => self::LINES_ORDERED],
            ],
            $this->everyCartLine(),
            'the guest\'s line keeps the quantity it had, and the customer has a line of their own',
        );
        $this->assertNotSame(
            'group-' . $customer->id . 'g',
            DB::table('carts')->where('is_guest', 0)->value('cart_group_id'),
            'and that line is in a cart group of its own, not the group the guest\'s line is in',
        );
    }
}
