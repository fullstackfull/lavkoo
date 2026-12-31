<?php

namespace Tests\Feature\Inventory;

use App\Http\Controllers\Admin\Settings\BusinessSettingsController;
use App\Http\Requests\Admin\ProductSettingsUpdateRequest;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Product;
use App\Services\Catalog\CostOfTheGoods;
use App\Services\Catalog\LeastMargin;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\BuildsPurchaseOrderWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** What was paid for goods becomes the cost of the product when they are received, for the eyes of who works with the costs, and a price too close to it is told to them. */
final class WhatTheGoodsCostComesWithThemTest extends TestCase
{
    use BuildsPurchaseOrderWorld;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->setUpPurchaseOrderWorld();
        (require database_path('migrations/2027_04_03_100000_carry_three_decimals_on_purchase_orders.php'))->up();
        $this->sellIn(code: 'SAR');
    }

    protected function tearDown(): void
    {
        StorefrontCatalog::flush();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_each_delivery_moves_the_average_of_the_units_on_the_shelf(): void
    {
        $product = $this->platformProduct(['current_stock' => 7, 'unit_price' => 30]);

        $this->receive(product: $product, units: 10, cost: 12.5);
        $this->assertSame(12.5, $this->costOf($product), 'what the first seven cost nobody knows, so they say nothing');

        DB::table('products')->where('id', $product)->update(['current_stock' => 20]);
        $this->receive(product: $product, units: 5, cost: 20);
        $this->assertSame(14.0, $this->costOf($product), '20 at 12.50 and 5 at 20');

        DB::table('products')->where('id', $product)->update(['current_stock' => -3]);
        $this->receive(product: $product, units: 5, cost: 9);
        $this->assertSame(9.0, $this->costOf($product), 'nothing is left of the dear ones');
        $this->assertSame(30.0, (float) DB::table('products')->where('id', $product)->value('unit_price'));
    }

    /** @return iterable<string, array{0: array<string, mixed>, 1: string|null, 2: float}> */
    public static function ordersThatSayNothing(): iterable
    {
        yield 'another money' => [[], 'USD', 12.5];
        yield 'no money said' => [[], null, 12.5];
        yield 'no cost said' => [[], 'SAR', 0];
        yield 'goods of a vendor the house received' => [['added_by' => 'seller', 'user_id' => 4], 'SAR', 12.5];
    }

    /** @param array<string, mixed> $product */
    #[DataProvider('ordersThatSayNothing')]
    public function test_an_order_that_says_nothing_about_the_cost_leaves_it(array $product, ?string $currency, float $cost): void
    {
        $product = $this->platformProduct($product + ['current_stock' => 1, 'purchase_price' => 4]);

        $this->receive(product: $product, units: 10, cost: $cost, currency: $currency);

        $this->assertSame([4.0, 11], [$this->costOf($product), (int) DB::table('products')->where('id', $product)->value('current_stock')]);
    }

    public function test_a_product_of_a_market_takes_the_cost_from_an_order_in_the_money_of_that_market(): void
    {
        (require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php'))->up();
        DB::table('currencies')->insert(['id' => 2, 'name' => 'Dinar', 'symbol' => 'KD', 'code' => 'KWD', 'exchange_rate' => '0.08', 'status' => 1]);
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.currency.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
        StorefrontCatalog::flush();
        app(StorefrontCurrency::class)->forgetTheCurrencies();
        $product = $this->platformProduct(['storefront_country' => 'KW']);

        $this->receive(product: $product, units: 10, cost: 12.5);
        $this->assertSame(0.0, $this->costOf($product), 'riyals are not dinars');

        $this->receive(product: $product, units: 10, cost: 1.375, currency: 'KWD');
        $this->assertSame(1.375, $this->costOf($product));
    }

    public function test_only_who_works_with_the_costs_sees_the_cost_and_has_a_say_in_it(): void
    {
        (require base_path('Modules/AI/database/migrations/2025_09_03_172258_create_ai_settings_table.php'))->up();
        $product = Product::find($this->platformProduct(['purchase_price' => 12.5, 'unit_price' => 30]));
        $costs = app(CostOfTheGoods::class);

        $this->signInWith('catalog');
        $this->assertStringNotContainsString('12.5', $this->priceForm($product));
        $costs->typed(request: $this->posted(cost: '1', opened: '12.5'), product: $product);
        $this->assertSame(12.5, $this->costOf($product->id));

        $this->signInWith('catalog', CostOfTheGoods::PERMISSION);
        $this->assertMatchesRegularExpression('/name="cost_of_one"[^>]+value="12\.5"/', $this->priceForm($product));

        DB::table('products')->where('id', $product->id)->update(['purchase_price' => 14]);
        $costs->typed(request: $this->posted(cost: '12.5', opened: '12.5'), product: $product);
        $this->assertSame(14.0, $this->costOf($product->id), 'a delivery that came while the page was open stands');

        $costs->typed(request: $this->posted(cost: '11.25', opened: '12.5'), product: $product);
        $this->assertSame(11.25, $this->costOf($product->id));
    }

    public function test_a_price_too_close_to_the_cost_is_told_and_changes_nothing(): void
    {
        $thin = $this->platformProduct(['name' => 'Thin', 'purchase_price' => 100, 'unit_price' => 130, 'discount' => 10, 'discount_type' => 'percent']);
        $kinds = $this->platformProduct(['name' => 'Kinds', 'purchase_price' => 100, 'unit_price' => 200, 'variation' => [['type' => 'S', 'price' => 119, 'sku' => 's', 'qty' => 1], ['type' => 'L', 'price' => 200, 'sku' => 'l', 'qty' => 1]]]);
        $good = $this->platformProduct(['name' => 'Good', 'purchase_price' => 100, 'unit_price' => 120]);
        $before = DB::table('products')->get()->all();
        $margin = app(LeastMargin::class);
        $this->signInWith(CostOfTheGoods::PERMISSION);

        $this->assertNull($margin->warningAbout(productIds: [$thin, $kinds, $good]), 'it is off until somebody sets it');

        $this->setting(type: LeastMargin::SETTING, value: '20');
        $this->assertStringEndsWith('Thin, Kinds', (string) $margin->warningAbout(productIds: [$thin, $kinds, $good]));
        $this->assertSame(120.0, $margin->leastPriceOf(product: Product::find($good)));

        $this->signInWith('catalog');
        $this->assertNull($margin->warningAbout(productIds: [$thin]));
        $this->assertEquals($before, DB::table('products')->get()->all());
    }

    public function test_the_margin_is_kept_as_it_was_typed_and_a_form_without_it_leaves_it(): void
    {
        $save = fn (array $form) => app(BusinessSettingsController::class)->updateProductSettings(ProductSettingsUpdateRequest::create('/', 'POST', $form));
        $kept = static fn (): ?string => DB::table('business_settings')->where('type', LeastMargin::SETTING)->value('value');

        $save([LeastMargin::SETTING => '12.5']);
        $this->assertSame('12.5', $kept());

        $save(['stock_limit' => 3]);
        $this->assertSame('12.5', $kept());

        $save([LeastMargin::SETTING => '0']);
        $this->assertSame('0', $kept());

        $rules = (new ProductSettingsUpdateRequest())->rules();
        $this->assertTrue(Validator::make([LeastMargin::SETTING => '-1'], $rules)->fails());
        $this->assertTrue(Validator::make([LeastMargin::SETTING => 'much'], $rules)->fails());
    }

    /** The way back is refused while it would lose a fils, and is open again once no amount has one. */
    public function test_the_third_decimal_is_taken_back_only_when_no_amount_needs_it(): void
    {
        $migration = require database_path('migrations/2027_04_03_100000_carry_three_decimals_on_purchase_orders.php');
        $this->receive(product: $this->platformProduct(), units: 10, cost: 1.375, currency: 'KWD');
        $costs = static fn (): array => DB::table('purchase_order_items')->pluck('unit_cost')->map(static fn (mixed $cost): float => (float) $cost)->all();

        $refused = '';
        try {
            $migration->down();
        } catch (RuntimeException $answer) {
            $refused = $answer->getMessage();
        }
        $this->assertStringContainsString('would lose it', $refused);
        $this->assertSame([1.375], $costs());

        DB::table('purchase_order_items')->update(['unit_cost' => 1.38, 'line_total' => 13.8]);
        DB::table('purchase_orders')->update(['subtotal' => 13.8, 'total' => 13.8]);
        $migration->down();
        $this->assertSame([1.38], $costs());
        $migration->up();
        $this->assertSame([1.38], $costs());
    }

    private function sellIn(string $code): void
    {
        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', static function ($table): void {
                $table->id();
                $table->string('name');
                $table->string('symbol');
                $table->string('code');
                $table->string('exchange_rate');
                $table->boolean('status')->default(true);
            });
        }
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SR', 'code' => $code, 'exchange_rate' => '1', 'status' => 1]);
        foreach (['system_default_currency' => '1', 'currency_model' => 'single_currency', 'decimal_point_settings' => '2', 'currency_symbol_position' => 'left'] as $type => $value) {
            $this->setting(type: $type, value: $value);
        }
    }

    private function setting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        Cache::flush();
        clearWebConfigCacheKeys();
    }

    private function receive(int $product, int $units, float $cost, ?string $currency = 'SAR'): void
    {
        $this->receiveOnPlatform($this->purchaseOrder(supplier: $this->supplier(), lines: [[$product, $units, $cost]], currency: $currency)->items->first(), $units);
    }

    private function costOf(int $product): float
    {
        return (float) DB::table('products')->where('id', $product)->value('purchase_price');
    }

    private function signInWith(string ...$modules): void
    {
        $role = (new AdminRole())->forceFill(['id' => 7, 'module_access' => json_encode($modules), 'status' => 1]);
        $this->actingAs((new Admin())->forceFill(['id' => 7, 'admin_role_id' => 7])->setRelation('role', $role), 'admin');
    }

    private function posted(string $cost, string $opened): Request
    {
        return Request::create('/', 'POST', [CostOfTheGoods::FIELD => $cost, CostOfTheGoods::FIELD_AS_OPENED => $opened]);
    }

    private function priceForm(Product $product): string
    {
        return view('admin-views.product.making._price-and-stock', ['product' => $product, 'productWiseTax' => 0, 'taxVats' => collect(), 'taxVatIds' => []])->render();
    }
}
