<?php

namespace Tests\Feature\Catalogue;

use App\Models\Brand;
use App\Models\BrandClaim;
use App\Models\Category;
use App\Models\Product;
use App\Utils\BrandManager;
use App\Utils\CategoryManager;
use App\Utils\ProductManager;
use FilesystemIterator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionProperty;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/**
 * **One category tree and one brand table serve all six markets, and the products under them do not (B-10, B-11).**
 *
 * This is the half of the catalogue design that is about what is NOT copied per country. A category and a brand are central reference
 * data: the same row, the same id, the same slug in Riyadh and in Kuwait City, because a second copy of "Pain relief" is a second thing to
 * translate, to re-parent and to get out of step. What belongs to a market is the PRODUCTS beneath it, so the same category row has to show
 * a different list and a different count in each market -- one row, six answers.
 *
 * Both halves were CODED and neither had a test: the tracker's own words were "app/Models/Category.php on main and unchanged in PR 83; no
 * test pins it", "Counts and lists read Product::active(); no category-specific storefront test", and the same for brands and for the claim
 * registry. So the design held by nobody's measurement, and the two ways it could break are opposite:
 *
 *  - a country column appearing on `categories` or `brands`, which is how a central tree quietly becomes six trees;
 *  - a category or brand list or COUNT that stops going through `Product::active()`, whose last condition is
 *    `inCurrentStorefront()`. A count is the easier one to lose: it is written as a `withCount` closure, one per level and one per offer
 *    type, and a closure that forgets `active()` leaks the other markets' products as a NUMBER on a Saudi screen.
 *
 * ## What is measured, and through which reader
 *
 * Every list and count here is read through the reader the application itself calls -- `CategoryManager::products()` for the app's category
 * list, `Product::active()->tap(ProductManager::whereInCategory)` for the website's category page, and
 * `CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting()` and `BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting()`
 * for the two counted lists -- and never through a query this test writes. A test that writes its own query proves the query it wrote.
 *
 * The market is bound the way a request binds it, through `?storefront=`, so the narrowing is the one a real request gets.
 *
 * ## Teeth
 *
 * Taking `inCurrentStorefront()` off `Product::scopeActive()` turns the per-market list and both per-market count tests red. Replacing
 * `active()` with an unnarrowed query inside the category `withCount` closure turns the count test red while the list tests stay green,
 * which is the point of counting separately from listing. Adding a `storefront_country` column to the `categories` fixture turns the
 * central-tree test red.
 */
class CategoriesAndBrandsAreCentralPerMarketTest extends TestCase
{
    use BuildsProductCatalog;

    private const PAIN_RELIEF = 10;

    private const TABLETS = 11;

    private const BRAND = 5;

