<?php

namespace Tests\Feature\Web;

use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/**
 * The tiles of a composed home page lead to /products with the number of the department and nothing beside it. The page wore the name of the department and
 * listed every product of the shop, and a department inside another one, chosen for a banner, opened an empty list.
 */
class ATileOfADepartmentOpensWhatItHoldsTest extends TestCase
{
    use BuildsThemeWorld;
    use OpensRealWebsitePages;

    /** What the tab of a department's page says, in a shop whose texts stand in no file ({@see bootTheWebsite()}). */
    private const OF_ONE = 'Products of a name';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        $this->buildThemeWorld();
        $this->registerMySqlLocate();
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Make-up', 'slug' => 'make-up', 'parent_id' => 0, 'position' => 0],
            ['id' => 11, 'name' => 'Lips', 'slug' => 'lips', 'parent_id' => 10, 'position' => 1],
            ['id' => 12, 'name' => 'Lipsticks', 'slug' => 'lipsticks', 'parent_id' => 11, 'position' => 2],
            ['id' => 20, 'name' => 'Baths', 'slug' => 'baths', 'parent_id' => 0, 'position' => 0],
        ]);
        DB::table('brands')->insert([['id' => 5, 'name' => 'Rosewater', 'slug' => 'rosewater', 'status' => 1], ['id' => 6, 'name' => 'Olive', 'slug' => 'olive', 'status' => 1]]);
        foreach ([1 => [10, null, null, 5], 2 => [10, 11, null, 5], 3 => [10, 11, 12, 6], 4 => [20, null, null, 6]] as $id => [$department, $held, $deepest, $brand]) {
            $this->insertProduct(id: $id, name: "Thing {$id}", category: $department, subCategory: $held, subSubCategory: $deepest, extra: ['product_type' => 'physical', 'unit_price' => 10, 'current_stock' => 5, 'brand_id' => $brand]);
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

    public function test_every_tile_of_the_home_page_opens_what_it_names(): void
    {
        $this->compose([
            ['category_grid', ['category_ids' => '10,11,20']],
            ['category_showcase', ['category_id' => 10]],
            ['brand_showcase', ['brand_id' => 5]],
        ]);
        preg_match_all('#href="([^"]*/products\?[^"]*)"#', $this->page('/'), $tiles);
        $opened = [];
        foreach (array_unique(array_map('html_entity_decode', $tiles[1])) as $tile) {
            parse_str((string) parse_url($tile, PHP_URL_QUERY), $named);
            $opened[isset($named['brand_id']) ? 'brand ' . $named['brand_id'] : 'department ' . $named['category_id']] = $this->thingsOn($tile);
        }
        ksort($opened);

        $this->assertSame(['brand 5' => [1, 2], 'department 10' => [1, 2, 3], 'department 11' => [2, 3], 'department 20' => [4]], $opened);
    }

    #[DataProvider('addressesOfALink')]
    public function test_an_address_that_names_one_of_them_is_its_page(string $address, array $things, string $title): void
    {
        $page = $this->page($address);

        $this->assertSame($things, $this->thingsIn($page));
        preg_match('#<title>(.*?)</title>#s', $page, $said);
        $this->assertSame($title, $said[1] ?? null);
    }

    public static function addressesOfALink(): array
    {
        return [
            'a department' => ['/products?category_id=10', [1, 2, 3], self::OF_ONE],
            'as the panel writes it for a banner' => ['/products?category_id=20&data_from=category&page=1', [4], self::OF_ONE],
            'one that stands in another' => ['/products?category_id=11&data_from=category', [2, 3], self::OF_ONE],
            'the deepest' => ['/products?category_id=12', [3], self::OF_ONE],
            'with the one over it' => ['/products?category_id=10&sub_category_id=11&data_from=category', [2, 3], self::OF_ONE],
            'a brand' => ['/products?brand_id=6', [3, 4], self::OF_ONE],
            'a department and a price' => ['/products?category_id=10&max_price=5', [], self::OF_ONE],
            'a department that is gone' => ['/products?category_id=99', [1, 2, 3, 4], 'Products'],
            'every product' => ['/products', [1, 2, 3, 4], 'Products'],
            'a word somebody looks for' => ['/products?name=Thing&data_from=search&category_id=10', [1, 2, 3, 4], 'Products'],
        ];
    }

    /** @param  list<array{0: string, 1: array<string, mixed>}>  $sections */
    private function compose(array $sections): void
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Ivory', active: true), revision: 1, spacerHeight: 40);
        foreach ($sections as $place => [$type, $settings]) {
            $version->sections()->create(['page' => 'home', 'type' => $type, 'settings' => $settings, 'sort_order' => $place + 2, 'is_visible' => true]);
        }
        app(StorefrontThemeRenderer::class)->flush();
    }

    private function page(string $address): string
    {
        return (string) $this->get($address)->assertOk()->getContent();
    }

    /** @return list<int> the products a list shows */
    private function thingsOn(string $address): array
    {
        return $this->thingsIn($this->page($address));
    }

    /** @return list<int> */
    private function thingsIn(string $page): array
    {
        preg_match_all('#class="[^"]*product-with-bg.*?/product/product-(\d+)"#s', $page, $shown);
        $things = array_map('intval', $shown[1]);
        sort($things);

        return $things;
    }
}
