<?php

namespace Tests\Support\Wholesale;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Admin;
use App\Models\WholesaleGroup;
use App\Models\WholesaleMember;
use App\Models\WholesalePrice;
use App\Services\Wholesale\WholesaleBuyer;
use App\Services\Wholesale\WholesalePrices;
use App\Services\Wholesale\WholesaleSettings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;

/** The whole shop with one group of customers in it. A product costs 100, and 98 to everybody. */
trait SellsWholesale
{
    use OpensTheWholeShop;

    private WholesaleGroup $group;

    protected function openTheShopThatSellsWholesale(bool $isOn = true, bool $bySellers = false, bool $withCoupons = false): void
    {
        $this->openTheWholeShop();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        foreach ([...WholesaleSettings::TABLES, 'stock_clearance_products', 'carts', 'cart_shippings'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('products')->update(['fulfillment_provider' => null, 'purchase_price' => 10]);
        foreach (DB::table('products')->pluck('variation', 'id') as $id => $kinds) {
            DB::table('products')->where('id', $id)->update(['variation' => json_encode(array_map(static fn (array $kind): array => ['purchase_price' => 10] + $kind, json_decode((string) $kinds, true) ?: []))]);
        }
        $this->switch(settings: [WholesaleSettings::STATUS => $isOn, WholesaleSettings::BY_SELLERS => $bySellers, WholesaleSettings::COUPONS => $withCoupons]);
        $this->group = WholesaleGroup::query()->create(['name' => 'Pharmacies', 'is_active' => true, 'percent' => 0, 'minimum_order' => 0]);
    }

    /** @param array<string, bool> $settings */
    protected function switch(array $settings): void
    {
        foreach ($settings as $setting => $isOn) {
            DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => $isOn ? '1' : '0']);
        }
        Cache::flush();
        $this->forgetWhoBuys();
    }

    /** Every request of a customer is a process of its own in a shop, and one process in a test. */
    protected function forgetWhoBuys(): void
    {
        app()->forgetInstance(WholesaleBuyer::class);
        app()->forgetInstance(WholesalePrices::class);
    }

    protected function enter(int $customerId = WholeShop::CUSTOMER_ID, ?WholesaleGroup $group = null): WholesaleMember
    {
        return WholesaleMember::query()->create(['user_id' => $customerId, 'group_id' => ($group ?? $this->group)->id]);
    }

    protected function price(float $price, int $productId = WholeShop::IN_HOUSE_PRODUCT, int $from = 1, string $variant = '', ?int $sellerId = null, ?WholesaleGroup $group = null): WholesalePrice
    {
        return WholesalePrice::query()->create([
            'group_id' => ($group ?? $this->group)->id, 'product_id' => $productId, 'price' => $price, 'from_quantity' => $from, 'variant' => $variant, 'seller_id' => $sellerId,
        ]);
    }

    protected function putInTheBasket(int $quantity, int $productId = WholeShop::IN_HOUSE_PRODUCT, int $customerId = WholeShop::CUSTOMER_ID, int $isGuest = 0): int
    {
        $isOfThePlatform = $productId === WholeShop::IN_HOUSE_PRODUCT;
        $seller = $productId === WholeShop::OTHER_PRODUCT ? WholeShop::OTHER_SHOP_ID : WholeShop::SHOP_ID;
        $groupId = "$customerId-" . ($isOfThePlatform ? 'platform' : $seller);
        DB::table('cart_shippings')->updateOrInsert(['cart_group_id' => $groupId], ['shipping_method_id' => 1, 'shipping_cost' => 12]);

        return DB::table('carts')->insertGetId([
            'customer_id' => $customerId, 'cart_group_id' => $groupId, 'product_id' => $productId, 'product_type' => 'physical', 'color' => '#FF0000',
            'choices' => json_encode(['choice_1' => 'L']), 'variations' => json_encode(['color' => 'Red', 'Size' => 'L']), 'variant' => 'Red-L', 'quantity' => $quantity, 'price' => 100, 'tax' => 0,
            'discount' => 2, 'tax_model' => 'exclude', 'slug' => "lamp-$productId", 'name' => "Lamp $productId", 'thumbnail' => 'lamp.png', 'seller_id' => $isOfThePlatform ? 1 : $seller,
            'seller_is' => $isOfThePlatform ? 'admin' : 'seller', 'shop_info' => 'Shop', 'shipping_cost' => 0, 'shipping_type' => 'order_wise', 'is_guest' => $isGuest, 'is_checked' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The customer on the website and in the app, which sends the token it holds. */
    protected function signInAsMember(): void
    {
        $this->signIn();
        $this->withToken('the-token-the-app-of-this-customer-holds');
        $this->enter();
    }

    protected function asAdmin(int $id = 1): self
    {
        return $this->flushHeaders()->actingAs(Admin::query()->findOrFail($id), 'admin');
    }
}