    /** The ways a country could be written onto a central table. A column named any of these is the defect this guards against. */
    private const COUNTRY_COLUMNS = ['storefront_country', 'country', 'country_code', 'market', 'market_code', 'legal_entity_id'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->giveProductsTheirMarket();

        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.countries.AE.active' => true,
        ]);

        DB::table('categories')->insert([
            ['id' => self::PAIN_RELIEF, 'name' => 'Pain relief', 'slug' => 'pain-relief', 'parent_id' => 0, 'position' => 0, 'priority' => 1],
            ['id' => self::TABLETS, 'name' => 'Tablets', 'slug' => 'tablets', 'parent_id' => self::PAIN_RELIEF, 'position' => 1, 'priority' => 1],
        ]);
        DB::table('brands')->insert([['id' => self::BRAND, 'name' => 'Panadol', 'slug' => 'panadol', 'status' => 1]]);
    }

    protected function tearDown(): void
    {
        Cache::flush();

        parent::tearDown();
    }

    // ---- one tree and one brand table, with no country on either ---------------------------------------------------------

    public function test_the_category_tree_carries_no_country_in_its_table_its_model_or_any_migration(): void
    {
        $this->assertCentralTable(table: 'categories', model: Category::class);
    }

    public function test_the_brand_table_carries_no_country_in_its_table_its_model_or_any_migration(): void
    {
        $this->assertCentralTable(table: 'brands', model: Brand::class);
    }

    /**
     * The same row, read from two markets: one id, one slug, one parent.
     *
     * Asserted on the row and not only on the absence of a column, because a per-country tree can also be built by convention -- a second
     * row with the same slug -- and the thing that must be true is that both markets are answered the same category.
     */
    public function test_one_category_row_and_one_brand_row_answer_every_market(): void
    {
        $this->insertProduct(id: 1, name: 'Saudi paracetamol', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['brand_id' => self::BRAND, 'storefront_country' => 'SA']);
        $this->insertProduct(id: 2, name: 'Kuwaiti paracetamol', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['brand_id' => self::BRAND, 'storefront_country' => 'KW']);

        foreach ([null, 'KW', 'AE'] as $market) {
            $this->bindMarket($market);

            $category = Category::find(self::PAIN_RELIEF);
            $brand = Brand::find(self::BRAND);

            $this->assertSame('pain-relief', $category->slug, 'a market is answered its own category row');
            $this->assertSame(0, (int) $category->parent_id, 'and its own place in the tree');
            $this->assertSame('panadol', $brand->slug, 'a market is answered its own brand row');
        }

        $this->assertSame(1, DB::table('categories')->where('slug', 'pain-relief')->count(), 'one category row, not one per market');
        $this->assertSame(1, DB::table('brands')->where('slug', 'panadol')->count(), 'one brand row, not one per market');
    }

    // ---- and the products under them belong to one market ----------------------------------------------------------------

    public function test_a_categorys_product_list_holds_only_the_market_s_own_products(): void
    {
        $this->insertProduct(id: 1, name: 'Saudi paracetamol', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['storefront_country' => 'SA']);
        $this->insertProduct(id: 2, name: 'Kuwaiti paracetamol', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['storefront_country' => 'KW']);
        $this->insertProduct(id: 3, name: 'Emirati paracetamol', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['storefront_country' => 'AE']);

        $this->bindMarket('KW');
        $this->assertSame([2], $this->appListsInCategory(self::PAIN_RELIEF), "the app's category list hands Kuwait another market's product");
        $this->assertSame([2], $this->websiteListsInCategory(self::PAIN_RELIEF), "the website's category page hands Kuwait another market's product");

        $this->bindMarket(null);
        $this->assertSame([1], $this->appListsInCategory(self::PAIN_RELIEF), 'the default market is Saudi Arabia and sees its own product');
        $this->assertSame([1], $this->websiteListsInCategory(self::PAIN_RELIEF));
    }

    /**
     * The count, which is a different reader from the list and breaks on its own.
     *
     * A category screen shows "Pain relief (3)" from a `withCount` closure, and a closure that counts without `active()` tells a Kuwaiti
     * customer how many products Saudi Arabia has. Both levels are read, because each level has its own closure and its own relation.
     */
    public function test_a_categorys_product_count_counts_only_the_market_s_own_products(): void
    {
        $this->insertProduct(id: 1, name: 'Saudi one', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['storefront_country' => 'SA']);
        $this->insertProduct(id: 2, name: 'Saudi two', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['storefront_country' => 'SA']);
        $this->insertProduct(id: 3, name: 'Kuwaiti one', category: self::PAIN_RELIEF, subCategory: self::TABLETS, extra: ['storefront_country' => 'KW']);

        $this->bindMarket('KW');
        $this->assertSame(1, $this->countedInCategory(self::PAIN_RELIEF), "Kuwait is told Saudi Arabia's product count");
        $this->assertSame(1, $this->countedInSubCategory(self::TABLETS), "Kuwait is told Saudi Arabia's sub-category count");

        $this->bindMarket(null);
        $this->assertSame(2, $this->countedInCategory(self::PAIN_RELIEF));
        $this->assertSame(2, $this->countedInSubCategory(self::TABLETS));
    }

    /** A brand is listed in every market, and the number beside it is that market's own. */
    public function test_a_brand_is_listed_in_every_market_with_that_market_s_own_product_count(): void
    {
        $this->insertProduct(id: 1, name: 'Saudi one', extra: ['brand_id' => self::BRAND, 'storefront_country' => 'SA']);
        $this->insertProduct(id: 2, name: 'Saudi two', extra: ['brand_id' => self::BRAND, 'storefront_country' => 'SA']);
        $this->insertProduct(id: 3, name: 'Kuwaiti one', extra: ['brand_id' => self::BRAND, 'storefront_country' => 'KW']);

        $this->bindMarket('KW');
        $kuwait = $this->brandsListed();

        $this->bindMarket(null);
        $saudi = $this->brandsListed();

        $this->assertSame([self::BRAND], array_keys($kuwait), 'the brand is listed in Kuwait');
        $this->assertSame([self::BRAND], array_keys($saudi), 'and in the default market: one brand table, every market');
        $this->assertSame(1, $kuwait[self::BRAND], "Kuwait is told Saudi Arabia's brand product count");
        $this->assertSame(2, $saudi[self::BRAND]);
    }

    // ---- the claim registry is the seller's and the brand's, never a market's --------------------------------------------

    /**
     * A brand claim names a seller and a brand. It must name no market, or the same seller would have to claim the same brand six times
     * and a claim granted in Riyadh would say nothing about the same seller's listings in Kuwait.
     */
    public function test_a_brand_claim_names_a_seller_and_a_brand_and_no_market(): void
    {
        $claim = new BrandClaim();

        $this->assertSame([], array_values(array_intersect(self::COUNTRY_COLUMNS, $claim->getFillable())), 'a brand claim may not be filled with a market');
        $this->assertContains('brand_id', $claim->getFillable());
        $this->assertContains('seller_id', $claim->getFillable());

        $registry = (string) file_get_contents(base_path('app/Services/Marketplace/BrandRegistryService.php'));

        // Matched as a COLUMN and not as a word: the file says "marketplace" on a dozen lines and that is the desk a claim goes to, not a
        // country. A column is reached through a quote or an arrow, so that is what is looked for.
        foreach (self::COUNTRY_COLUMNS as $column) {
            $this->assertDoesNotMatchRegularExpression(
                '/[\'"`>]\s*' . preg_quote($column, '/') . '\b/',
                $registry,
                "the claim registry reads {$column}: a claim is the seller's and the brand's, never one market's",
            );
        }
    }

    // ---- helpers ---------------------------------------------------------------------------------------------------------

    /** The table, the model and every migration tree agree that this is central reference data. */
    private function assertCentralTable(string $table, string $model): void
    {
        $columns = Schema::getColumnListing($table);

        foreach (self::COUNTRY_COLUMNS as $column) {
            $this->assertNotContains($column, $columns, "{$table}.{$column} exists: the central tree has become one tree per market");
        }

        $fillable = (new $model())->getFillable();
        $this->assertSame([], array_values(array_intersect(self::COUNTRY_COLUMNS, $fillable)), $model . ' may be filled with a market');

        $adding = [];
        foreach ($this->migrationFiles() as $file) {
            $code = (string) file_get_contents($file);
            if (!preg_match("/(?:Schema::(?:table|create)\(\s*'{$table}'|ALTER TABLE `{$table}`)/", $code)) {
                continue;
            }

            foreach (self::COUNTRY_COLUMNS as $column) {
                if (str_contains($code, "'" . $column . "'") || str_contains($code, '`' . $column . '`')) {
                    $adding[] = basename($file) . ' names ' . $column;
                }
            }
        }

        $this->assertSame([], $adding, "a migration gives {$table} a market column: " . implode(', ', $adding));
    }

    /** @return list<string> */
    private function migrationFiles(): array
    {
        $files = [];
        foreach (['database/migrations', 'Modules/AI/database/migrations', 'Modules/Blog/database/migrations', 'Modules/TaxModule/database/migrations'] as $tree) {
            $directory = base_path($tree);
            if (!is_dir($directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }
            }
        }
        sort($files);

        return $files;
    }

    /** The market column, added the way the catalogue migration adds it. */
    private function giveProductsTheirMarket(): void
    {
        $migration = require database_path('migrations/2026_11_25_100000_add_storefront_country_to_products.php');
        $migration->up();
    }

    /** A request bound to one market, as `?storefront=` binds it, with the caches of the previous market forgotten. */
    private function bindMarket(?string $market): void
    {
        Cache::flush();

        $uri = '/products' . ($market === null ? '' : '?storefront=' . $market);
        $this->app->instance('request', Request::create($uri, 'GET'));
        (new ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    /** @return list<int> */
    private function appListsInCategory(int $category): array
    {
        return $this->idsOf(CategoryManager::products($category, Request::create('/api/v1/categories/products/' . $category, 'GET'), 'all'));
    }

    /** @return list<int> */
    private function websiteListsInCategory(int $category): array
    {
        return $this->idsOf(Product::active()->tap(fn ($query) => ProductManager::whereInCategory($query, $category))->get());
    }

    private function countedInCategory(int $category): int
    {
        $counted = collect(CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting())->firstWhere('id', $category);

        return (int) ($counted['product_count'] ?? -1);
    }

    private function countedInSubCategory(int $subCategory): int
    {
        $parent = collect(CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting())->firstWhere('id', self::PAIN_RELIEF);
        $child = collect($parent['childes'] ?? [])->firstWhere('id', $subCategory);

        return (int) ($child['sub_category_product_count'] ?? -1);
    }

    /** @return array<int, int> brand id to the product count shown beside it */
    private function brandsListed(): array
    {
        $listed = [];
        foreach (BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting() as $brand) {
            $listed[(int) $brand['id']] = (int) ($brand['brand_products_count'] ?? -1);
        }

        return $listed;
    }
}
