<?php

namespace Tests\Feature\Storefront;

use App\Models\Seller;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/** A way of sending that a shop writes in its panel belongs to a market the shop works in, as one written in its app does. */
class AShippingMethodOfThePanelNamesItsMarketTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheMarketGrantTable();
        $this->switchMarketScopesOn();
        $this->withoutMiddleware();
        Schema::table('shipping_methods', static function (Blueprint $table): void {
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->string('creator_type')->nullable();
            $table->string('duration')->nullable();
            $table->decimal('cost', 24, 6)->default(0);
            $table->string('storefront_country')->nullable();
        });
        app(StorefrontMarketRows::class)->forget();
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_only_market_of_the_shop_is_written(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');

        $this->writesAMethod();

        $this->assertSame(['AE'], $this->marketsOfTheMethod());
    }

    public function test_a_shop_of_two_markets_names_one_and_no_other_is_guessed(): void
    {
        $this->grantMarket(sellerId: self::SELLER, market: 'AE');
        $this->grantMarket(sellerId: self::SELLER, market: 'KW');

        $this->writesAMethod();
        $this->assertSame([], $this->marketsOfTheMethod(), 'none was named');

        $this->writesAMethod(market: 'QA');
        $this->assertSame([], $this->marketsOfTheMethod(), 'the shop does not work in the market it named');

        $this->writesAMethod(market: 'KW');
        $this->assertSame(['KW'], $this->marketsOfTheMethod());
    }

    private function writesAMethod(?string $market = null): TestResponse
    {
        return $this->actingAs(Seller::findOrFail(self::SELLER), 'seller')->post(
            uri: route('vendor.business-settings.shipping-method.index'),
            data: ['title' => 'To the door', 'duration' => '2 days', 'cost' => 5, SellerMarketScope::REQUEST_FIELD => $market],
        );
    }

    /** @return list<string|null> */
    private function marketsOfTheMethod(): array
    {
        return DB::table('shipping_methods')->where('title', 'To the door')->pluck('storefront_country')->all();
    }
}
