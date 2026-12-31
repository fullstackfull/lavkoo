<?php

namespace Tests\Feature\Web;

use App\Models\Attribute;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** The shades of a product in a list of their own and the price inside each option: only where the look asks, and each at the price the page itself answers. */
class AProductsPageTellsItsChoicesAsTheLookAsksTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    private const SHADES = ['#7A1F2B', '#C98B6B', '#E8C3B4', '#A8283A', '#53121B', '#111111', '#222222', '#333333', '#444444'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        foreach (self::SHADES as $number => $code) {
            DB::table('colors')->insert(['name' => "Shade {$number}", 'code' => $code]);
        }
        $this->insertProduct(id: 7, name: 'Lip colour', category: self::CATEGORY, subCategory: null, extra: $this->ofMany(shades: self::SHADES));
        $this->insertProduct(id: 8, name: 'Lip balm', category: self::CATEGORY, subCategory: null, extra: $this->ofMany(shades: array_slice(self::SHADES, 0, 3)));
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_the_page_is_as_it_was_until_the_look_asks(): void
    {
        $this->wear([]);
        $page = $this->pageOf(7);

        $this->assertSame(count(self::SHADES), substr_count($page, 'id="7-color-'));
        foreach (['id="lk-shades"', 'lk-choices', 'data-lk-more-shades', 'data-lk-costs'] as $new) {
            $this->assertStringNotContainsString($new, $page);
        }
    }

    public function test_more_shades_than_a_line_holds_are_counted_and_listed_each_once(): void
    {
        $this->wear(['page_shades' => 'sheet']);
        $page = $this->pageOf(7);

        $this->assertSame(count(self::SHADES), substr_count($page, 'id="7-color-'), 'the choice the basket reads is no longer whole');
        $this->assertSame(count(self::SHADES), substr_count($page, 'class="lk-choose__row"'));
        $this->assertStringContainsString('<bdi dir="ltr">+2</bdi>', $page);
        $this->assertStringContainsString('<bdi>Shade 3</bdi>', $page);
        $this->assertStringNotContainsString('data-lk-costs', $page);
        $this->assertStringNotContainsString('lk-choose__row', $this->pageOf(8), 'three shades need no list');
    }

    public function test_an_option_tells_the_price_the_page_asks_for_it(): void
    {
        $this->wear(['option_prices' => 'inside']);
        $page = $this->pageOf(7);
        $this->assertSame(2, substr_count($page, 'data-lk-costs'));
        $this->assertStringNotContainsString('lk-choose__row', $page);

        preg_match('/id="lk-choices">(.+?)<\/script>/s', $page, $found);
        $told = json_decode($found[1], true);
        $this->assertSame(['choice_1'], $told['kinds']);
        foreach (['3.5 g', '7 g'] as $option) {
            $answer = $this->post('/cart/variant_price', ['id' => 7, 'quantity' => 1, 'color' => self::SHADES[1], 'choice_1' => $option])->assertOk()->json();
            $variant = $told['variants'][$told['names'][self::SHADES[1]] . '-' . str_replace(' ', '', $option)];

            $this->assertSame([$answer['discounted_unit_price'], $answer['total_unit_price'], $answer['quantity'] > 0], [$variant['price'], $variant['before'], $variant['is_there']], $option);
        }
        $this->assertNotSame(...array_column(array_slice($told['variants'], 0, 2), 'price'));
    }

    public function test_the_page_says_of_the_first_choice_whether_it_is_there_and_not_of_the_others(): void
    {
        $variations = json_decode((string) DB::table('products')->where('id', 7)->value('variation'), true);
        foreach ([0 => 'gone', 5 => 'there'] as $left => $said) {
            $variations[0]['qty'] = $left;
            DB::table('products')->where('id', 7)->update(['variation' => json_encode($variations), 'current_stock' => 50]);
            preg_match_all('~data-lk-stands="(\w+)"\s*>~', $this->pageOf(7), $shown);

            $this->assertSame([$said], $shown[1], "with {$left} left of the first choice");
        }
    }

    public function test_the_heart_is_lit_for_who_kept_the_product_and_for_nobody_else(): void
    {
        $this->wear([]);
        DB::table('wishlists')->insert(['customer_id' => 40, 'product_id' => 7]);

        $this->assertMatchesRegularExpression('/class="lk-btn is-round lk-heart[^>]*aria-pressed="false"/', $this->pageOf(7));
    }

    public function test_the_pitch_leads_to_the_description_only_where_that_says_more(): void
    {
        $this->wear([]);
        DB::table('products')->where('id', 7)->update(['details' => '<h2>What it is</h2><p>A light cream.</p>']);
        DB::table('products')->where('id', 8)->update(['details' => '<h2>What it is</h2><p>' . str_repeat('A light cream. ', 40) . '</p>']);

        $short = $this->pageOf(7);
        $this->assertMatchesRegularExpression('/<p class="lk-buy__short" dir="auto">A light cream\.\s*<\/p>/', $short, 'a heading is read on into the sentence under it');
        $this->assertStringNotContainsString('href="#overview">' . translate('read_more'), $short);
        $this->assertStringContainsString('href="#overview">' . translate('read_more'), $this->pageOf(8));
    }

    public function test_a_kind_of_choice_is_called_as_its_attribute_is_in_the_language_of_the_reader(): void
    {
        $this->wear([]);
        DB::table('attributes')->insert([['id' => 1, 'name' => 'Size']]);
        DB::table('translations')->insert(['translationable_type' => Attribute::class, 'translationable_id' => 1, 'locale' => getDefaultLanguage(), 'key' => 'name', 'value' => 'المقاس']);
        $heading = '/<p class="lk-kind__head"><bdi>(.+?)<\/bdi><\/p>/u';

        preg_match($heading, $this->pageOf(7), $found);
        $this->assertSame('المقاس', $found[1]);

        DB::table('attributes')->where('id', 1)->update(['name' => 'Voltage']);
        preg_match($heading, $this->pageOf(7), $found);
        $this->assertSame('Size', $found[1], 'the attribute means something else by now');
    }

    /**
     * @param  list<string>  $shades
     * @return array<string, mixed>
     */
    private function ofMany(array $shades): array
    {
        $variants = [];
        foreach (array_keys($shades) as $number) {
            $variants[] = ['type' => "Shade {$number}-3.5g", 'price' => 40, 'sku' => "a{$number}", 'qty' => 5];
            $variants[] = ['type' => "Shade {$number}-7g", 'price' => 70, 'sku' => "b{$number}", 'qty' => 0];
        }

        return [
            'product_type' => 'physical', 'unit_price' => 40, 'discount' => 10, 'discount_type' => 'percent', 'current_stock' => 45, 'minimum_order_qty' => 1,
            'colors' => json_encode($shades), 'variation' => json_encode($variants),
            'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['3.5 g', '7 g']]]),
        ];
    }

    /** @param  array<string, string>  $components */
    private function wear(array $components): void
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Ivory', active: true), revision: 1, spacerHeight: 40);
        $version->update(['settings' => ['experience' => ['components' => $components]]]);
        app(StorefrontThemeRenderer::class)->flush();
    }

    private function pageOf(int $id): string
    {
        return $this->get("/product/product-{$id}")->assertOk()->getContent();
    }
}
