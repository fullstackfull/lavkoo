<?php

namespace Tests\Feature\Catalogue;

use App\Contracts\Repositories\BrandRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsProductCatalog;
use Tests\TestCase;

/**
 * B-168: creating a category or a brand creates no product, and every product creator is an explicit admin, seller or import action.
 *
 * Why this is a criterion at all: a storefront narrows products by the country on the PRODUCT ROW. A category or a brand carries no
 * country (B-11), so if any write to the taxonomy also made a product row, that row would be born with whatever country the writer's
 * request happened to carry -- or with the Saudi default -- and would show up in a market nobody chose for it. The criterion is the
 * guarantee that the only way a products row comes into being is an action somebody took deliberately, in a place that knows the market.
 *
 * It was CODED on a reading: "Creators: ProductRepository add and addArray, seller v2 and v3, M5aznProductImporter; none keyed on a
 * category or brand; untested". Two things were wrong with leaving it there. The reading had already gone stale -- `ProductCopyToCountry`
 * is a sixth creator, added since, and `ProductRepository::addArrayAndGetIds` is a second insert in the repository -- and nothing drove
 * the taxonomy writes at all, so "creates no product" rested on no measurement.
 *
 * This class takes both halves. The first three tests DRIVE the category and brand writes through the repositories every admin
 * controller calls (add, update and delete, including a sub category under a parent) and read the products table before and after. The
 * last two are the REGISTER: every site in `app/` and `Modules/` that can bring a products row into being is named here with the action
 * it belongs to, and a creator added without a line here fails.
 *
 * TEETH. This lane may not change `app/`, so the register's teeth are in its own shape: it is an exact comparison of a scan against a
 * hand-written list, so a creator added anywhere in `app/` or `Modules/` fails `test_every_product_creator_is_a_named_admin_seller_or
 * _import_action` by name, and a creator REMOVED fails it too. `test_the_scan_still_reads_the_code` is the guard against the scan
 * silently reading nothing, which is the one way a register like this rots into a test that passes whatever happens.
 */
class CreatingACategoryOrABrandCreatesNoProductTest extends TestCase
{
    use BuildsProductCatalog;

    /**
     * Every site in `app/` and `Modules/` that can bring a products row into being, with how many such writes it holds and the
     * deliberate action it belongs to. None of them is reached from a write to a category or a brand.
     *
     * @var array<string, array{writes: int, action: string}>
     */
    private const CREATORS = [
        'app/Repositories/ProductRepository.php' => ['writes' => 3, 'action' => 'the admin product form (add) and the bulk import (addArray, addArrayAndGetIds)'],
        'app/Http/Controllers/RestAPI/v2/seller/ProductController.php' => ['writes' => 1, 'action' => 'a seller posting a product to api/v2'],
        'app/Http/Controllers/RestAPI/v3/seller/ProductController.php' => ['writes' => 1, 'action' => 'a seller posting a product to api/v3'],
        'app/Services/Fulfillment/Providers/M5azn/M5aznProductImporter.php' => ['writes' => 1, 'action' => 'the M5azn marketplace import, which an operator starts'],
        'app/Services/Catalog/ProductCopyToCountry.php' => ['writes' => 1, 'action' => 'an admin copying one named product into one named country'],
        'app/Services/Catalog/ProductArchive.php' => ['writes' => 1, 'action' => 'an employee bringing back one deleted product that was sold'],
        'app/Services/Odoo/Trade/Catalogue/BringsInProducts.php' => ['writes' => 1, 'action' => 'a product of Odoo brought in, switched off, where the owner chose that products come from there'],
    ];

    /** The shapes that bring a products row into being. A new one belongs in this list and in CREATORS at the same time. */
    private const WRITE_PATTERNS = [
        '/new\s+Product\s*\(/',
        '/\bProduct::(create|firstOrCreate|updateOrCreate|insert|insertGetId)\s*\(/',
        '/DB::table\(\s*[\'"]products[\'"]\s*\)->(insert|insertGetId|updateOrInsert)\s*\(/',
        '/->product->(create|firstOrCreate|updateOrCreate|insert|insertGetId)\s*\(/',
        '/->products\(\)->(create|createMany|firstOrCreate)\s*\(/',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCatalogTables();
        $this->seedCatalog();
    }

