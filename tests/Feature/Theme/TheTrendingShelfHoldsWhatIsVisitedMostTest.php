<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\ContentSource;
use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\ThemeSourceMap;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** "Trending" is a claim about the shop, so it is made of the shop's own daily figures, and of best sellers where there are too few of them. */
class TheTrendingShelfHoldsWhatIsVisitedMostTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        config(['analytics.connection' => config('database.default')]);
        $this->buildCatalogTables();
        foreach (range(101, 106) as $id) {
            $this->insertProduct(id: $id, name: "Lamp {$id}", category: 10, subCategory: null);
        }
        Schema::create('analytics_daily', static function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('dimension');
            $table->string('dimension_key');
            $table->unsignedInteger('visitors')->default(0);
        });
        DB::table('order_details')->insert([['product_id' => 106], ['product_id' => 106], ['product_id' => 105]]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('analytics_daily');
        Cache::flush();

        parent::tearDown();
    }

    public function test_the_most_visited_products_of_the_week_come_first_added_up_over_its_days(): void
    {
        $this->visited([102 => 9, 101 => 5, 103 => 4, 104 => 3, 105 => 2]);
        $this->visited([101 => 6], daysAgo: 2);
        $this->visited([105 => 500], daysAgo: 30);

        $this->assertSame([101, 102, 103, 104], $this->shelf(limit: 8));
        $this->assertSame([101, 102], $this->shelf(limit: 2));
    }

    public function test_what_is_not_on_sale_is_left_out_and_other_figures_are_not_counted(): void
    {
        $this->visited([101 => 9, 102 => 8, 103 => 7, 104 => 6, 105 => 5]);
        DB::table('analytics_daily')->insert(['date' => now()->toDateString(), 'dimension' => 'category', 'dimension_key' => '106', 'visitors' => 900]);
        DB::table('products')->where('id', 102)->update(['status' => 0]);

        $this->assertSame([101, 103, 104, 105], $this->shelf(limit: 8));
    }

    public function test_best_sellers_stand_in_while_there_are_too_few_visits(): void
    {
        $this->visited([101 => 9, 102 => 8, 103 => 7, 104 => 2]);

        $this->assertSame([106, 105], array_slice($this->shelf(limit: 8), 0, 2));

        Schema::drop('analytics_daily');
        Cache::flush();
        $this->assertSame([106, 105], array_slice($this->shelf(limit: 8), 0, 2));
    }

    public function test_every_app_is_led_to_the_same_products(): void
    {
        $settings = ['source' => 'trending', 'limit' => 3];
        $hint = fn (bool $newer): array => app(ThemeSourceMap::class)->for('product_slider', $settings, [], shelvesOfTheWebsite: $newer);

        $this->assertSame('/api/v1/products/best-sellings', $hint(false)['endpoint']);

        $this->visited([104 => 9, 103 => 8, 102 => 7, 101 => 6]);
        Cache::flush();

        $this->assertSame(['/api/v1/products/by-ids', '104,103,102'], [$hint(false)['endpoint'], $hint(false)['params']['ids']]);
        $this->assertSame(['/api/v1/products/theme-shelf', 'trending'], [$hint(true)['endpoint'], $hint(true)['params']['source']]);
        $this->assertSame([104, 103, 102], array_column($this->getJson('/api/v1/products/theme-shelf?source=trending&limit=3&guest_id=1')->assertOk()->json('products'), 'id'));
    }

    /** @param  array<int, int>  $products how many visitors each had on one day */
    private function visited(array $products, int $daysAgo = 0): void
    {
        foreach ($products as $id => $visitors) {
            DB::table('analytics_daily')->insert(['date' => now()->subDays($daysAgo)->toDateString(), 'dimension' => 'product', 'dimension_key' => (string) $id, 'visitors' => $visitors]);
        }
    }

    /** @return list<int> */
    private function shelf(int $limit): array
    {
        return app(SectionDataResolver::class)->productsFrom(ContentSource::fromSettings(['source' => 'trending', 'limit' => $limit]))->pluck('id')->all();
    }
}
