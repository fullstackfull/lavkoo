<?php

namespace Tests\Feature\Web;

use App\Services\Theme\ShopScreens;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/** What a theme arranges of a list of products: a campaign among them. Nothing of it is there until it is asked for. */
class AListIsArrangedAsTheThemeAsksTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    private const PRODUCTS = 23;

    private const TILE = ['tile_title' => 'Scent week', 'tile_text' => 'Evenings of winter', 'tile_link' => '/products?data_from=best-selling', 'tile_position' => 3];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        DB::table('categories')->insert(['id' => 10, 'name' => 'Lamps', 'slug' => 'lamps', 'parent_id' => 0, 'position' => 0]);
        foreach (range(1, self::PRODUCTS) as $id) {
            $this->insertProduct(id: $id, name: "Lamp {$id}", category: 10, subCategory: null, extra: ['product_type' => 'physical', 'unit_price' => $id, 'current_stock' => 5]);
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

    public function test_the_list_is_as_it_was_until_the_theme_asks(): void
    {
        $this->arrange([]);

        $this->assertStringNotContainsString('lk-tile', $this->list('/products'));
    }

    public function test_a_campaign_stands_once_among_the_products_on_every_page_of_the_list_and_after_a_filter(): void
    {
        $this->arrange(self::TILE);

        $this->assertSame([3], $this->placesOfTheTile($this->list('/products')));
        $this->assertSame([3], $this->placesOfTheTile($this->list('/products?page=2')));
        $this->assertSame([3], $this->placesOfTheTile($this->get('/products?sort_by=low-high', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('html_products')));
        $this->assertSame([], $this->placesOfTheTile($this->list('/category/lamps')), 'and only on the page it was put on');
    }

    public function test_a_shorter_list_has_it_last_and_an_empty_one_has_none(): void
    {
        $this->arrange(['tile_position' => 20] + self::TILE);

        $this->assertSame([4], $this->placesOfTheTile($this->list('/products?page=2')));
        $this->assertSame([], $this->placesOfTheTile($this->list('/products?min_price=900&max_price=901')));
    }

    public function test_it_leads_only_where_a_link_may_lead_and_writes_its_words_as_words(): void
    {
        $this->arrange(['tile_link' => 'javascript:alert(1)', 'tile_title' => '<b>x</b>', 'tile_color' => 'red;position:fixed'] + self::TILE);
        $page = $this->list('/products');

        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $page);
        $this->assertStringNotContainsString('javascript:alert', $page);
        $this->assertStringNotContainsString('position:fixed', $page);
        $this->assertStringContainsString('<div class="lk-tile', $page);
    }

    /** @param  array<string, mixed>  $settings */
    private function arrange(array $settings): void
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Ivory', active: true), revision: 1, spacerHeight: 40);
        $version->sections()->create(['page' => 'shop-products', 'type' => ShopScreens::THE_PAGE, 'settings' => $settings, 'sort_order' => 1, 'is_visible' => true]);
        app(StorefrontThemeRenderer::class)->flush();
    }

    private function list(string $address): string
    {
        return $this->get($address)->assertOk()->getContent();
    }

    /** @return list<int> */
    private function placesOfTheTile(string $page): array
    {
        preg_match_all('/product-with-bg">\s*<(?:a|div) class="(lk-tile|)/', $page, $cells);

        return array_values(array_map(static fn (int $place): int => $place + 1, array_keys($cells[1], 'lk-tile', true)));
    }
}
