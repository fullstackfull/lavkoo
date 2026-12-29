<?php

namespace Tests\Feature\Web;

use App\Models\HelpTopic;
use App\Models\Product;
use App\Models\StockClearanceProduct;
use App\Services\Theme\SectionDataResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** The card of a list, a category or a shop offers what the card of a section and the card of the app offer: the brand, the wish and the basket. */
class APlainListSellsLikeAShelfOfTheThemeTest extends TestCase
{
    use BuildsProductCatalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Riyal', 'symbol' => 'SAR', 'code' => 'SAR', 'exchange_rate' => 1]);
        foreach (['system_default_currency' => '1', 'currency_model' => 'single_currency', 'decimal_point_settings' => '2'] as $type => $value) {
            DB::table('business_settings')->insert(['type' => $type, 'value' => $value]);
        }
    }

    public function test_a_card_names_the_brand_and_puts_its_product_into_the_basket(): void
    {
        $card = $this->card(product: $this->product(settings: ['product_type' => 'digital', 'colors' => '[]', 'choice_options' => '[]']));

        $this->assertStringContainsString('product-cart-option-container', $card);
        $this->assertStringContainsString('<span class="ml-brandline">Brand of a test</span>', $card);
        $this->assertMatchesRegularExpression('/product-add-to-cart-button"\s+data-product-id="1" data-quantity="\d+"/', $card);
        $this->assertStringNotContainsString('<form', $card, 'a list stands inside the form of its filters, and the browser drops a form inside a form');
        $this->assertStringContainsString('action-product-quick-view', $card, 'the quick view stays');
    }

    public function test_a_product_with_a_choice_asks_for_it_and_a_product_that_is_gone_cannot_be_bought(): void
    {
        $withChoice = $this->card(product: $this->product(settings: ['product_type' => 'digital', 'colors' => '["#000000"]', 'choice_options' => '[]']));
        $gone = $this->card(product: $this->product(settings: ['product_type' => 'physical', 'current_stock' => 0, 'colors' => '[]', 'choice_options' => '[]']));

        $this->assertStringNotContainsString('product-add-to-cart-button', $withChoice);
        $this->assertStringContainsString(translate('choose_options'), $withChoice);
        $this->assertStringNotContainsString('product-add-to-cart-button', $gone);
        $this->assertMatchesRegularExpression('/ml-cart-btn" disabled/', $gone);
    }

    public function test_a_card_tells_how_many_shades_there_are_to_choose_from(): void
    {
        $shades = fn (string $colors, int $stock = 5): string => $this->card(product: $this->product(settings: ['product_type' => 'physical', 'current_stock' => $stock, 'colors' => $colors, 'choice_options' => '[]']));
        $six = $shades('["#7A1F2B","#C98B6B","#E8C3B4","#A8283A","#53121B","#D9A3AD"]');

        $this->assertStringContainsString('<span class="lk-shades__count">' . translate('shades') . ': 6</span>', $six);
        $this->assertSame(4, substr_count($six, '<i style="background:#'));
        $this->assertStringContainsString('<b><bdi dir="ltr">+2</bdi></b>', $six);

        $this->assertStringNotContainsString('lk-shades', $shades('["#7A1F2B"]'), 'one colour is no choice');
        $this->assertStringNotContainsString('lk-shades', $shades('[]'));
        $this->assertStringNotContainsString('lk-shades', $shades('["#7A1F2B","#C98B6B"]', stock: 0), 'what is sold out offers none');

        $written = $shades('["red;position:fixed;inset:0","#C98B6B"]');
        $this->assertStringNotContainsString('position:fixed', $written, 'a colour of a seller is a colour and no style');
        $this->assertStringContainsString(translate('shades') . ': 2', $written);
    }

    public function test_the_card_beside_a_product_shows_the_price_its_badge_speaks_of(): void
    {
        $product = $this->product(settings: ['product_type' => 'digital', 'unit_price' => 100, 'discount' => 0, 'discount_type' => 'flat', 'colors' => '[]', 'choice_options' => '[]']);
        $product->setRelation('clearanceSale', new StockClearanceProduct(['discount_type' => 'flat', 'discount_amount' => 20]));
        $lower = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string');

        $card = Blade::render('<x-k.product-card :product="$product" variant="inline-plain" />', ['product' => $product]);

        $this->assertStringContainsString($lower, strip_tags($card));
        $this->assertNotSame(webCurrencyConverter(amount: 100), $lower);
    }

    /** 48.75 less 30 % is 34.125: the basket counts what is taken off in whole coins, and a card that rounded the rest by itself said one coin more. */
    public function test_a_price_is_the_same_to_the_coin_wherever_the_product_is_met(): void
    {
        $product = $this->product(settings: ['product_type' => 'digital', 'unit_price' => 48.75, 'discount' => 30, 'discount_type' => 'percent', 'colors' => '[]', 'choice_options' => '[]']);
        $product->setRelation('clearanceSale', null);
        $product->setRelation('reviews', collect());

        $onACard = strip_tags($this->card(product: $product));
        $onTheShelfOfAShop = strip_tags(view()->file(resource_path('themes/default/web-views/partials/_seller-products-product-details.blade.php'), ['product' => $product])->render());

        foreach ([$onACard, $onTheShelfOfAShop] as $written) {
            $this->assertStringContainsString('34.12', $written);
            $this->assertStringNotContainsString('34.13', $written);
        }
    }

    public function test_the_wishes_of_a_customer_are_asked_for_once_however_many_cards_there_are(): void
    {
        $wishes = Mockery::mock(SectionDataResolver::class)->makePartial();
        $wishes->shouldReceive('wishlistedProductIds')->once()->andReturn([1]);
        $this->app->instance(SectionDataResolver::class, $wishes);

        $first = $this->card(product: $this->product(settings: []));
        $second = $this->card(product: Product::query()->withoutGlobalScopes()->findOrFail(3));

        $this->assertStringContainsString('ml-fav product-action-add-wishlist is-on', $first);
        $this->assertStringNotContainsString('is-on', $second);
    }

    public function test_the_questions_of_the_app_are_those_of_the_website_in_the_order_the_shop_gave_them(): void
    {
        Schema::dropIfExists('help_topics');
        Schema::create('help_topics', function (Blueprint $table): void {
            $table->id();
            $table->string('type')->default('default');
            $table->text('question')->nullable();
            $table->text('answer')->nullable();
            $table->integer('ranking')->default(1);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        foreach ([['Second', 2, 1, 'default'], ['Hidden', 1, 0, 'default'], ['For sellers', 1, 1, 'vendor_registration'], ['First', 1, 1, 'default']] as [$question, $ranking, $status, $type]) {
            HelpTopic::query()->insert(compact('question', 'ranking', 'status', 'type'));
        }

        $this->assertSame(['First', 'Second'], array_column($this->getJson('/api/v1/faq')->assertOk()->json(), 'question'));
    }

    private function product(array $settings): Product
    {
        $product = Product::query()->withoutGlobalScopes()->findOrFail(1);
        $product->setRelation('brand', (object) ['name' => 'Brand of a test']);

        return $product->forceFill($settings);
    }

    private function card(Product $product): string
    {
        return Blade::render('<x-k.product-card :product="$product" variant="filter" />', ['product' => $product]);
    }
}
