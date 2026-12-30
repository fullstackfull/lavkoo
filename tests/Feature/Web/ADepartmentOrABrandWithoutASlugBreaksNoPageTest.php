<?php

namespace Tests\Feature\Web;

use App\Services\Theme\ActionResolver;
use App\Utils\CategoryManager;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\OpensRealWebsitePages;
use Tests\TestCase;

/**
 * A department that came with an old list has no word for its address. The address could not be built, and because the menu names every department,
 * every page of the shop stopped with an error, the home page first. Such a department, and such a brand, is led to by its number.
 */
class ADepartmentOrABrandWithoutASlugBreaksNoPageTest extends TestCase
{
    use OpensRealWebsitePages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildTheWebsite();
        DB::table('categories')->insert([
            ['id' => 10, 'name' => 'Make-up', 'slug' => '', 'parent_id' => 0, 'position' => 0, 'home_status' => 1],
            ['id' => 11, 'name' => 'Lips', 'slug' => '', 'parent_id' => 10, 'position' => 1, 'home_status' => 0],
            ['id' => 12, 'name' => 'Lipsticks', 'slug' => '', 'parent_id' => 11, 'position' => 2, 'home_status' => 0],
            ['id' => 20, 'name' => 'Baths', 'slug' => 'baths', 'parent_id' => 0, 'position' => 0, 'home_status' => 1],
        ]);
        DB::table('brands')->insert([['id' => 5, 'name' => 'Rosewater', 'slug' => null, 'status' => 1], ['id' => 6, 'name' => 'Olive', 'slug' => 'olive', 'status' => 1]]);
        foreach ([1 => [10, null, null, 5], 2 => [10, 11, null, 5], 3 => [10, 11, 12, 6], 4 => [20, null, null, 6]] as $id => [$department, $held, $deepest, $brand]) {
            $this->insertProduct(id: $id, name: "Thing {$id}", category: $department, subCategory: $held, subSubCategory: $deepest, extra: ['product_type' => 'physical', 'unit_price' => 10, 'current_stock' => 5, 'brand_id' => $brand]);
        }
        // An order the owner chose for the brands: without one, reading them writes the missing slug.
        $this->setBusinessSetting(type: 'brand_list_priority', value: ['custom_sorting_status' => 1, 'sort_by' => 'first_created']);
        $this->bootTheWebsite();
    }

    protected function tearDown(): void
    {
        $this->dropTheWebsite();
        Cache::flush();

        parent::tearDown();
    }

    #[DataProvider('pagesThatNameTheDepartments')]
    public function test_a_page_stands_and_leads_to_what_each_department_holds(string $address, array $named): void
    {
        $ways = $this->waysOf($this->page($address));

        foreach (array_intersect_key(['Make-up' => [1, 2, 3], 'Lips' => [2, 3], 'Lipsticks' => [3], 'Baths' => [4]], array_flip($named)) as $name => $held) {
            $this->assertNotEmpty($ways[$name] ?? [], "{$address} leads to {$name}");
            foreach ($ways[$name] as $way) {
                $this->assertSame($held, $this->thingsOn($way), "{$name} leads from {$address} to {$way}");
            }
        }
    }

    public static function pagesThatNameTheDepartments(): array
    {
        return [
            'the home page' => ['/', ['Make-up', 'Lips', 'Lipsticks', 'Baths']],
            'every product' => ['/products', ['Make-up', 'Lips', 'Lipsticks', 'Baths']],
            'the departments' => ['/categories', ['Make-up', 'Lips', 'Baths']],
            'one of them' => ['/products?category_id=10&data_from=category', ['Lips']],
            'one that is held' => ['/products?sub_category_id=11&data_from=category', ['Make-up', 'Lipsticks']],
        ];
    }

    public function test_the_brands_stand_and_lead_to_what_each_holds(): void
    {
        foreach (['/brands', '/products'] as $address) {
            $ways = $this->waysOf($this->page($address));
            foreach (['Rosewater' => [1, 2], 'Olive' => [3, 4]] as $name => $held) {
                $this->assertNotEmpty($ways[$name] ?? [], "{$address} leads to {$name}");
                foreach ($ways[$name] as $way) {
                    $this->assertSame($held, $this->thingsOn($way), "{$name} leads from {$address} to {$way}");
                }
            }
        }
    }

    public function test_one_that_has_a_word_for_its_address_keeps_it(): void
    {
        $this->assertSame(['/category/baths'], array_values(array_unique(array_map(static fn (string $way): string => (string) parse_url($way, PHP_URL_PATH), $this->waysOf($this->page('/'))['Baths']))));
    }

    public function test_the_parts_of_the_menu_that_are_drawn_by_themselves_stand_too(): void
    {
        $departments = CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting();
        $phone = view('theme-sections.partials.phone-departments', ['menu' => ['image' => '', 'link' => ''], 'links' => [], 'departments' => $departments])->render();
        $under = (string) $this->getJson('/category-ajax/10')->assertOk()->json('view');

        $this->assertStringEndsWith('/category/id_11', $this->waysOf($phone)['Lips'][0]);
        $this->assertStringEndsWith('/category/id_12', $this->waysOf($under)['Lipsticks'][0]);
    }

    public function test_the_address_goes_on_leading_there_when_the_row_was_given_a_word(): void
    {
        DB::table('categories')->where('id', 11)->update(['slug' => 'lips']);
        DB::table('brands')->where('id', 5)->update(['slug' => 'rosewater']);

        $this->assertSame([2, 3], $this->thingsOn('/category/lips'));
        $this->assertSame([2, 3], $this->thingsOn('/category/id_11'));
        $this->assertSame([1, 2], $this->thingsOn('/brand/id_5'));
        foreach (['/category/id_99', '/category/id_', '/brand/id_99'] as $leadsNowhere) {
            $this->assertNotSame(200, $this->get($leadsNowhere)->getStatusCode(), $leadsNowhere);
        }
    }

    /** A merchant copies such an address into a banner, and the app opens its own list with the number it finds behind it. */
    public function test_the_app_is_told_which_department_or_brand_such_an_address_is(): void
    {
        $links = app(ActionResolver::class);

        $this->assertSame(['category', 11, 'Lips'], array_values(Arr::only($links->resolve('/category/id_11'), ['type', 'id', 'label'])));
        $this->assertSame(['brand', 5, 'Rosewater'], array_values(Arr::only($links->resolve('/brand/id_5'), ['type', 'id', 'label'])));
    }

    private function page(string $address): string
    {
        return (string) $this->get($address)->assertOk()->getContent();
    }

    /** @return array<string, list<string>> name => every address a link of that name leads to */
    private function waysOf(string $page): array
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $page);
        $ways = [];
        foreach ((new DOMXPath($document))->query('//a[@href]') as $link) {
            // How many it holds stands behind the name, in small.
            foreach (iterator_to_array($link->getElementsByTagName('small')) as $count) {
                $count->parentNode->removeChild($count);
            }
            $ways[trim(preg_replace('/\s+/u', ' ', $link->textContent))][] = $link->getAttribute('href');
        }

        return array_map(static fn (array $found): array => array_values(array_unique($found)), $ways);
    }

    /** @return list<int> the products a list shows, as a visitor finds them in it */
    private function thingsOn(string $address): array
    {
        preg_match_all('#class="[^"]*product-with-bg.*?/product/product-(\d+)"#s', $this->page($address), $shown);
        $things = array_map('intval', $shown[1]);
        sort($things);

        return $things;
    }
}
