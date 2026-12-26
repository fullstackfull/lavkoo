<?php

namespace Tests\Feature\Web;

use App\Models\Color;
use App\Models\Product;
use App\Models\User;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/** What the look says about a product's card is on the card of a list and on the card of a section alike, and nothing of it is there until it is chosen. */
class ACardDoesWhatTheLookOfTheShopAsksTest extends TestCase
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
        Storage::fake('public');
        foreach (['front.jpg', 'side.jpg', 'back.jpg', 'red.jpg'] as $picture) {
            Storage::disk('public')->put("product/{$picture}", 'picture');
        }
        Cache::put(CACHE_FOR_ALL_COLOR_LIST, collect([new Color(['name' => 'Burgundy', 'code' => '#7A1F2B'])]));
    }

    public function test_a_few_shades_are_picked_on_the_card_and_each_brings_its_own_picture(): void
    {
        $product = $this->product([
            'colors' => '["#7A1F2B","#C98B6B","red;position:fixed","#E8C3B4","#A8283A","#53121B"]',
            'color_image' => '[{"color":"7a1f2b","image_name":"red.jpg","storage":"public"},{"color":"C98B6B","image_name":"lost.jpg","storage":"public"},{"color":null,"image_name":"side.jpg","storage":"public"}]',
        ]);

        foreach ($this->cards(product: $product, look: ['shades' => 'pick']) as $card) {
            $this->assertSame(3, substr_count($card, 'data-lk-shade="#'));
            $this->assertMatchesRegularExpression('/data-lk-shade="#7A1F2B" aria-pressed="false" aria-label="Burgundy"[^>]+data-picture="[^"]+red\.jpg"/s', $card);
            $this->assertSame(1, substr_count($card, 'data-picture='), 'a picture that is not there is not promised');
            $this->assertMatchesRegularExpression('/lk-pick__more action-product-quick-view" data-product-id="1"[^>]*><bdi dir="ltr">\+3</', $card);
            $this->assertStringNotContainsString('position:fixed', $card);
            $this->assertStringNotContainsString('class="lk-shades"', $card, 'they are not told a second time on the photo');
        }
    }

    public function test_there_is_nothing_to_pick_where_there_is_no_choice_or_another_look(): void
    {
        $pick = fn (array $settings): string => implode('', $this->cards(product: $this->product($settings), look: ['shades' => 'pick']));

        $this->assertStringNotContainsString('lk-pick', $pick(['colors' => '["#7A1F2B"]']));
        $this->assertStringNotContainsString('lk-pick', $pick(['colors' => '["#7A1F2B","#C98B6B"]', 'product_type' => 'physical', 'current_stock' => 0]));

        foreach ([[], ['shades' => 'dots'], ['shades' => 'none']] as $look) {
            $this->assertStringNotContainsString('lk-pick', implode('', $this->cards(product: $this->product(['colors' => '["#7A1F2B","#C98B6B"]']), look: $look)));
        }
    }

    public function test_the_further_pictures_are_in_the_card_and_none_is_fetched_with_the_page(): void
    {
        $product = $this->product(['images' => json_encode(array_map(
            static fn (string $name): array => ['image_name' => $name, 'storage' => 'public'],
            ['front.jpg', 'side.jpg', 'lost.jpg', 'back.jpg'],
        ))]);

        foreach ($this->cards(product: $product, look: ['card_pictures' => 'swipe']) as $card) {
            preg_match_all('/<img alt="" data-lk-src="[^"]+\/([a-z]+\.jpg)"/', $card, $further);
            $this->assertSame(['side.jpg', 'back.jpg'], $further[1], 'neither the first a second time nor one that is lost');
            $this->assertStringContainsString('--lk-of:3', $card);
            $this->assertDoesNotMatchRegularExpression('/ src="[^"]+side\.jpg/', $card);
        }

        $this->assertStringNotContainsString('lk-pictures', implode('', $this->cards(product: $product, look: [])));
        $alone = $this->product(['images' => json_encode([['image_name' => 'front.jpg', 'storage' => 'public']])]);
        $this->assertStringNotContainsString('lk-pictures', implode('', $this->cards(product: $alone, look: ['card_pictures' => 'swipe'])));
    }

    public function test_a_card_of_what_is_gone_asks_to_be_told_when_the_look_lets_it(): void
    {
        $gone = ['product_type' => 'physical', 'current_stock' => 0];
        $cards = fn (array $settings, array $look): array => $this->cards(product: $this->product($settings), look: $look);

        foreach ($cards($gone, ['sold_out' => 'tell_me']) as $card) {
            $this->assertMatchesRegularExpression('/<button type="button" class="ml-cart-btn lk-tell-me" data-restock-of="1" data-auth="0"/', $card, 'who is not signed in is asked to, as on the page of the product');
            $this->assertStringContainsString(translate('out_of_stock'), $card, 'the sign on the photo stays');
            $this->assertStringNotContainsString(' disabled>', $card);
        }

        $this->be((new User)->forceFill(['id' => 5]), 'customer');
        $this->assertStringContainsString('data-auth="1"', $cards($gone, ['sold_out' => 'tell_me'])['section']);
        $this->assertMatchesRegularExpression('/lk-tell-me action-product-quick-view" data-product-id="1"/', $cards($gone + ['colors' => '["#7A1F2B"]'], ['sold_out' => 'tell_me'])['list'], 'which one is waited for is said in the quick view');

        foreach ($cards($gone, []) as $card) {
            $this->assertStringNotContainsString('lk-tell-me', $card);
            $this->assertMatchesRegularExpression('/class="ml-cart-btn" disabled>/', $card);
        }
        $this->assertStringNotContainsString('lk-tell-me', implode('', $cards([], ['sold_out' => 'tell_me'])));
    }

    private function product(array $settings): Product
    {
        $product = Product::query()->withoutGlobalScopes()->findOrFail(1);
        $product->setRelation('brand', (object) ['name' => 'Brand of a test']);

        return $product->forceFill($settings + ['product_type' => 'physical', 'current_stock' => 5, 'choice_options' => '[]', 'thumbnail' => 'front.jpg', 'thumbnail_storage_type' => 'public']);
    }

    /** @return array{list: string, section: string} */
    private function cards(Product $product, array $look): array
    {
        $experience = array_replace_recursive(ExperienceContract::defaults(), ['components' => $look]);
        $this->partialMock(StorefrontThemeRenderer::class, static fn ($renderer) => $renderer->shouldReceive('look')->andReturn($experience));

        return [
            'list' => Blade::render('<x-k.product-card :product="$product" variant="filter" />', ['product' => $product]),
            'section' => view('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => true])->render(),
        ];
    }
}
