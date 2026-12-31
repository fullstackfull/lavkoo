<?php

namespace Tests\Feature\Web;

use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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
        // The home page reads the picture of a department. SQLite answers for a column that is not there, a real engine refuses the whole list.
        if (!Schema::hasColumn('categories', 'icon')) {
            Schema::table('categories', static fn (Blueprint $table) => $table->string('icon', 250)->nullable());
        }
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

    #[DataProvider('addressesOfOnePage')]
    public function test_every_address_of_one_page_names_the_same_one(string $address, string $own, ?string $canonical): void
    {
        DB::table('categories')->where('id', 20)->update(['slug' => '']);
        $head = (string) strstr($this->page($address), '</head>', true);
        $said = static function (string $pattern) use ($head): array {
            preg_match_all($pattern, $head, $found);

            return array_values(array_unique(array_map('html_entity_decode', $found[1])));
        };

        $this->assertSame(['http://localhost' . $own], $said('/<meta property="og:url" content="([^"]*)"/'));
        $this->assertSame(['http://localhost' . $own], $said('/<meta name="twitter:url" content="([^"]*)"/'));
        $this->assertSame($canonical === null ? 0 : 1, substr_count($head, 'rel="canonical"'));
        $this->assertSame($canonical === null ? [] : ['http://localhost' . $canonical], $said('/<link rel="canonical" href="([^"]*)"/'));
    }

    /** @return array<string, array{string, string, ?string}> an address, and the one a shared link and a search engine are told */
    public static function addressesOfOnePage(): array
    {
        $of = static fn (string $address, string $own): array => [$address, $own, $own];

        return [
            'a tile of a department' => $of('/products?category_id=10', '/category/make-up'),
            'the menu' => $of('/category/make-up', '/category/make-up'),
            'a banner of a deep one' => $of('/products?category_id=12&data_from=category', '/category/lipsticks'),
            'narrowed and sorted' => $of('/category/make-up?max_price=5&sort_by=low-high', '/category/make-up'),
            'its second page' => $of('/products?category_id=10&page=2', '/category/make-up?page=2'),
            'a department without a word' => $of('/products?category_id=20', '/category/id_20'),
            'a department that holds one that is gone' => ['/category/make-up?sub_sub_category_id=99', '/category/make-up', null],
            'a tile of a brand' => $of('/products?brand_id=6', '/brand/olive'),
            'the list of brands' => $of('/brand/olive', '/brand/olive'),
            'every product' => ['/products', '/products', '/products'],
        ];
    }

    /** In another language it is another page, and the shop goes on naming the page that is open. */
    public function test_a_page_opened_in_a_language_names_its_address_in_that_language(): void
    {
        preg_match('/<link rel="canonical" href="([^"]*)"/', $this->page('/products?category_id=10&page=2&language=sa'), $said);

        $this->assertSame('http://localhost/category/make-up?language=sa&page=2', html_entity_decode($said[1] ?? ''));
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
