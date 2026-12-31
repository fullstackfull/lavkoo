<?php

namespace Tests\Feature\Catalogue;

use App\Services\Catalogue\ProductFilterChoices;
use App\Services\Storefront\ChosenFilters;
use App\Utils\ProductManager;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\FillsMissingTables;
use Tests\TestCase;

/** What is in stock, what is on offer, the stars, the shade, the shop's own attributes and the price a customer reads: one question for the website and the app. */
class AListIsNarrowedByWhatStandsInItTest extends TestCase
{
    use BuildsProductCatalog;
    use FillsMissingTables;

    private const SIZE = 7;

    private const SKIN = 8;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->buildCatalogTables();
        DB::table('categories')->insert(['id' => self::CATEGORY, 'name' => 'Skincare', 'parent_id' => 0, 'position' => 0]);
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Money', 'symbol' => 'M', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['type' => 'system_default_currency'], ['value' => '1']);
        DB::table('shops')->insert(['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'name' => 'The shop', 'slug' => 'the-shop']);
        DB::table('attributes')->insert([['id' => self::SIZE, 'name' => 'Size'], ['id' => self::SKIN, 'name' => 'Skin']]);
        DB::table('colors')->insert([['id' => 1, 'name' => 'Rose', 'code' => '#FF0066'], ['id' => 2, 'name' => 'Sand', 'code' => '#C2B280']]);

        $this->goods(id: 1, price: 100, extra: ['discount' => 30, 'discount_type' => 'percent', 'current_stock' => 5, 'colors' => '["#FF0066"]']);
        $this->goods(id: 2, price: 80, extra: ['current_stock' => 0, 'colors' => '["#C2B280"]', 'choice_options' => $this->written([self::SIZE => ['50 ml']])]);
        $this->goods(id: 3, price: 75, extra: ['current_stock' => 4, 'choice_options' => $this->written([self::SIZE => ['50 ml', '100 ml'], self::SKIN => ['Dry']])]);
        $this->goods(id: 4, price: 60, extra: ['discount' => 10, 'discount_type' => 'flat', 'current_stock' => 0, 'choice_options' => $this->written([self::SIZE => ['150 ml'], self::SKIN => ['Dry', 'Oily']])]);
        foreach ([[1, 5], [1, 4], [2, 3], [3, 2]] as $number => [$product, $stars]) {
            DB::table('reviews')->insert(['id' => $number + 1, 'product_id' => $product, 'customer_id' => 1, 'rating' => $stars, 'status' => 1, 'comment' => '']);
        }
        $this->switch(on: true);
    }

    private function goods(int $id, float $price, array $extra): void
    {
        $this->insertProduct(id: $id, name: "Product $id", subCategory: null, extra: ['unit_price' => $price] + $extra + ['discount' => 0, 'discount_type' => 'flat', 'colors' => '[]', 'choice_options' => '[]']);
    }

    /** @param array<int, list<string>> $options by the number of the attribute */
    private function written(array $options): string
    {
        return json_encode(array_map(static fn (int $attribute, array $names): array => ['name' => "choice_$attribute", 'title' => 'x', 'options' => $names], array_keys($options), $options));
    }

    private function switch(bool $on): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => ProductFilterChoices::SETTING], ['value' => $on ? '1' : '0']);
        Cache::flush();
    }

    private function onTheWebsite(array $asked): LengthAwarePaginator
    {
        $request = Request::create('/products', 'GET', $asked);
        $this->app->instance('request', $request);

        return ProductManager::getProductListPage(request: $request, perPage: 20);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<int>}> */
    public static function questions(): array
    {
        return [
            'nothing' => [[], [1, 2, 3, 4]],
            'in stock' => [['in_stock' => '1'], [1, 3]],
            'on offer' => [['on_offer' => '1'], [1, 4]],
            'three stars and more' => [['min_rating' => '3'], [1, 2]],
            'a shade' => [['color_ids' => ['#FF0066']], [1]],
            'either of two shades' => [['color_ids' => ['#FF0066', '#C2B280']], [1, 2]],
            'an option, not the one its letters are part of' => [['attribute_options' => ['7:50 ml']], [2, 3]],
            'either of two options' => [['attribute_options' => ['7:50 ml', '7:150 ml']], [2, 3, 4]],
            'an option of each of two attributes' => [['attribute_options' => ['7:50 ml', '8:Dry']], [3]],
            'several at once' => [['in_stock' => '1', 'attribute_options' => ['8:Dry']], [3]],
            'what is not a filter' => [['in_stock' => '0', 'min_rating' => 'many', 'color_ids' => ['%'], 'attribute_options' => ['ml', '7:']], [1, 2, 3, 4]],
        ];
    }

    #[DataProvider('questions')]
    public function test_the_website_and_the_app_answer_the_same(array $asked, array $products): void
    {
        $website = $this->onTheWebsite($asked);
        $this->assertEqualsCanonicalizing($products, $website->pluck('id')->all());
        $this->assertSame(count($products), $website->total());

        $sent = array_map(static fn (mixed $value): mixed => is_array($value) ? json_encode($value) : $value, $asked);
        $app = $this->fillMissingTables(fn () => $this->postJson('/api/v1/products/filter', $sent + ['limit' => 20, 'offset' => 1, 'guest_id' => 1]))->assertOk()->json();
        $this->assertEqualsCanonicalizing($products, array_column($app['products'], 'id'));
        $this->assertSame(count($products), $app['total_size']);
    }

    public function test_a_price_is_the_one_the_customer_reads(): void
    {
        foreach ([[60, 72, [1]], [60, 80, [1, 2, 3]], [null, 55, [4]], [76, null, [2]]] as [$from, $to, $products]) {
            $this->assertEqualsCanonicalizing($products, $this->onTheWebsite(array_filter(['min_price' => $from, 'max_price' => $to]))->pluck('id')->all());
            $app = $this->fillMissingTables(fn () => $this->postJson('/api/v1/products/filter', array_filter(['price_min' => $from, 'price_max' => $to]) + ['limit' => 20, 'offset' => 1, 'guest_id' => 1]))->assertOk()->json();
            $this->assertEqualsCanonicalizing($products, array_column($app['products'], 'id'));
        }
        $whole = $this->fillMissingTables(fn () => $this->postJson('/api/v1/products/filter', ['limit' => 20, 'offset' => 1, 'guest_id' => 1]))->json();
        $this->assertEquals([50, 80], [$whole['min_price'], $whole['max_price']], 'the ends of the prices are of the same price');
    }

    public function test_only_what_some_product_answers_to_is_offered(): void
    {
        $offered = app(ProductFilterChoices::class)->ofTheListAt(request: Request::create('/products'));

        $this->assertSame([true, true, [4, 3]], [$offered['in_stock'], $offered['on_offer'], $offered['min_rating']]);
        $this->assertSame([['code' => '#FF0066', 'name' => 'Rose'], ['code' => '#C2B280', 'name' => 'Sand']], $offered['colors']);
        $this->assertSame([['id' => self::SIZE, 'name' => 'Size', 'options' => ['50 ml', '100 ml', '150 ml']], ['id' => self::SKIN, 'name' => 'Skin', 'options' => ['Dry', 'Oily']]], $offered['attributes']);

        DB::table('products')->update(['current_stock' => 3, 'discount' => 0, 'colors' => '[]', 'choice_options' => '[]']);
        DB::table('reviews')->delete();
        Cache::flush();
        $this->assertSame(app(ProductFilterChoices::class)->none(), app(ProductFilterChoices::class)->ofTheListAt(request: Request::create('/products')));
    }

    public function test_the_app_is_told_what_it_can_narrow_by_and_nothing_while_it_is_off(): void
    {
        $asked = fn () => $this->fillMissingTables(fn () => $this->postJson('/api/v1/products/filter-choices', ['guest_id' => 1]))->assertOk()->json();
        $this->assertSame(['Rose', 'Sand'], array_column($asked()['colors'], 'name'));

        $this->switch(on: false);
        $this->assertSame(app(ProductFilterChoices::class)->none(), $asked());
        $this->assertSame([], app(ProductFilterChoices::class)->ofTheListAt(request: Request::create('/products')));
    }

    public function test_what_was_chosen_is_said_and_can_be_taken_back(): void
    {
        $address = '/products?in_stock=1&min_rating=4&color_ids[]=%23FF0066&attribute_options[]=7:50+ml&sort_by=low-high';
        $chosen = app(ChosenFilters::class)->of(request: Request::create($address));

        $this->assertCount(4, $chosen);
        $this->assertSame(['Rose', '50 ml'], array_column(array_slice($chosen, 2), 'says'));
        $this->assertStringNotContainsString('in_stock', $chosen[0]['without']);
        $this->assertStringContainsString('min_rating=4', $chosen[0]['without']);
        $this->assertStringEndsWith('/products?sort_by=low-high', app(ChosenFilters::class)->addressWithoutAny(request: Request::create($address)));
    }

    /** All of it is ordered by few columns and one page is read whole: the page is the same part of the same list. */
    public function test_a_page_is_the_same_part_of_the_whole_list(): void
    {
        foreach ([null, 'latest', 'low-high', 'high-low', 'a-z', 'z-a', 'rating-low-high', 'rating-high-low'] as $order) {
            $whole = ProductManager::getProductListData(request: Request::create('/products', 'GET', ['sort_by' => $order]))->pluck('id')->values()->all();
            foreach ([1, 2] as $page) {
                $this->app->instance('request', Request::create('/products', 'GET', ['page' => $page]));
                $part = ProductManager::getProductListPage(request: Request::create('/products', 'GET', ['sort_by' => $order]), perPage: 3);
                $this->assertSame(array_slice($whole, ($page - 1) * 3, 3), $part->pluck('id')->all(), (string) $order);
                $this->assertSame(4, $part->total());
            }
        }
    }
}
