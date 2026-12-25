<?php

namespace Tests\Feature\Security;

use App\Models\Seller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * What `Seller::orders()` hands over, and why the id in `orders.seller_id` is not an answer on its own.
 *
 * An in-house order -- one the platform sold out of its own shop -- is written with `seller_is` of `admin` and `seller_id` of **1**, which
 * is the ADMIN's id and not a seller's. `CartManager::addToCart()` writes it: `'seller_id' => ($product->added_by == 'admin') ? 1 :
 * $product->user_id`, and `OrderManager` carries the cart group's pair onto the order. So the number 1 in that column means the platform
 * when the flag beside it says `admin`, and means the first vendor who ever registered when it says `seller`. The column is a placeholder
 * for one of those two and a foreign key for the other.
 *
 * `Seller::orders()` asked by the id alone, so every order the platform sold in house came back as vendor 1's. Its neighbours in the same
 * model do ask the whole question -- `product()` adds `added_by = 'seller'` and `coupon()` adds `coupon_bearer = 'seller'` -- which is what
 * made this one visible.
 *
 * WHERE THE NUMBER WAS SHOWN. Eight call sites read this relation, and none of them narrowed it:
 *
 *  * `RestAPI/v1/SellerController::getSellerList()` -- the customer app's shop list, as `orders_count` on the card, AND its `top` filter,
 *    which is `whereHas('orders')`: vendor 1 was a top seller on the strength of the platform's own sales.
 *  * `Web/WebController::vendorList()` and `Services/Theme/SectionDataResolver` -- the same card on the website and in a theme section.
 *  * `Traits/CacheManagerTrait` (three sites) and `Services/ShopService` -- the cached shop lists that feed both.
 *  * `Repositories/VendorRepository` -- the admin's vendor list, where it is also a sort key, and `admin-views/vendor/view.blade.php`, where
 *    it is the headline figure on a vendor's page.
 *
 * `admin-views/vendor/index.blade.php` is the one place that knew: it loads the relation and then filters `seller_is` in PHP. That filter is
 * now redundant and is left where it is -- a view that says out loud which orders it means is not a defect.
 *
 * NOT CHANGED: `order_type`. A till sale is a real order of this seller's and belongs in a count of what they have sold; which of the two
 * kinds a given badge means is the caller's question, and `ThePanelBadgesCountTheirOwnOrdersTest` is where the panel's badges answer it.
 */
class ASellersOrderCountIsNotTheInHouseShopsTest extends VendorPanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->theWorldOfOrders();
        $this->givePlatformAFavicon();
    }

    /** The shop list prepends the in-house shop as a seller of id 0, whose picture is the platform's favicon. */
    private function givePlatformAFavicon(): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => 'company_fav_icon'],
            ['value' => json_encode(['key' => 'favicon.png', 'path' => '', 'status' => 200])],
        );
        Cache::forget(CACHE_BUSINESS_SETTINGS_TABLE);
        Cache::forget('company_fav_icon');
    }

    /**
     * Five orders, of which two are this seller's.
     *
     * The three in-house ones are the shapes the platform actually writes: `seller_id` 1 beside the flag `admin`, which is the one that
     * collides with the first vendor's id, and `seller_id` 0, which the in-house SHOP row carries (`Helpers::inHouseShopUpdate()`).
     */
    private function theWorldOfOrders(): void
    {
        $rows = [
            [600001, self::SELLER, 'seller'],
            [600002, self::SELLER, 'seller'],
            [600011, 1, 'admin'],
            [600012, 1, 'admin'],
            [600013, 0, 'admin'],
            [600021, self::OTHER_SELLER, 'seller'],
        ];

        foreach ($rows as [$id, $sellerId, $sellerIs]) {
            DB::table('orders')->insert([
                'id' => $id, 'customer_id' => 70 + $id % 10, 'is_guest' => 0, 'seller_id' => $sellerId, 'seller_is' => $sellerIs,
                'order_status' => 'delivered', 'order_type' => 'default_type', 'order_amount' => 200,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    // ---- the relation itself, which is the one place every caller reads ------------------------------------------------------------

    public function test_the_relation_hands_a_seller_only_the_orders_that_seller_took(): void
    {
        $this->assertSame(
            [600001, 600002],
            Seller::findOrFail(self::SELLER)->orders()->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            'the platform sold three orders out of its own shop, two of them under this vendor\'s id as a placeholder',
        );
    }

    public function test_the_count_every_shop_card_shows_is_the_shops_own(): void
    {
        $this->assertSame(2, (int) Seller::query()->withCount('orders')->findOrFail(self::SELLER)->orders_count);
        $this->assertSame(1, (int) Seller::query()->withCount('orders')->findOrFail(self::OTHER_SELLER)->orders_count);
    }

    /** The other half of the same read: `whereHas('orders')` is how the app decides a shop is worth listing as a top seller. */
    public function test_a_seller_the_platforms_own_sales_are_filed_under_is_not_a_top_seller(): void
    {
        DB::table('orders')->whereIn('id', [600001, 600002])->delete();

        $this->assertSame(
            [self::OTHER_SELLER],
            Seller::query()->whereHas('orders')->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            'this vendor has sold nothing of its own: the three orders left under its id are the platform\'s',
        );
    }

    // ---- and the number a customer is actually shown -------------------------------------------------------------------------------

    /**
     * The card the customer app draws for each shop, and the in-house shop beside them.
     *
     * The controller's own in-house figure is the proof of what the number means: it prepends a seller of id 0 for the platform's shop and
     * counts `Order::where(['seller_is' => 'admin'])`. The platform's three sales belong to THAT card. They were being counted twice --
     * once there, and once more as vendor 1's -- and the two cards sat next to each other in the same list.
     */
    public function test_the_apps_shop_list_shows_each_shop_its_own_order_count(): void
    {
        $sellers = $this->getJson('/api/v1/seller/list/all')->assertOk()->json('sellers');

        $this->assertSame(
            [0 => 3, self::SELLER => 2, self::OTHER_SELLER => 1],
            collect($sellers)
                ->mapWithKeys(static fn (array $seller): array => [(int) $seller['id'] => (int) $seller['orders_count']])
                ->sortKeys()
                ->all(),
            'seller 0 is the platform\'s own shop, and the three in-house orders are its own',
        );
    }

    /** A platform that has uploaded no favicon still has its shops: the in-house one is listed with no picture, as a seller without one is. */
    public function test_the_apps_shop_list_is_answered_where_the_platform_has_no_favicon(): void
    {
        DB::table('business_settings')->where('type', 'company_fav_icon')->delete();
        Cache::flush();

        foreach (['all', 'top'] as $list) {
            $sellers = $this->getJson("/api/v1/seller/list/{$list}")->assertOk()->json('sellers');

            $this->assertSame(['key' => null, 'path' => null, 'status' => 404], collect($sellers)->firstWhere('id', 0)['image_full_url'], $list);
        }
    }
}
