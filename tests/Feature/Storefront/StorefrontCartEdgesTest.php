<?php

namespace Tests\Feature\Storefront;

use App\Http\Controllers\Customer\SystemController;
use App\Http\Controllers\Web\CartController as WebCartController;
use App\Models\User;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Utils\CartManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsTheRestockRequestTables;

/**
 * The places where a cart crosses storefronts or loses its product: logging in with a guest cart that holds two countries, a row whose
 * product is gone, the shipping choice of a cart group, and the restock request. Each country's rows stay in that country's cart, nothing
 * is left that cannot be removed, and the behaviour while storefronts are off is the one it always was.
 */
class StorefrontCartEdgesTest extends ApiAddressTestCase
{
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsTheRestockRequestTables;

    private const GUEST_ID = 777;

    private const ANOTHER_GUEST = 888;

    private const MISSING_PRODUCT = 99;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCartWorld();
        $this->seedTwoCountries();
        $this->insertCopyOfProduct(id: 3, of: 1, slug: 'second-sa');
        $this->insertCopyOfProduct(id: 4, of: 2, slug: 'second-ae');
        DB::table('shipping_methods')->insert(['id' => 1, 'title' => 'Standard', 'cost' => 25, 'status' => 1]);
    }

    private function insertCopyOfProduct(int $id, int $of, string $slug): void
    {
        DB::table('products')->insert(DB::table('products')->where('id', $of)->get()->map(fn ($row) => array_merge((array) $row, ['id' => $id, 'slug' => $slug]))->all());
    }

    /** The shop's own shipping with one cost per order: the only mode in which a shipping choice is kept for a cart group. */
    private function useOrderWiseShipping(): void
    {
        DB::table('business_settings')->insert(['type' => 'shipping_method', 'value' => 'inhouse_shipping']);
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    private function serveRequestFrom(string $country): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $country));
    }

    private function guestAdds(int $productId, string $storefront): void
    {
        $this->withHeader('X-Storefront', $storefront)->postJson('/api/v1/cart/add', ['id' => $productId, 'quantity' => 1, 'guest_id' => self::GUEST_ID])->assertOk()->assertJsonPath('status', 1);
    }

    /** A customer who already shops both countries, and a guest who added a product from each. */
    private function customerAndAGuestWhoShopBothCountries(): User
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 3, 100, group: 'sa-group');
        $this->cartRow($customer->id, 4, 250, group: 'ae-group');
        $this->guestAdds(productId: 1, storefront: 'SA');
        $this->guestAdds(productId: 2, storefront: 'AE');

        return $customer;
    }

    /** @return array<int, array{customer: int, guest: int, group: string}> by product id */
    private function rowsOfTheTwoProducts(): array
    {
        return DB::table('carts')->whereIn('product_id', [1, 2])->get()->mapWithKeys(fn ($row) => [(int) $row->product_id => ['customer' => (int) $row->customer_id, 'guest' => (int) $row->is_guest, 'group' => $row->cart_group_id]])->all();
    }

    public function test_logging_in_through_the_api_moves_the_guests_rows_of_both_countries_into_the_cart_of_each_country(): void
    {
        $customer = $this->customerAndAGuestWhoShopBothCountries();

        $this->asCustomer($customer)->withHeader('X-Storefront', 'AE')->postJson('/api/v1/cart/get-merge-guest-cart', ['cart_guest_id' => self::GUEST_ID])->assertOk();

        $this->assertSame([
            1 => ['customer' => $customer->id, 'guest' => 0, 'group' => 'sa-group'],
            2 => ['customer' => $customer->id, 'guest' => 0, 'group' => 'ae-group'],
        ], $this->rowsOfTheTwoProducts(), 'the login was served from the UAE, and the Saudi row still reached the Saudi cart');
    }

    public function test_logging_in_on_the_website_moves_the_guests_rows_of_both_countries_into_the_cart_of_each_country(): void
    {
        $customer = $this->customerAndAGuestWhoShopBothCountries();
        $this->actingAs($customer, 'customer');
        session()->put('guest_id', self::GUEST_ID);
        $this->serveRequestFrom('SA');

        CartManager::cartListSessionToDatabase();

        $this->assertSame([
            1 => ['customer' => $customer->id, 'guest' => 0, 'group' => 'sa-group'],
            2 => ['customer' => $customer->id, 'guest' => 0, 'group' => 'ae-group'],
        ], $this->rowsOfTheTwoProducts());
        $this->assertSame(['SA'], [StorefrontContext::current()->country], 'and the storefront of the request is the one it was');
    }

    // ---- the id the merge accepts (A2-07) --------------------------------------------------------------------------------------------

    /**
     * `APIGuestMiddleware` asks `GuestIdentifier` what a guest identifier is, in front of every guest route. Neither door into the merge
     * is behind that question: this one reads `cart_guest_id`, a parameter the gate does not look at, and the two v1 social-auth
     * controllers hand `$request->guest_id` over from the auth group, which the gate does not sit in front of.
     *
     * `777.0` is the proof that survives either engine: it is not a shape any guest was ever given, and both MySQL and SQLite still read
     * it as the number 777 when they compare it with a `bigInteger` column -- so without the rule it merges the cart of guest 777.
     */
    public function test_a_merge_of_a_guest_id_that_is_not_an_identifier_moves_nothing(): void
    {
        $customer = $this->customerAndAGuestWhoShopBothCountries();

        $this->asCustomer($customer)->withHeader('X-Storefront', 'AE')
            ->postJson('/api/v1/cart/get-merge-guest-cart', ['cart_guest_id' => '777.0'])->assertOk();

        $this->assertSame([
            1 => ['customer' => self::GUEST_ID, 'guest' => 1, 'group' => $this->groupOfTheGuestsRow(1)],
            2 => ['customer' => self::GUEST_ID, 'guest' => 1, 'group' => $this->groupOfTheGuestsRow(2)],
        ], $this->rowsOfTheTwoProducts(), 'the rows are still the guest\'s, and nothing of the customer\'s was touched');
    }

    /**
     * The number below the floor `GuestIdentifier` mints from, which is the value a lenient server turns a WORD into: a non-numeric
     * `cart_guest_id` reaches a `bigInteger` column as 0 (MySQL 1366 on a strict one), so whatever sits under guest 0 was every such
     * caller's to take.
     */
    public function test_a_merge_of_guest_zero_moves_nothing(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        DB::table('carts')->insert([
            'customer_id' => 0, 'is_guest' => true, 'cart_group_id' => 'nobodys-group', 'product_id' => 1, 'quantity' => 1,
            'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1, 'product_type' => 'physical',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')
            ->postJson('/api/v1/cart/get-merge-guest-cart', ['cart_guest_id' => 0])->assertOk();

        $this->assertSame(
            [1 => ['customer' => 0, 'guest' => 1, 'group' => 'nobodys-group']],
            DB::table('carts')->where('product_id', 1)->get()->mapWithKeys(fn ($row) => [(int) $row->product_id => ['customer' => (int) $row->customer_id, 'guest' => (int) $row->is_guest, 'group' => $row->cart_group_id]])->all(),
        );
    }

    /** With the policy on, the id has to be one the shop issued -- the question the API gate asks, now asked at this door too. */
    public function test_a_merge_of_a_number_the_shop_never_issued_moves_nothing_once_the_policy_is_on(): void
    {
        $customer = $this->customerAndAGuestWhoShopBothCountries();
        $this->createGuestUsersTable();
        DB::table('guest_users')->insert(['id' => 1]);
        config(['gcc.identity.guest_id.must_be_issued' => true]);

        $this->asCustomer($customer)->withHeader('X-Storefront', 'AE')
            ->postJson('/api/v1/cart/get-merge-guest-cart', ['cart_guest_id' => self::GUEST_ID])->assertOk();

        $this->assertSame([
            1 => ['customer' => self::GUEST_ID, 'guest' => 1, 'group' => $this->groupOfTheGuestsRow(1)],
            2 => ['customer' => self::GUEST_ID, 'guest' => 1, 'group' => $this->groupOfTheGuestsRow(2)],
        ], $this->rowsOfTheTwoProducts(), 'guest 777 has no row in guest_users, so there is no guest of that number to merge');
    }

    /** The social-auth door: the v1 controllers pass the request, so the id is the caller's to name there as well. */
    public function test_the_login_merge_that_reads_the_request_takes_only_an_identifier(): void
    {
        $customer = $this->customerAndAGuestWhoShopBothCountries();
        $this->actingAs($customer, 'customer');
        $this->serveRequestFrom('SA');

        CartManager::cartListSessionToDatabase(Request::create('/social-login', 'POST', ['guest_id' => '777.0']));

        $this->assertSame([
            1 => ['customer' => self::GUEST_ID, 'guest' => 1, 'group' => $this->groupOfTheGuestsRow(1)],
            2 => ['customer' => self::GUEST_ID, 'guest' => 1, 'group' => $this->groupOfTheGuestsRow(2)],
        ], $this->rowsOfTheTwoProducts());
    }

    private function groupOfTheGuestsRow(int $productId): string
    {
        return DB::table('carts')->where(['product_id' => $productId, 'is_guest' => 1])->value('cart_group_id');
    }

    /** The real migration, so the primary key is production's. Named class, so it is declared once per process. */
    private function createGuestUsersTable(): void
    {
        Schema::dropIfExists('guest_users');
        if (!class_exists(\CreateGuestUsersTable::class, false)) {
            require database_path('migrations/2023_08_12_215346_create_guest_users_table.php');
        }
        (new \CreateGuestUsersTable())->up();
    }

    public function test_a_guests_row_of_a_country_the_customer_has_no_cart_in_makes_a_cart_group_of_its_own(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 3, 100, group: 'sa-group');
        $this->guestAdds(productId: 2, storefront: 'AE');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/cart/get-merge-guest-cart', ['cart_guest_id' => self::GUEST_ID])->assertOk();

        $merged = $this->rowsOfTheTwoProducts()[2];
        $this->assertSame([$customer->id, 0], [$merged['customer'], $merged['guest']]);
        $this->assertNotSame('sa-group', $merged['group'], 'a Saudi cart group does not take an Emirati row');
    }

    public function test_while_storefronts_are_off_a_login_merges_the_whole_guest_cart_into_the_first_group_as_before(): void
    {
        $customer = $this->customerAndAGuestWhoShopBothCountries();
        config(['gcc.storefronts.enabled' => false]);

        $this->asCustomer($customer)->postJson('/api/v1/cart/get-merge-guest-cart', ['cart_guest_id' => self::GUEST_ID])->assertOk();

        $this->assertSame(['sa-group', 'sa-group'], array_column($this->rowsOfTheTwoProducts(), 'group'));
    }

    public function test_a_row_whose_product_is_gone_can_still_be_removed(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-a');
        $orphan = $this->cartRow($customer->id, self::MISSING_PRODUCT, 5, group: 'group-a');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->deleteJson('/api/v1/cart/remove', ['key' => $orphan])->assertOk();

        $this->assertSame([1], $this->productsInTheCart());
    }

    public function test_removing_everything_also_removes_a_row_whose_product_is_gone(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-a');
        $this->cartRow($customer->id, self::MISSING_PRODUCT, 5, group: 'group-a');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->deleteJson('/api/v1/cart/remove-all', ['key' => 1])->assertOk();

        $this->assertSame([], $this->productsInTheCart());
    }

    public function test_checking_out_also_cleans_up_a_row_whose_product_is_gone(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-a');
        $this->cartRow($customer->id, self::MISSING_PRODUCT, 5, group: 'group-a');
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-a', 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->getJson('/api/v1/customer/order/place')->assertOk();

        $this->assertSame([], $this->productsInTheCart());
    }

    public function test_a_row_whose_product_is_gone_does_not_make_the_other_storefronts_rows_reachable(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 2, 250, group: 'group-ae');
        $this->cartRow($customer->id, self::MISSING_PRODUCT, 5, group: 'group-ae');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->deleteJson('/api/v1/cart/remove-all', ['key' => 1])->assertOk();

        $this->assertSame([2], $this->productsInTheCart(), 'the Emirati row is not the Saudi storefront\'s to remove, only the orphan is');
    }

    public function test_a_shipping_method_cannot_be_chosen_for_the_cart_group_of_another_storefront(): void
    {
        $this->serveAsHttpRequest('/api/v1/shipping-method/choose-for-order');
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-sa');
        $this->cartRow($customer->id, 2, 250, group: 'group-ae');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/shipping-method/choose-for-order', ['cart_group_id' => 'group-ae', 'id' => 1])->assertForbidden();

        $this->assertSame(0, DB::table('cart_shippings')->count());
    }

    public function test_a_shipping_method_cannot_be_chosen_for_the_cart_group_of_another_customer(): void
    {
        $this->serveAsHttpRequest('/api/v1/shipping-method/choose-for-order');
        $customer = $this->makeCustomer();
        $stranger = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-own');
        $this->cartRow($stranger->id, 1, 100, group: 'group-stranger');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/shipping-method/choose-for-order', ['cart_group_id' => 'group-stranger', 'id' => 1])->assertForbidden();

        $this->assertSame(0, DB::table('cart_shippings')->count());
    }

    public function test_a_shipping_method_can_still_be_chosen_for_one_group_and_for_all_groups_of_the_storefront(): void
    {
        $this->serveAsHttpRequest('/api/v1/shipping-method/choose-for-order');
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-sa');
        $this->cartRow($customer->id, 3, 100, group: 'group-sa-two');
        $this->cartRow($customer->id, 2, 250, group: 'group-ae');

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/shipping-method/choose-for-order', ['cart_group_id' => 'group-sa', 'id' => 1])->assertOk();
        $this->assertSame(['group-sa'], DB::table('cart_shippings')->pluck('cart_group_id')->all());

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->postJson('/api/v1/shipping-method/choose-for-order', ['cart_group_id' => 'all_cart_group', 'id' => 1])->assertOk();
        $this->assertEqualsCanonicalizing(['group-sa', 'group-sa-two'], DB::table('cart_shippings')->pluck('cart_group_id')->all(), 'every group of the storefront, and none of the other');
    }

    /** A method belongs to one market and its cost is typed in that market's money, so the app's step charges a basket a method of the basket's own market only (H1-14). */
    public function test_the_app_charges_a_cart_group_a_shipping_method_of_its_own_storefront_and_no_other(): void
    {
        $this->serveAsHttpRequest('/api/v1/shipping-method/choose-for-order');
        (require database_path('migrations/2026_12_22_100000_add_storefront_country_to_shipping_methods.php'))->up();
        DB::table('shipping_methods')->where('id', 1)->update(['storefront_country' => 'SA']);
        DB::table('shipping_methods')->insert(['id' => 2, 'title' => 'Emirati standard', 'cost' => 15, 'status' => 1, 'storefront_country' => 'AE']);
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 2, 250, group: 'group-ae');
        $choosing = fn (int $methodId) => $this->asCustomer($customer)->withHeader('X-Storefront', 'AE')
            ->postJson('/api/v1/shipping-method/choose-for-order', ['cart_group_id' => 'group-ae', 'id' => $methodId]);

        $choosing(1)->assertForbidden();
        $this->assertSame(0, DB::table('cart_shippings')->count(), 'the Saudi method was charged to an Emirati basket');

        $choosing(2)->assertOk();
        $this->assertSame([2 => 15.0], DB::table('cart_shippings')->pluck('shipping_cost', 'shipping_method_id')->map(fn ($cost) => (float) $cost)->all());
    }

    public function test_the_website_does_not_set_a_shipping_method_for_the_cart_group_of_another_storefront_either(): void
    {
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 2, 250, group: 'group-ae');

        $this->actingAs($customer, 'customer');
        $this->serveRequestFrom('SA');

        $response = app(SystemController::class)->setShippingMethod(Request::create('/set-shipping-method', 'GET', ['cart_group_id' => 'group-ae', 'id' => 1]));

        $this->assertSame(0, $response->getData(true)['status']);
        $this->assertSame(0, DB::table('cart_shippings')->count());
    }

    public function test_checking_out_one_storefront_of_a_legacy_mixed_group_keeps_the_shipping_choice_of_the_rows_left_behind(): void
    {
        $this->useOrderWiseShipping();
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100);
        $this->cartRow($customer->id, 2, 250);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 25]);

        $this->asCustomer($customer)->withHeader('X-Storefront', 'AE')->getJson('/api/v1/customer/order/place')->assertOk();

        $this->assertSame([1], $this->productsInTheCart());
        $this->assertSame(1, DB::table('cart_shippings')->count(), 'the Saudi row is still in that group, with the shipping it was given');
    }

    public function test_checking_out_a_group_that_holds_one_countrys_rows_still_removes_its_shipping_choice(): void
    {
        $this->useOrderWiseShipping();
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->cartRow($customer->id, 1, 100, group: 'group-sa');
        $this->cartRow($customer->id, 2, 250, group: 'group-ae');
        DB::table('cart_shippings')->insert([['cart_group_id' => 'group-sa', 'shipping_method_id' => 1, 'shipping_cost' => 25], ['cart_group_id' => 'group-ae', 'shipping_method_id' => 1, 'shipping_cost' => 25]]);

        $this->asCustomer($customer)->withHeader('X-Storefront', 'SA')->getJson('/api/v1/customer/order/place')->assertOk();

        $this->assertSame(['group-ae'], DB::table('cart_shippings')->pluck('cart_group_id')->all());
    }

    public function test_a_restock_request_for_a_product_only_another_storefront_sells_is_refused_and_creates_nothing(): void
    {
        $this->buildTheRestockRequestTables();
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->actingAs($customer, 'customer');
        $this->serveRequestFrom('SA');

        $response = $this->restockRequestFor(productId: 2);

        $this->assertSame('error', $response->getData(true)['status']);
        $this->assertSame(0, DB::table('restock_products')->count() + DB::table('restock_product_customers')->count());
    }

    public function test_while_storefronts_are_off_a_restock_request_for_a_product_that_is_not_active_is_taken_as_it_always_was(): void
    {
        $this->buildTheRestockRequestTables();
        $customer = $this->makeCustomer();
        DB::table('products')->where('id', 1)->update(['status' => 0]);
        $this->actingAs($customer, 'customer');

        $response = $this->restockRequestFor(productId: 1);

        $this->assertSame('success', $response->getData(true)['status']);
        $this->assertSame(1, DB::table('restock_product_customers')->count());
    }

    public function test_a_restock_request_for_a_product_the_storefront_sells_is_taken(): void
    {
        $this->buildTheRestockRequestTables();
        $customer = $this->makeCustomer();
        $this->switchStorefrontsOn();
        $this->actingAs($customer, 'customer');
        $this->serveRequestFrom('AE');

        $this->assertSame('success', $this->restockRequestFor(productId: 2)->getData(true)['status']);
    }

    private function restockRequestFor(int $productId): \Illuminate\Http\JsonResponse
    {
        return app(WebCartController::class)->addProductRestockRequest(Request::create('/cart/product-restock-request', 'POST', ['id' => $productId, 'product_variation_code' => '']));
    }

    /** The shop's own shipping with a cost per product: the mode in which the summary WRITES a line's shipping cost. */
    private function useProductWiseShipping(): void
    {
        DB::table('business_settings')->insert(['type' => 'shipping_method', 'value' => 'inhouse_shipping']);
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'product_wise']);
        DB::table('products')->where('id', 1)->update(['shipping_cost' => 7, 'multiply_qty' => 0]);
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
    }

    private function guestLine(int $guestId, string $group): int
    {
        return DB::table('carts')->insertGetId([
            'customer_id' => $guestId, 'is_guest' => true, 'cart_group_id' => $group, 'product_id' => 1,
            'quantity' => 1, 'price' => 100, 'seller_id' => 1, 'seller_is' => 'admin', 'is_checked' => 1,
            'product_type' => 'physical', 'shipping_cost' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function shippingCostOf(int $lineId): float
    {
        return (float) DB::table('carts')->where('id', $lineId)->value('shipping_cost');
    }

    /**
     * The order summary refreshes the shipping cost of a GUEST's line, which it never did.
     *
     * `CartManager::updateOrderSummaryShippingCost()` asked `request('guest_id')` whose cart it was, and the website does not send one:
     * a visitor's guest id lives in their session, which `get_cart_group_ids()` two methods above reads. So for every signed-out visitor
     * the selection was `customer_id = null`, the query returned nothing, and the per-product shipping cost of their lines was never
     * written -- while a signed-in customer's was.
     *
     * Called directly, and that is the point: the website's quantity route looks as though it covers this, but `update_cart_qty()` writes
     * `shipping_cost` on the line it is editing itself, so a route test is green whatever this method does. What this method answers for
     * is every OTHER line of the summary.
     */
    public function test_the_summary_writes_the_shipping_cost_of_the_guests_own_line(): void
    {
        $this->useProductWiseShipping();
        $line = $this->guestLine(guestId: self::GUEST_ID, group: 'guest-group');

        // The website sends no guest_id: a visitor's id is in their session, and this is the request that reaches the summary.
        $this->instance('request', Request::create('/cart', 'GET'));
        session(['guest_id' => self::GUEST_ID]);

        CartManager::updateOrderSummaryShippingCost();

        $this->assertSame(7.0, $this->shippingCostOf($line), 'the guest line is given the product\'s own shipping cost');
    }

    /**
     * And it writes nobody else's line, because the id it acts as is the session's and not the one the caller named.
     *
     * The group-id path is the one a caller can aim: `Helpers::sales_commission_before_order()` and `cart_grand_total(groupId:)` pass a
     * cart group straight through, and with a group named the owner filter is all that stands between the write and another shopper's
     * rows. `updateProductShippingCost()` UPDATES `carts.shipping_cost` and `shipping_type` and DELETES the group's `cart_shippings`
     * row, so this is a write and not a read.
     */
    public function test_the_summary_does_not_write_the_line_of_the_guest_the_caller_names(): void
    {
        $this->useProductWiseShipping();
        $someoneElse = $this->guestLine(guestId: self::ANOTHER_GUEST, group: 'someone-elses-group');

        $this->instance('request', Request::create('/cart', 'POST', ['guest_id' => self::ANOTHER_GUEST]));
        session(['guest_id' => self::GUEST_ID]);

        CartManager::updateOrderSummaryShippingCost('someone-elses-group');

        $this->assertSame(0.0, $this->shippingCostOf($someoneElse), 'the line of the guest the caller named is left alone');
    }
}
