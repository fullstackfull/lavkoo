<?php

namespace Tests\Feature\Settings;

use App\Utils\ProductManager;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Modules\Blog\app\Models\BlogCategory;
use Modules\Blog\app\Traits\BlogCategoryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * The operator says in which order a list of the shop stands, and whether what is sold out or closed is left out of it. Every list is asked
 * for where a customer or the app meets it, once under one choice and once under another.
 */
class TheListsOfTheShopStandInTheOrderOfTheOperatorTest extends TestCase
{
    use BlogCategoryTrait, OpensTheWholeShop, SetsAnOperatingRule;

    private const FIRST_BY_NAME = 14;

    private const LAST_BY_NAME = 15;

    private const CLEARANCE = '/api/v1/products/clearance-sale?limit=20&offset=1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
        $this->anotherProductOfTheShop(id: self::LAST_BY_NAME, name: 'Zebra lamp');
        $this->anotherProductOfTheShop(id: self::FIRST_BY_NAME, name: 'Amber lamp');
        DB::table('stock_clearance_setups')->update(['offer_active_range_start' => null, 'offer_active_range_end' => null]);
        DB::table('stock_clearance_products')->where('added_by', 'seller')->update(['added_by' => 'vendor']);
        $this->operatingRule(key: 'stock_clearance_vendor_offer_in_homepage', value: 1);
        $this->signIn();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public static function listsOfProducts(): array
    {
        return [
            'what came last' => ['new_arrival_product_list_priority', '/api/v1/products/new-arrival?limit=20&offset=1', 'products'],
            'a flash deal' => ['flash_deal_priority', '/api/v1/flash-deals/products/1?limit=20', 'products'],
            'the products of a shop' => ['vendor_product_list_priority', '/api/v1/seller/shop-21/products?limit=20&offset=1', 'products'],
            'the clearance sale' => ['stock_clearance_product_list_priority', self::CLEARANCE, 'products'],
        ];
    }

    #[DataProvider('listsOfProducts')]
    public function test_the_products_stand_in_the_order_of_the_operator(string $setting, string $address, string $key): void
    {
        foreach (['a_to_z', 'z_to_a'] as $order) {
            $this->operatingRule(key: $setting, value: $this->choice(order: $order));
            $orders[] = $this->productsAt(address: $address, key: $key);
        }

        $this->assertSame([[self::FIRST_BY_NAME, self::LAST_BY_NAME], [self::LAST_BY_NAME, self::FIRST_BY_NAME]], $orders);
    }

    public function test_what_is_sold_out_is_left_out_of_a_search_only_where_the_operator_says_so(): void
    {
        DB::table('products')->where('id', self::FIRST_BY_NAME)->update(['current_stock' => 0]);
        foreach (['default', 'hide'] as $soldOut) {
            $this->operatingRule(key: 'searched_product_list_priority', value: $this->choice(order: 'latest_created', soldOut: $soldOut));
            $found = collect(ProductManager::search_products(request: request(), name: 'lamp')['products'])->pluck('id')->map(intval(...))->all();
            $answers[] = in_array(self::FIRST_BY_NAME, $found, true);
        }

        $this->assertSame([true, false], $answers);
    }

    public function test_what_the_shops_clear_out_is_shown_beside_the_platforms_own_only_while_the_operator_lets_it(): void
    {
        foreach ([1, 0] as $value) {
            $this->operatingRule(key: 'stock_clearance_vendor_offer_in_homepage', value: $value);
            $shown[] = [$this->productsAt(address: self::CLEARANCE, key: 'products') !== [], $this->allAt(address: self::CLEARANCE, key: 'products') === [WholeShop::IN_HOUSE_PRODUCT]];
        }

        $this->assertSame([[true, false], [false, true]], $shown);
    }

    public function test_the_shops_that_clear_out_stand_in_the_order_the_operator_dragged_them_into(): void
    {
        DB::table('stock_clearance_products')->where('product_id', self::LAST_BY_NAME)->update(['shop_id' => WholeShop::OTHER_SHOP_ID]);
        $this->operatingRule(key: 'stock_clearance_product_list_priority', value: $this->choice(order: 'default'));
        foreach ([[WholeShop::SHOP_ID, WholeShop::OTHER_SHOP_ID], [WholeShop::OTHER_SHOP_ID, WholeShop::SHOP_ID]] as $shops) {
            $this->operatingRule(key: 'stock_clearance_vendor_priority', value: $shops);
            $orders[] = $this->productsAt(address: self::CLEARANCE, key: 'products');
        }

        $this->assertSame([[self::FIRST_BY_NAME, self::LAST_BY_NAME], [self::LAST_BY_NAME, self::FIRST_BY_NAME]], $orders);
    }

    public function test_a_shop_nobody_put_in_the_line_comes_after_the_shops_that_stand_in_it(): void
    {
        DB::table('stock_clearance_products')->where('product_id', self::LAST_BY_NAME)->update(['shop_id' => WholeShop::OTHER_SHOP_ID]);
        $this->operatingRule(key: 'stock_clearance_product_list_priority', value: $this->choice(order: 'a_to_z'));
        $this->operatingRule(key: 'stock_clearance_vendor_priority', value: [(string) WholeShop::OTHER_SHOP_ID]);

        $this->assertSame([self::LAST_BY_NAME, self::FIRST_BY_NAME], $this->productsAt(address: self::CLEARANCE, key: 'products'));
    }

