<?php

namespace Tests\Feature\Web;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** The pages one finds things on: departments, brands and lists. A field is sent by its own form, an order is by the name as it is read, and what is chosen stays on every page of a list and can be taken off by itself. */
class EveryPageOfDoorsIsSearchedAndOrderedTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0],
            ['id' => 11, 'name' => 'Table lamps', 'slug' => 'table-lamps', 'parent_id' => 10, 'position' => 1],
            ['id' => 12, 'name' => 'Candles', 'slug' => 'candles', 'parent_id' => 0, 'position' => 0],
        ]);
        foreach ([1 => 'Zora', 2 => 'amber', 3 => 'Mira'] as $id => $name) {
            DB::table('brands')->insert(['id' => $id, 'name' => $name, 'slug' => strtolower($name), 'status' => 1]);
        }
        foreach (range(1, 45) as $id) {
            $this->insertProduct(id: $id, name: "Lamp {$id}", category: 10, subCategory: null, extra: ['product_type' => 'physical', 'unit_price' => $id, 'current_stock' => 5, 'brand_id' => $id <= 22 ? 1 : ($id <= 40 ? 2 : 3)]);
        }
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    public function test_the_departments_are_searched_and_each_shows_what_stands_under_it(): void
    {
        $page = $this->page('/categories');
        $this->assertMatchesRegularExpression('#<form method="GET" action="[^"]*/categories"[^>]*>.*?name="search"#s', $page);
        $this->assertStringContainsString('/category/table-lamps', $page);
        $this->assertStringContainsString('/category/candles', $page);

        $found = $this->arcade($this->page('/categories?search=Candles'));
        $this->assertStringContainsString('/category/candles', $found);
        $this->assertStringNotContainsString('/category/lamps', $found);
        $this->assertStringNotContainsString('lk-arcade', $this->page('/categories?search=nothing-like-it'));
    }

    public function test_the_brands_are_searched_and_ordered_by_the_name_as_it_is_read(): void
    {
        $this->assertSame(['amber', 'mira', 'zora'], $this->plates('/brands?order_by=asc'));
        $this->assertSame(['zora', 'mira', 'amber'], $this->plates('/brands?order_by=desc'));
        $this->assertSame(['mira'], $this->plates('/brands?search=Mir'));
        $this->assertCount(3, $this->plates('/brands?order_by[]=asc'), 'an order that is not one word orders nothing');
    }

    public function test_the_brands_stand_along_the_alphabet_with_a_letter_for_each_that_holds_one(): void
    {
        $this->assertSame(['amber', 'mira', 'zora'], $this->plates('/brands'));
        $this->assertStringNotContainsString('lk-letters', $this->page('/brands'), 'three letters are no rail');

        foreach ([4 => 'Élan', 5 => 'Echo', 6 => 'أمل', 7 => 'اسم', 8 => 'بدر', 9 => '3 Lilies'] as $id => $name) {
            DB::table('brands')->insert(['id' => $id, 'name' => $name, 'slug' => 'brand-' . chr(96 + $id), 'status' => 1]);
        }
        DB::table('brands')->insert(['id' => 10, 'name' => 'Quiet', 'slug' => 'quiet', 'status' => 0]);
        Cache::flush();

        preg_match('#<nav class="lk-letters".*?</nav>#s', $this->page('/brands'), $rail);
        preg_match_all('#<a [^>]*>([^<]+)</a>#', $rail[0] ?? '', $letters);
        $this->assertSame(['A', 'E', 'M', 'Z', 'ا', 'ب', '#'], array_slice($letters[1], 1), 'a brand that is switched off has no letter');
        $this->assertSame(['brand-e', 'brand-d'], $this->plates('/brands?letter=E'));
        $this->assertSame(['brand-g', 'brand-f'], $this->plates('/brands?letter=' . urlencode('ا')));
        $this->assertSame(['brand-i'], $this->plates('/brands?letter=' . urlencode('#')));
        $this->assertCount(9, $this->plates('/brands?letter[]=E'), 'a letter that is not one word narrows nothing');
    }

    public function test_what_is_chosen_stays_on_every_page_of_a_list_and_can_be_taken_off_by_itself(): void
    {
        $page = $this->page('/products?brand_ids[]=1&brand_ids[]=2&min_price=5');
        $this->assertStringContainsString('<bdi class="view-page-item-count">36</bdi>', $page);

        preg_match('#href="([^"]*)"[^>]*rel="next"#', $page, $next);
        $second = html_entity_decode($next[1] ?? '');
        $this->assertStringContainsString('brand_ids', urldecode($second));
        $this->assertStringContainsString('min_price=5', $second);
        $this->assertStringContainsString('<bdi class="view-page-item-count">36</bdi>', $this->page($second));

        preg_match('#<ul class="lk-chosen".*?</ul>#s', $page, $chosen);
        preg_match_all('#href="([^"]*)"#', $chosen[0] ?? '', $ways);
        $ways = array_map(static fn (string $way): string => urldecode(html_entity_decode($way)), $ways[1]);
        $this->assertCount(4, $ways, 'two brands, a price and everything at once');
        $this->assertStringContainsString('min_price=5', $ways[0]);
        $this->assertStringNotContainsString('brand_ids[0]=1', $ways[0]);
        $this->assertStringNotContainsString('min_price', $ways[2]);
        $this->assertStringNotContainsString('?', $ways[3]);
    }

    public function test_the_part_of_a_list_that_is_asked_for_by_itself_says_how_many_there_are(): void
    {
        $answer = $this->getJson('/products?brand_ids[]=3', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();

        $this->assertSame(5, $answer->json('total_product'));
        $this->assertSame(5, substr_count((string) $answer->json('html_products'), 'product-with-bg'));
    }

    public function test_the_page_of_an_offer_shows_the_offer_that_was_opened(): void
    {
        foreach ([1 => 'First evening', 2 => 'Second evening'] as $id => $title) {
            DB::table('flash_deals')->insert(['id' => $id, 'title' => $title, 'start_date' => now()->subDays(1), 'end_date' => now()->addDays(3 * $id), 'status' => 1, 'deal_type' => 'flash_deal']);
            DB::table('flash_deal_products')->insert(['flash_deal_id' => $id, 'product_id' => $id, 'discount' => 0, 'discount_type' => 'flat']);
        }

        foreach ([1 => 'First evening', 2 => 'Second evening'] as $id => $title) {
            $page = $this->page("/flash-deals/{$id}");

            $this->assertMatchesRegularExpression("#<h1[^>]*>\\s*{$title}#", $page);
            $this->assertStringContainsString((string) now()->addDays(3 * $id)->endOfDay()->getTimestamp(), $page);
            $this->assertStringContainsString("/product/product-{$id}\"", $page);
            $this->assertStringNotContainsString('/product/product-' . (3 - $id) . '"', $page);
        }
    }

    public function test_the_field_of_the_header_finds_products_one_can_go_to_and_says_when_there_are_none(): void
    {
        $this->registerMySqlLocate();
        $found = (string) $this->getJson('/searched-products?name=Lamp 45')->assertOk()->json('result');
        $this->assertMatchesRegularExpression('#<a class="search-result-product" href="[^"]*/product/product-45" data-product-name="Lamp 45">#', $found);
        $this->assertStringContainsString('Mira', $found);
        $this->assertStringContainsString('type="submit"', $found);

        $none = (string) $this->getJson('/searched-products?name=qqzz')->assertOk()->json('result');
        $this->assertStringNotContainsString('search-result-product', $none);
        $this->assertStringContainsString(route('categories'), $none);

        $this->getJson('/searched-products?name[]=Lamp')->assertStatus(422);
    }

    private function page(string $address): string
    {
        return (string) $this->get($address)->assertOk()->getContent();
    }

    private function arcade(string $page): string
    {
        return substr($page, (int) strpos($page, '<div class="lk-arcade">'), 6000);
    }

    /** @return list<string> */
    private function plates(string $address): array
    {
        preg_match_all('#class="lk-wall__plate" href="[^"]*/brand/([a-z-]+)"#', $this->page($address), $plates);

        return $plates[1];
    }
}
