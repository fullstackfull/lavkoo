<?php

namespace Tests\Feature\Storefront;

use App\Models\Shop;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\SectionDataResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Security\VendorPanelTestCase;

/** A shop whose products are all sold in other markets is not offered to the customers of this one, on the website or in the app. */
class AMarketListsTheShopsThatSellInItTest extends VendorPanelTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasColumn('products', 'storefront_country')) {
            (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        }
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        DB::table('products')->update(['status' => 1, 'request_status' => 1, 'storefront_country' => 'SA']);
        DB::table('products')->where(['added_by' => 'seller', 'user_id' => self::OTHER_SELLER])->update(['storefront_country' => 'KW']);
        DB::table('business_settings')->updateOrInsert(['type' => 'company_fav_icon'], ['value' => json_encode(['key' => 'favicon.png', 'path' => '', 'status' => 200])]);
        StorefrontCatalog::flush();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    #[TestWith(['SA', [self::SELLER]])]
    #[TestWith(['KW', [self::OTHER_SELLER]])]
    public function test_the_shops_of_a_section_and_of_the_list_of_the_app_sell_in_this_market(string $market, array $sellers): void
    {
        $this->serveMarket($market);

        $this->assertSame($sellers, app(SectionDataResolver::class)->vendors(limit: 24)->where('author_type', '!=', 'admin')->pluck('seller_id')->map(intval(...))->values()->all());

        $sent = $this->getJson('/api/v1/seller/list/all', ['X-Storefront' => $market])->assertOk()->json('sellers');
        $this->assertSame($sellers, collect($sent)->pluck('id')->map(intval(...))->filter()->values()->all());
    }

    public function test_a_shop_without_a_product_yet_stays_in_the_list(): void
    {
        DB::table('products')->where(['added_by' => 'seller', 'user_id' => self::OTHER_SELLER])->delete();
        $this->serveMarket('SA');

        $this->assertEqualsCanonicalizing([self::SELLER, self::OTHER_SELLER], $this->sellersListed());
    }

    public function test_while_storefronts_are_off_every_shop_is_listed(): void
    {
        config(['gcc.storefronts.enabled' => false]);

        $this->assertEqualsCanonicalizing([self::SELLER, self::OTHER_SELLER], $this->sellersListed());
    }

    /** @return list<int> */
    private function sellersListed(): array
    {
        return Shop::active()->sellingInCurrentStorefront()->pluck('seller_id')->map(intval(...))->all();
    }

    private function serveMarket(string $country): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $country));
    }
}
