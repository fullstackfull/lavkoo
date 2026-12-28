<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Models\BusinessSetting;
use App\Models\Product;
use App\Services\Catalog\ProductShelf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The shelf over a list of products says how many of them stand well, run low, are sold out and are hidden, and each figure is the filter that shows
 * exactly those rows. How little is little is the limit of the shop where it has set one, else the platform's.
 */
class TheShelfSaysHowTheGoodsStandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['products', 'sellers', 'business_settings', 'translations', 'reviews'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::create('business_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->integer('rating')->default(0);
            $table->boolean('status')->default(true);
        });
        Schema::create('translations', function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->longText('value');
        });
        Schema::create('sellers', function (Blueprint $table): void {
            $table->id();
            $table->integer('stock_limit')->default(0);
        });
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('added_by');
            $table->unsignedBigInteger('user_id')->default(1);
            $table->string('product_type')->default('physical');
            $table->integer('current_stock')->default(0);
            $table->boolean('status')->default(1);
            $table->string('storefront_country')->default('SA');
            $table->timestamps();
        });
        BusinessSetting::query()->insert(['type' => 'stock_limit', 'value' => '10']);
        app('db')->table('sellers')->insert([['id' => 1, 'stock_limit' => 0], ['id' => 2, 'stock_limit' => 3]]);
        foreach ([
            ['AT-THE-LIMIT', 'admin', 1, 'physical', 10, 1],
            ['OVER-THE-LIMIT', 'admin', 1, 'physical', 11, 1],
            ['EMPTY', 'admin', 1, 'physical', 0, 1],
            ['OWED', 'admin', 1, 'physical', -2, 1],
            ['HIDDEN-AND-EMPTY', 'admin', 1, 'physical', 0, 0],
            ['A-FILE', 'admin', 1, 'digital', 0, 1],
            ['SHOP-WITHOUT-A-LIMIT', 'seller', 1, 'physical', 5, 1],
            ['SHOP-WITH-ITS-OWN', 'seller', 2, 'physical', 5, 1],
        ] as [$name, $addedBy, $owner, $kind, $left, $status]) {
            Product::query()->withoutGlobalScopes()->insert(['name' => $name, 'added_by' => $addedBy, 'user_id' => $owner, 'product_type' => $kind, 'current_stock' => $left, 'status' => $status]);
        }
    }

    public function test_every_product_with_a_stock_is_counted_once(): void
    {
        $this->assertSame(['plenty' => 1, 'low' => 1, 'sold_out' => 2, 'hidden' => 1], ProductShelf::count(products: $this->goodsOf('admin')));
        $this->assertSame(['plenty' => 1, 'low' => 1, 'sold_out' => 0, 'hidden' => 0], ProductShelf::count(products: $this->goodsOf('seller')));
    }

    public function test_the_list_of_what_runs_low_is_split_into_what_is_gone_and_what_is_left(): void
    {
        $running = fn (?string $level): array => app(ProductRepositoryInterface::class)->getStockLimitListWhere(
            orderBy: ['current_stock' => 'asc', 'id' => 'desc'],
            filters: ['added_by' => 'in_house', 'product_type' => 'physical', 'current_stock' => 11, 'level' => $level],
            dataLimit: 'all',
        )->pluck('name')->all();

        $this->assertSame(['OWED', 'HIDDEN-AND-EMPTY', 'EMPTY', 'AT-THE-LIMIT'], $running(null));
        $this->assertSame(['OWED', 'HIDDEN-AND-EMPTY', 'EMPTY'], $running('gone'));
        $this->assertSame(['AT-THE-LIMIT'], $running('low'));
    }

    public function test_a_figure_shows_exactly_the_rows_it_counted(): void
    {
        $names = fn (string $addedBy, string $state): array => ProductShelf::narrow(products: $this->goodsOf($addedBy), state: $state)->orderBy('id')->pluck('name')->all();

        $this->assertSame(['OVER-THE-LIMIT'], $names('admin', ProductShelf::PLENTY));
        $this->assertSame(['AT-THE-LIMIT'], $names('admin', ProductShelf::LOW));
        $this->assertSame(['EMPTY', 'OWED'], $names('admin', ProductShelf::SOLD_OUT));
        $this->assertSame(['HIDDEN-AND-EMPTY'], $names('admin', ProductShelf::HIDDEN));
        $this->assertSame(['SHOP-WITH-ITS-OWN'], $names('seller', ProductShelf::PLENTY));
        $this->assertSame(['SHOP-WITHOUT-A-LIMIT'], $names('seller', ProductShelf::LOW));
    }

    public function test_only_the_four_places_can_be_asked_for(): void
    {
        $this->assertSame(ProductShelf::LOW, ProductShelf::asked(state: 'low'));
        $this->assertNull(ProductShelf::asked(state: 'everything'));
        $this->assertNull(ProductShelf::asked(state: ['low']));
    }

    public function test_an_empty_shelf_says_nought(): void
    {
        Product::query()->withoutGlobalScopes()->delete();

        $this->assertSame(['plenty' => 0, 'low' => 0, 'sold_out' => 0, 'hidden' => 0], ProductShelf::count(products: $this->goodsOf('admin')));
    }

    private function goodsOf(string $addedBy): Builder
    {
        return Product::query()->withoutGlobalScope('translate')->where('added_by', $addedBy);
    }
}
