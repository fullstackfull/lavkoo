<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\SectionDataResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\TestCase;

/** The home page of a market shows what its own customers wrote and its own deal of the day, whichever market wrote or began the last one. */
class AMarketShowsItsOwnReviewsAndItsOwnDealOfTheDayTest extends TestCase
{
    use BuildsStorefrontCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontCatalogTables();
        $this->buildProductRelationTables();
        $this->runStorefrontCountryMigration();
        Schema::table('products', static fn (Blueprint $table) => $table->string('slug')->default(''));
        $this->insertCatalogProduct(id: 1, name: 'Saudi serum');
        $this->insertCatalogProduct(id: 2, name: 'Kuwaiti serum', country: 'KW');
        $this->insertCatalogProduct(id: 3, name: 'Syrian serum', country: 'SY');
        $this->buildReviewsAndDeals();
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true, 'gcc.storefronts.countries.AE.active' => true]);
        StorefrontCatalog::flush();
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();

        parent::tearDown();
    }

    #[TestWith(['SA', ['Written in Saudi Arabia']])]
    #[TestWith(['KW', ['Written in Kuwait']])]
    #[TestWith(['AE', []])]
    public function test_the_reviews_are_those_of_the_products_of_this_market(string $market, array $comments): void
    {
        $this->serveMarket($market);

        $this->assertSame($comments, app(SectionDataResolver::class)->testimonials(limit: 12)->pluck('comment')->all());
    }

    public function test_only_reviews_with_the_stars_that_were_asked_for_are_shown(): void
    {
        $this->serveMarket('SA');
        DB::table('reviews')->insert([['product_id' => 1, 'comment' => 'Two stars', 'rating' => 2], ['product_id' => 1, 'comment' => 'Four stars', 'rating' => 4]]);
        $shown = static fn (int $stars): array => app(SectionDataResolver::class)->testimonials(limit: 12, minRating: $stars)->pluck('comment')->all();

        $this->assertSame(['Written in Saudi Arabia', 'Four stars', 'Two stars'], $shown(1));
        $this->assertSame(['Written in Saudi Arabia', 'Four stars'], $shown(4));
        $this->assertSame(['Written in Saudi Arabia'], $shown(5));
    }

    #[TestWith(['SA', 1])]
    #[TestWith(['KW', 2])]
    #[TestWith(['AE', null])]
    public function test_the_deal_of_the_day_is_the_one_of_this_market(string $market, ?int $productId): void
    {
        $this->serveMarket($market);

        $this->assertSame($productId, app(SectionDataResolver::class)->dealOfTheDay()['product']->id ?? null);
    }

    private function serveMarket(string $country): void
    {
        app()->instance(StorefrontContext::class, StorefrontResolver::fromConfig()->context(explicitChoice: $country));
    }

    private function buildReviewsAndDeals(): void
    {
        Schema::table('reviews', static function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->decimal('rating')->default(5);
            $table->text('comment')->nullable();
            $table->json('attachment')->nullable();
            $table->timestamps();
        });
        foreach (['deal_of_the_days', 'stock_clearance_products', 'stock_clearance_setups'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('stock_clearance_products', static function (Blueprint $table): void {
            $table->id();
            $table->string('added_by')->default('vendor');
            $table->integer('product_id')->nullable();
            $table->integer('setup_id')->nullable();
            $table->boolean('is_active')->default(false);
        });
        Schema::create('stock_clearance_setups', static function (Blueprint $table): void {
            $table->id();
            $table->boolean('is_active')->default(false);
            $table->timestamp('duration_start_date')->nullable();
            $table->timestamp('duration_end_date')->nullable();
            $table->string('offer_active_time')->nullable();
            $table->time('offer_active_range_start')->nullable();
            $table->time('offer_active_range_end')->nullable();
        });
        Schema::create('deal_of_the_days', static function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        foreach ([1 => 'Saudi Arabia', 2 => 'Kuwait', 3 => 'Syria'] as $productId => $place) {
            DB::table('reviews')->insert(['product_id' => $productId, 'comment' => "Written in {$place}"]);
            DB::table('deal_of_the_days')->insert(['title' => "Deal of {$place}", 'product_id' => $productId]);
        }
    }
}
