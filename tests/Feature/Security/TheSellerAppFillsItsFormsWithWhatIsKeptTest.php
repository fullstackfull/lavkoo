<?php

namespace Tests\Feature\Security;

use App\Models\Product;
use App\Services\Marketplace\SellerMarketScope;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** What the seller app reads into a form is what is kept, so saving the form again changes nothing the seller did not change. */
class TheSellerAppFillsItsFormsWithWhatIsKeptTest extends TestCase
{
    use OpensTheWholeShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['name' => 'Lamp', 'details' => 'A lamp.']);
        DB::table('translations')->insert([
            ['translationable_type' => Product::class, 'translationable_id' => WholeShop::PRODUCT, 'locale' => 'sa', 'key' => 'name', 'value' => 'مصباح'],
            ['translationable_type' => Product::class, 'translationable_id' => WholeShop::PRODUCT, 'locale' => 'sa', 'key' => 'description', 'value' => 'مصباح جميل'],
        ]);
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_the_form_of_a_product_carries_its_stored_name_and_not_the_name_in_the_language_of_the_reader(): void
    {
        foreach (['v3', 'v2'] as $version) {
            $form = $this->withToken(WholeShop::SHOP_TOKEN)->withHeader('lang', 'sa')->getJson("/api/{$version}/seller/products/edit/" . WholeShop::PRODUCT)->assertOk();

            $this->assertSame('Lamp', $form->json('name'), $version);
            $this->assertSame('A lamp.', $form->json('details'), $version);
            $this->assertContains('مصباح', array_column($form->json('translations'), 'value'), $version);
        }
    }

    public function test_the_reviews_are_found_by_the_name_the_seller_reads_and_name_who_wrote_them(): void
    {
        $found = $this->withToken(WholeShop::SHOP_TOKEN)->withHeader('lang', 'sa')->getJson('/api/v3/seller/shop-product-reviews?limit=10&offset=1&search=' . urlencode('مصباح'))->assertOk();

        $this->assertNotEmpty($found->json('reviews'));
        $this->assertSame([WholeShop::PRODUCT], array_values(array_unique(array_column($found->json('reviews'), 'product_id'))));
        $this->assertArrayHasKey('customer', $found->json('reviews.0'));
        $this->assertSame([], $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/shop-product-reviews?limit=10&offset=1&search=nothingiscalledthis')->assertOk()->json('reviews'));
    }

    public function test_a_shop_of_another_market_is_given_a_cost_for_every_category_and_keeps_what_it_types(): void
    {
        config([SellerMarketScope::SWITCH => true, 'gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        DB::table(SellerMarketScope::TABLE)->where('seller_id', WholeShop::SHOP_ID)->delete();
        DB::table(SellerMarketScope::TABLE)->insert(['seller_id' => WholeShop::SHOP_ID, 'staff_id' => SellerMarketScope::OWNER_STAFF_ID, 'country' => 'KW', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('category_shipping_costs')->delete();
        DB::table('category_shipping_costs')->insert(['seller_id' => WholeShop::SHOP_ID, 'category_id' => DB::table('categories')->where('position', 0)->value('id'), 'cost' => 9, 'storefront_country' => null]);

        $costs = $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/shipping/all-category-cost')->assertOk()->json('all_category_shipping_cost');

        $this->assertCount(DB::table('categories')->where('position', 0)->count(), $costs);
        $this->assertSame(['KW'], array_values(array_unique(array_column($costs, 'storefront_country'))));
        $this->assertCount(count($costs), $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/shipping/all-category-cost')->json('all_category_shipping_cost'), 'reading twice made a second row');

        $this->withToken(WholeShop::SHOP_TOKEN)->postJson('/api/v3/seller/shipping/set-category-cost', ['ids' => [$costs[0]['id']], 'cost' => [4], 'multiply_qty' => [1]])->assertOk();
        $this->assertGreaterThan(0, (float) DB::table('category_shipping_costs')->where('id', $costs[0]['id'])->value('cost'));
        $this->assertSame(9.0, (float) DB::table('category_shipping_costs')->whereNull('storefront_country')->value('cost'));
    }

    public function test_a_phone_number_of_the_shop_that_nobody_can_call_is_refused(): void
    {
        $before = DB::table('shops')->where('seller_id', WholeShop::SHOP_ID)->value('contact');

        $refused = $this->withToken(WholeShop::SHOP_TOKEN)->putJson('/api/v3/seller/shop-update', ['name' => 'Shop', 'address' => 'Street 1', 'contact' => '+96612']);

        $this->assertSame('contact', $refused->json('errors.0.error_code'));
        $this->assertSame($before, DB::table('shops')->where('seller_id', WholeShop::SHOP_ID)->value('contact'));
    }

    public function test_a_way_to_be_paid_says_which_market_it_is_for(): void
    {
        DB::table('withdrawal_methods')->update(['is_active' => 1, 'vendor_status' => 1, 'storefront_country' => 'KW']);
        $answer = $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/payment-information/withdrawal-method-list')->assertOk();
        $this->assertSame(['KW'], array_values(array_unique(array_column($answer->json('data'), 'country'))));

        DB::table('withdrawal_methods')->update(['storefront_country' => null]);
        $answer = $this->withToken(WholeShop::SHOP_TOKEN)->getJson('/api/v3/seller/payment-information/withdrawal-method-list')->assertOk();
        $this->assertSame(['SA'], array_values(array_unique(array_column($answer->json('data'), 'country'))));
    }
}
