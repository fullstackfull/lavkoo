<?php

namespace Tests\Feature\Performance;

use App\Models\Product;
use App\Utils\ProductManager;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** A page of a list the owner put in order is cut from that very order, and only the products it shows are read whole. */
class APageOfSortedGoodsIsReadAloneTest extends TestCase
{
    use BuildsProductCatalog;

    private const LISTS = [
        'featured_product_priority' => 'getPriorityWiseFeaturedProductsQuery',
        'top_rated_product_list_priority' => 'getPriorityWiseTopRatedProductsQuery',
        'best_selling_product_list_priority' => 'getPriorityWiseBestSellingProductsQuery',
        'new_arrival_product_list_priority' => 'getPriorityWiseNewArrivalProductsQuery',
        'category_wise_product_list_priority' => 'getPriorityWiseCategoryWiseProductsQuery',
        'stock_clearance_product_list_priority' => 'getPriorityWiseClearanceSaleProductsQuery',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->buildCatalogTables();
        foreach (range(1, 23) as $id) {
            $this->insertProduct(id: $id, name: 'Cream ' . chr(65 + $id * 7 % 23), category: $id % 2 ? self::CATEGORY : self::OTHER_CATEGORY, extra: ['current_stock' => $id % 4, 'unit_price' => 10 + $id, 'featured' => 1]);
        }
        foreach ([3 => 5, 8 => 2, 12 => 4, 17 => 1] as $id => $rating) {
            DB::table('reviews')->insert(array_fill(0, $id % 3 + 1, ['product_id' => $id, 'customer_id' => 1, 'rating' => $rating, 'status' => 1]));
        }
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function orders(): iterable
    {
        foreach (array_keys(self::LISTS) as $list) {
            foreach (['latest_created', 'first_created', 'most_order', 'reviews_count', 'rating', 'a_to_z', 'z_to_a'] as $order) {
                foreach (['desc', 'hide', 'default'] as $soldOut) {
                    yield "$list by $order, sold out: $soldOut" => [$list, $order, $soldOut];
                }
            }
        }
    }

    #[DataProvider('orders')]
    public function test_the_pages_of_a_list_are_the_whole_list(string $list, string $order, string $soldOut): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $list], ['value' => json_encode([
            'custom_sorting_status' => 1, 'sort_by' => $order, 'out_of_stock_product' => $soldOut, 'temporary_close_sorting' => 'default',
            'duration' => 0, 'duration_type' => 'days', 'minimum_rating_point' => '',
        ])]);
        Cache::flush();
        $asked = static fn (int|string $size, int $page): array => ProductManager::{self::LISTS[$list]}(Product::active(), $size, $page)
            ->map(static fn (Product $product): array => [$product->id, $product->name, $product->reviews_count, (float) $product->reviews_avg_rating])->values()->all();

        $whole = $asked('all', 1);

        $this->assertGreaterThan(10, count($whole));
        $this->assertSame($whole, [...$asked(10, 1), ...$asked(10, 2), ...$asked(10, 3)]);
    }

    public function test_the_first_of_each_category_are_those_its_own_list_starts_with(): void
    {
        $first = ProductManager::firstOfEachCategory(categoryIds: [self::CATEGORY, self::OTHER_CATEGORY], many: 4);

        foreach ([self::CATEGORY, self::OTHER_CATEGORY] as $category) {
            $its = ProductManager::getPriorityWiseCategoryWiseProductsQuery(Product::active()->where('category_id', $category)->orderBy('products.id'), 4)->pluck('id')->all();
            $this->assertCount(4, $its);
            $this->assertSame($its, $first[$category]);
        }
    }
}
