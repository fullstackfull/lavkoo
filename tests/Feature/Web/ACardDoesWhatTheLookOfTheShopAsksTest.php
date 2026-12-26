<?php

namespace Tests\Feature\Web;

use App\Models\Color;
use App\Models\Product;
use App\Models\User;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\SectionRegistry;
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

    public function test_a_card_wears_the_signs_the_merchant_wrote_for_it_and_no_more_than_two(): void
    {
        $product = $this->product(['brand_id' => 7, 'category_ids' => '[{"id":"3","position":1},{"id":"31","position":2}]']);
        $now = static fn (int $days): string => now()->addDays($days)->format('Y-m-d\TH:i');
        $signs = [
            'for another product' => ['product_ids' => '11,2'],
            'over' => ['product_ids' => '1', 'ends_on' => $now(-1)],
            'not yet' => ['product_ids' => '1', 'starts_on' => $now(1)],
            'for nothing' => [],
            'for the department <b>' => ['category_ids' => '9,31', 'tone' => 'accent', 'starts_on' => $now(-1), 'ends_on' => $now(1), 'body' => "While it lasts\n<script>", 'link' => 'https://shop.test/gifts'],
            'for the brand' => ['brand_ids' => '7'],
            'a third one' => ['product_ids' => '1'],
        ];

        foreach ($this->cards(product: $product, look: [], signs: $signs) as $card) {
            $this->assertMatchesRegularExpression('/<button type="button" class="lk-signs" data-lk-signs="5 6" aria-haspopup="dialog">\s*<span class="lk-sign is-accent">for the department &lt;b&gt;<\/span>\s*<span class="lk-sign is-brand_colour">for the brand</', $card);
            $this->assertSame(2, substr_count($card, 'class="lk-sign '));
        }

        $header = view('theme-sections.header')->render();
        $this->assertSame(1, substr_count($header, '<dialog'));
        $this->assertMatchesRegularExpression('/<article data-lk-sign="5" hidden>.*While it lasts<br \/>\s*&lt;script&gt;.*href="https:\/\/shop\.test\/gifts"/s', $header);
        $this->assertStringNotContainsString('data-lk-sign="2"', $header, 'what is over is not told');

        $this->assertStringNotContainsString('lk-sign', implode('', $this->cards(product: $product, look: [])));
    }

    private function product(array $settings): Product
    {
        $product = Product::query()->withoutGlobalScopes()->findOrFail(1);
        $product->setRelation('brand', (object) ['name' => 'Brand of a test']);

        return $product->forceFill($settings + ['product_type' => 'physical', 'current_stock' => 5, 'choice_options' => '[]', 'thumbnail' => 'front.jpg', 'thumbnail_storage_type' => 'public']);
    }

    /** @return array{list: string, section: string} */
    private function cards(Product $product, array $look, array $signs = []): array
    {
        request()->attributes->remove('theme.product_signs');
        $registry = app(SectionRegistry::class);
        $blocks = array_map(static fn (string $text, array $sign, int $position): array => [
            'id' => $position + 1, 'type' => 'product_sign', 'settings' => $registry->normalizeBlockSettings('product_sign', ['text' => $text] + $sign),
        ], array_keys($signs), $signs, array_keys(array_keys($signs)));
        $header = $signs === [] ? null : [['id' => 1, 'type' => 'product_signs', 'settings' => ['visible' => true], 'blocks' => $blocks]];
        $experience = array_replace_recursive(ExperienceContract::defaults(), ['components' => $look]);
        $this->partialMock(StorefrontThemeRenderer::class, static function ($renderer) use ($experience, $header): void {
            $renderer->shouldReceive('look')->andReturn($experience);
            $renderer->shouldReceive('sectionsFor')->with('header')->andReturn($header);
        });

        return [
            'list' => Blade::render('<x-k.product-card :product="$product" variant="filter" />', ['product' => $product]),
            'section' => view('theme-sections.partials.product-card', ['product' => $product, 'addToCart' => true])->render(),
        ];
    }
}