    public function test_the_second_page_of_the_clearance_sale_is_not_the_first_again(): void
    {
        foreach ([1, 2] as $page) {
            $pages[] = $this->allAt(address: "/api/v1/products/clearance-sale?limit=2&offset=$page", key: 'products');
        }

        $this->assertCount(2, $pages[1]);
        $this->assertSame([], array_intersect(...$pages));
    }

    public function test_the_shops_stand_in_the_order_of_the_operator_in_the_app_and_on_the_site(): void
    {
        DB::table('shops')->where('id', WholeShop::SHOP_ID)->update(['name' => 'Zaatar and more']);
        DB::table('shops')->where('id', WholeShop::OTHER_SHOP_ID)->update(['name' => 'Almond and more']);
        foreach (['a_to_z', 'z_to_a'] as $order) {
            $this->operatingRule(key: 'vendor_list_priority', value: $this->choice(order: $order));
            $inTheApp[] = $this->shopsOfTheApp();
            $onTheSite[] = $this->shopsOfTheSite();
        }

        $this->assertSame([['shop-22', 'shop-21'], ['shop-21', 'shop-22']], $inTheApp);
        $this->assertSame([['shop-22', 'shop-21'], ['shop-21', 'shop-22']], $onTheSite);
    }

    public function test_a_shop_that_is_away_is_left_out_of_the_list_only_where_the_operator_says_so(): void
    {
        DB::table('shops')->where('id', WholeShop::SHOP_ID)->update(['vacation_status' => 1, 'vacation_duration_type' => 'until_change']);
        foreach (['default', 'hide'] as $away) {
            $this->operatingRule(key: 'vendor_list_priority', value: ['vacation_mode_sorting' => $away] + $this->choice(order: 'first_created'));
            $answers[$away] = [in_array('shop-21', $this->shopsOfTheApp(), true), in_array('shop-21', $this->shopsOfTheSite(), true)];
        }

        $this->assertSame(['default' => [true, true], 'hide' => [false, false]], $answers);
    }

    public function test_the_form_of_the_list_of_shops_can_say_none_for_a_shop_that_is_away(): void
    {
        $form = (string) file_get_contents(resource_path('views/admin-views/business-settings/priority-setup/partial/vendor-list.blade.php'));
        preg_match_all('/name="vendor_list_priority\[vacation_mode_sorting\]" value="(\w+)"/', $form, $values);

        $this->assertSame(['desc', 'hide', 'default'], $values[1]);
    }

    public function test_the_categories_of_the_blog_stand_in_the_order_of_the_operator(): void
    {
        DB::table('blog_categories')->delete();
        foreach (['Berries', 'Apples'] as $name) {
            $this->shop->row('blog_categories', WholeShop::PLATFORM, ['name' => $name, 'slug' => strtolower($name), 'status' => 1]);
        }
        foreach (['a_to_z', 'z_to_a'] as $order) {
            $this->operatingRule(key: 'blog_category_list_priority', value: $this->choice(order: $order));
            $orders[] = $this->getPriorityWiseBlogCategoryQuery(query: BlogCategory::query())->pluck('name')->all();
        }

        $this->assertSame([['Apples', 'Berries'], ['Berries', 'Apples']], $orders);
    }

    private function choice(string $order, string $soldOut = 'default'): array
    {
        return ['custom_sorting_status' => 1, 'sort_by' => $order, 'out_of_stock_product' => $soldOut, 'temporary_close_sorting' => 'default', 'vacation_mode_sorting' => 'default', 'minimum_rating_point' => '', 'duration' => 0];
    }

    private function anotherProductOfTheShop(int $id, string $name): void
    {
        $product = (array) DB::table('products')->find(WholeShop::PRODUCT);
        DB::table('products')->insert(['id' => $id, 'name' => $name, 'slug' => "lamp-$id", 'code' => "CODE$id"] + $product);
        $member = (array) DB::table('flash_deal_products')->where(['flash_deal_id' => 1, 'product_id' => WholeShop::PRODUCT])->first();
        DB::table('flash_deal_products')->insert(['id' => 900 + $id, 'product_id' => $id] + $member);
        $cleared = (array) DB::table('stock_clearance_products')->where('product_id', WholeShop::PRODUCT)->first();
        DB::table('stock_clearance_products')->insert(['id' => 900 + $id, 'product_id' => $id] + $cleared);
    }

    /** @return list<int> the two products of this test, as they stand in the list */
    private function productsAt(string $address, string $key): array
    {
        return array_values(array_intersect($this->allAt(address: $address, key: $key), [self::FIRST_BY_NAME, self::LAST_BY_NAME]));
    }

    /** @return list<int> */
    private function allAt(string $address, string $key): array
    {
        $answer = $this->getJson($address, ['Authorization' => 'Bearer the-token-the-app-holds'])->assertOk()->json($key);

        return array_map(intval(...), array_column($answer, 'id'));
    }

    /** @return list<string> */
    private function shopsOfTheApp(): array
    {
        $sellers = $this->getJson('/api/v1/seller/list/all?limit=20&offset=1')->assertOk()->json('sellers');

        return $this->shopsAmong(array_map(static fn (array $seller): string => (string) data_get($seller, 'shop.slug'), $sellers));
    }

    /** @return list<string> */
    private function shopsOfTheSite(): array
    {
        return $this->shopsAmong(collect($this->get('/vendors')->assertOk()->viewData('vendorsList')->items())->pluck('slug')->all());
    }

    /** @param array<int, string> $slugs @return list<string> */
    private function shopsAmong(array $slugs): array
    {
        return array_values(array_intersect($slugs, ['shop-21', 'shop-22']));
    }
}