    /** @return list<int> the ids in the products table, so that a row that appeared is named and not merely counted. */
    private function productIds(): array
    {
        return DB::table('products')->orderBy('id')->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    public function test_adding_a_category_and_a_sub_category_creates_no_product(): void
    {
        $before = $this->productIds();

        $category = app(CategoryRepositoryInterface::class)->add(data: ['name' => 'Serums', 'slug' => 'serums', 'parent_id' => 0, 'position' => 0]);
        $subCategory = app(CategoryRepositoryInterface::class)->add(data: ['name' => 'Night serums', 'slug' => 'night-serums', 'parent_id' => $category->id, 'position' => 1]);

        $this->assertSame($before, $this->productIds(), 'a write to the category tree brought a products row into being');
        $this->assertSame(2, DB::table('categories')->whereIn('id', [$category->id, $subCategory->id])->count(), 'the category write did not happen, so nothing was measured');
    }

    public function test_adding_a_brand_creates_no_product(): void
    {
        $before = $this->productIds();

        $brand = app(BrandRepositoryInterface::class)->add(data: ['name' => 'A brand of its own', 'slug' => 'a-brand-of-its-own', 'status' => 1]);

        $this->assertSame($before, $this->productIds(), 'a write to the brands table brought a products row into being');
        $this->assertSame(1, DB::table('brands')->where('id', $brand->id)->count(), 'the brand write did not happen, so nothing was measured');
    }

    /** Updating and deleting are writes too, and a hook on either would be just as able to make a row. */
    public function test_updating_or_deleting_a_category_or_a_brand_creates_no_product(): void
    {
        $category = app(CategoryRepositoryInterface::class)->add(data: ['name' => 'Serums', 'slug' => 'serums', 'parent_id' => 0, 'position' => 0]);
        $brand = app(BrandRepositoryInterface::class)->add(data: ['name' => 'A brand', 'slug' => 'a-brand', 'status' => 1]);
        $before = $this->productIds();

        app(CategoryRepositoryInterface::class)->update(id: (string) $category->id, data: ['name' => 'Serums renamed']);
        app(BrandRepositoryInterface::class)->update(id: (string) $brand->id, data: ['name' => 'A brand renamed']);
        app(CategoryRepositoryInterface::class)->delete(params: ['id' => $category->id]);
        app(BrandRepositoryInterface::class)->delete(params: ['id' => $brand->id]);

        $this->assertSame($before, $this->productIds(), 'updating or deleting a category or a brand brought a products row into being');
        $this->assertSame(0, DB::table('categories')->where('id', $category->id)->count(), 'the delete did not happen, so nothing was measured');
    }

    public function test_every_product_creator_is_a_named_admin_seller_or_import_action(): void
    {
        $registered = array_map(static fn (array $entry): int => $entry['writes'], self::CREATORS);

        $this->assertSame(
            $registered,
            $this->scanForProductCreators(),
            'a site that can bring a products row into being is not accounted for in this file. Either it is an explicit admin, seller '
            . 'or import action and belongs in self::CREATORS with the action it serves, or it is a product created as a side effect of '
            . 'something a person did not ask for, which B-168 says must not exist. A count that fell is just as much a change: lower it.',
        );
    }

    /** A register that scans nothing passes forever. This is what says the scan still reads the application. */
    public function test_the_scan_still_reads_the_code(): void
    {
        $found = $this->scanForProductCreators();

        $this->assertGreaterThanOrEqual(5, count($found), 'the scan found almost no creators, so it is no longer reading the code');
        $this->assertArrayHasKey('app/Repositories/ProductRepository.php', $found, 'the repository every admin product write goes through was not read');
    }

    /**
     * @return array<string, int> the files that can bring a products row into being, by path relative to the root, with the number of
     *                            such writes in each, in the order the register names them
     */
    private function scanForProductCreators(): array
    {
        $found = [];

        foreach (['app', 'Modules'] as $tree) {
            foreach ($this->phpFilesIn(base_path($tree)) as $path) {
                $source = file_get_contents($path);
                $writes = 0;

                foreach (self::WRITE_PATTERNS as $pattern) {
                    $writes += preg_match_all($pattern, $source);
                }

                if ($writes > 0) {
                    $found[str_replace(base_path() . '/', '', $path)] = $writes;
                }
            }
        }

        ksort($found);
        $ordered = [];
        foreach (array_keys(self::CREATORS) as $registered) {
            if (isset($found[$registered])) {
                $ordered[$registered] = $found[$registered];
                unset($found[$registered]);
            }
        }

        return $ordered + $found;
    }

    /** @return list<string> */
    private function phpFilesIn(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }
}
