<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\ProductCodeSites;
use Tests\Support\ProductCodeLookupScanner;
use Tests\TestCase;

/**
 * Every place the platform looks a product up, filters or validates it by its SKU, its barcode or a **variant SKU** is either routed through
 * ProductCodeScope or listed here with the survey site it belongs to and why it stays as it is. A new lookup added without its country in mind fails this test, which is what
 * keeps a code that names one product in one country from silently naming two in another.
 *
 * The table is exact: a file whose count differs, or that no longer holds a lookup, fails too, so it cannot rot into a list nobody reads.
 * Lookups the scanner reads as being about another record (a colour, a currency, a coupon) are not product lookups and need no entry; a lookup whose
 * subject it cannot read is listed like a product lookup.
 */
class ProductCodeLookupGuardTest extends TestCase
{
    /**
     * file => count of lookups the scanner finds there, the survey sites they are, whether the file routes through ProductCodeScope, and why the
     * lookup itself stays.
     *
     * @var array<string, array{count: int, sites: list<string>, routed: bool, reason: string}>
     */
    private const LOOKUPS = [
        'app/Http/Controllers/Admin/Fulfillment/TorodMatchingController.php' => [
            'count' => 3, 'sites' => ['E2'], 'routed' => true,
            'reason' => 'The matching picker searches by name, SKU or barcode; ProductCodeScope::restrictToCountry keeps it to the provider\'s country. The third is the search of the carrier\'s own items, of one account, and names no product.',
        ],
        'app/Http/Controllers/Admin/OperationalCosts/ProductCostController.php' => [
            'count' => 2, 'sites' => ['F1'], 'routed' => true,
            'reason' => 'The cost-layer picker offers every country; ProductCodeScope::tagPickerRows adds the country label to each row (the layer is written by the picked product id).',
        ],
        'app/Http/Controllers/Admin/Product/ProductController.php' => [
            'count' => 2, 'sites' => ['C5', 'C6'], 'routed' => false,
            'reason' => 'The reviews filter and the promotion pickers search products by code through ProductRepository::getListWhere: a promotion has no country to narrow to, so their rows and chips name the country instead (see LABELLED_BY).',
        ],
        'app/Http/Controllers/Admin/Product/ProductArchiveController.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` a deleted product had, in the search of the archive, which holds only the countries of the employee; a product is brought back by the id of its row.',
        ],
        'app/Http/Controllers/Admin/SalesChannels/Support/ProductDirectory.php' => [
            'count' => 2, 'sites' => ['D7'], 'routed' => true,
            'reason' => 'The listing-link picker offers every country; ProductCodeScope::tagPickerRows adds the country label to each row (the link is saved by the picked id).',
        ],
        'app/Http/Controllers/Vendor/Product/ProductController.php' => [
            'count' => 1, 'sites' => ['C5'], 'routed' => false,
            'reason' => 'The vendor product search filters one seller\'s own products by code; seller products are all in the table default country until sellers have markets.',
        ],
        'app/Repositories/ProductRepository.php' => [
            'count' => 12, 'sites' => ['C2', 'C3', 'C4', 'C5', 'C6', 'C7'], 'routed' => true,
            'reason' => 'The list queries of the panels: LIKE filters of lists a person reads and pickers. The order-edit picker is narrowed by the storefront_country filter through ProductCodeScope::restrictToCountry; the rest are lists (id-keyed) or pickers whose rows name the country (see LABELLED_BY).',
        ],
        'app/Services/Catalog/ProductVariantSku.php' => [
            'count' => 2, 'sites' => ['A11'], 'routed' => true,
            'reason' => 'The variant SKU gate and the till lookup: both narrow to the product\'s country through ProductCodeScope::restrictToCountry, and both confirm the SKU by decoding the stored list.',
        ],
        'app/Services/Catalog/Sheets/ReadingOfASheet.php' => [
            'count' => 3, 'sites' => ['A9', 'A11'], 'routed' => true,
            'reason' => 'The lines of a sheet find their product by code, by barcode or by the code of a kind; every query goes through ProductCodeScope::restrictToCountry with the one country the sheet is for.',
        ],
        'app/Services/Fulfillment/Readiness/Compatibility/InventorySection.php' => [
            'count' => 2, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product lookup by a code: a read-only diagnostic that asks whether a sampled row has a variation list at all, and never resolves a product from a SKU.',
        ],
        'app/Services/PlatformAdmin/Management/PlatformOffers.php' => [
            'count' => 1, 'sites' => ['C5'], 'routed' => false,
            'reason' => 'The search that adds a product to an offer in the management app, which reads the products sold in one market only (offeredIn), so a code can name no other country\'s product.',
        ],
        'app/Services/PlatformAdmin/Management/PlatformOwnProducts.php' => [
            'count' => 1, 'sites' => ['C5'], 'routed' => true,
            'reason' => 'The search of the management app\'s product list, which reads one market\'s own products only (inMarket), so a code can name no other country\'s product.',
        ],
        'app/Services/Profiles/ProfileGoods.php' => [
            'count' => 1, 'sites' => ['C5'], 'routed' => true,
            'reason' => 'The picker of the goods somebody recommends offers every country; ProductCodeScope::countryTag names the country in each row, and the list is saved by the picked ids.',
        ],
        'app/Services/TestWorld/WorldReconciliation.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product lookup by a code: the products of a test world WITH variants, whose units are added up against the shelf.',
        ],
        'app/Services/SellerAutomation/Triggers/SelectsSimpleProducts.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product lookup by a code: a rule that picks a seller\'s products WITHOUT variants, by the list being empty; it never resolves a product from a SKU.',
        ],
        'app/Repositories/RestockProductRepository.php' => [
            'count' => 1, 'sites' => ['C8'], 'routed' => false,
            'reason' => 'The restock list filters by the product\'s code (a list a person reads; every action is keyed by the row id).',
        ],
        'app/Services/Fulfillment/ProviderMappingService.php' => [
            'count' => 2, 'sites' => ['E1'], 'routed' => true,
            'reason' => 'The Torod suggestions match the warehouse item\'s SKU and barcode; the query is restricted to the provider\'s country by ProductCodeScope::restrictToCountry.',
        ],
        'app/Services/Fulfillment/Readiness/Compatibility/CheckoutSection.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a currency row, read through a diagnostics probe that names its table in an argument.',
        ],
        'app/Repositories/MarketRepository.php' => [
            'count' => 2, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a market, which is the key of its shop in the register of markets.',
        ],
        'app/Services/Markets/MarketHistory.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a market, left out while the register is asked who else names it.',
        ],
        'app/Services/Markets/MarketSetup.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a market, found in the rows of the register.',
        ],
        'app/Services/OrderEditService.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a colour, found in a collection of colours.',
        ],
        'app/Services/Marketplace/GoodsByNumber.php' => [
            'count' => 1, 'sites' => ['C12'], 'routed' => false,
            'reason' => 'The search behind the forms of the marketplace desk (code LIKE): a person reads the answers, each with the country of its product, and the form is saved by the picked id.',
        ],
        'app/Services/SalesChannels/Inventory/LocationStockPage.php' => [
            'count' => 1, 'sites' => ['D8'], 'routed' => false,
            'reason' => 'The stock page filter (code LIKE): a list a person reads.',
        ],
        'app/Services/SalesChannels/Sync/ProductMatcher.php' => [
            'count' => 5, 'sites' => ['D1'], 'routed' => true,
            'reason' => 'The channel listing proposal matches SKU, barcode and variant SKU; ProductCodeScope::restrictToCountry keeps it to the account\'s country when that is known.',
        ],
        'app/Services/SellerCenter/Lists/InventoryList.php' => [
            'count' => 1, 'sites' => ['C10'], 'routed' => false,
            'reason' => 'A list a person reads (code LIKE); every action on a row is keyed by its id.',
        ],
        'app/Services/SellerCenter/Lists/ProductList.php' => [
            'count' => 1, 'sites' => ['C9'], 'routed' => false,
            'reason' => 'A list a person reads (code LIKE); every action on a row is keyed by its id.',
        ],
        'app/Services/SellerCenter/Search.php' => [
            'count' => 1, 'sites' => ['C11'], 'routed' => false,
            'reason' => 'The seller centre global search (code LIKE): a list a person reads.',
        ],
        'app/Services/SellerIntelligence/Producers/CatalogIntegrityProducer.php' => [
            'count' => 1, 'sites' => ['G8'], 'routed' => false,
            'reason' => 'A diagnostic that flags the same barcode inside one seller: a false positive for twins once sellers have markets.',
        ],
        'app/Utils/ProductManager.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a colour, found in a collection of colours.',
        ],
        'app/Utils/settings.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a setting in a collection of currencies and languages.',
        ],
        'app/Http/Controllers/Admin/Settings/LanguageController.php' => [
            'count' => 2, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of a language, found in collections of languages and countries.',
        ],
        'app/Http/Controllers/SharedController.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the `code` of the language a visitor picks, found in the store\'s list of languages (the security change that refuses a language the store does not list).',
        ],
        'app/Http/Controllers/Admin/Fulfillment/WhereGoodsStandController.php' => [
            'count' => 1, 'sites' => ['C13'], 'routed' => false,
            'reason' => 'Where goods stand, asked by sku. Two countries may sell one code, so every product of it is offered with its country and one is shown; an employee of one country has no such page.',
        ],
        'app/Http/Requests/Admin/Payments/PayPlanPreviewRequest.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the code of a language of the shop, and of no product.',
        ],
        'app/Repositories/BuyingRepository.php' => [
            'count' => 1, 'sites' => ['C14'], 'routed' => false,
            'reason' => 'The search of the list of what to buy, which a person reads: every line is written by the id of its product, and the list is narrowed to one country where one is chosen.',
        ],
        'app/Services/Fulfillment/Centre/NeedsOfAnAccount.php' => [
            'count' => 1, 'sites' => [], 'routed' => false,
            'reason' => 'Not a product: the code of a place of a carrier account, in a list held in memory.',
        ],
        'app/Services/Fulfillment/Depots/ThingsOfTheShop.php' => [
            'count' => 2, 'sites' => ['E4'], 'routed' => false,
            'reason' => 'The goods of one carrier account: ProductsOfAnAccount narrows them to the country of the account before the code is asked, and two things of one code are none.',
        ],
        'app/Services/Odoo/Trade/Catalogue/FindsOurProduct.php' => [
            'count' => 2, 'sites' => ['D9'], 'routed' => false,
            'reason' => 'A digital product of the shop by the code Odoo says. What it finds is narrowed to the market of the connection before it is offered, and a person ties the two.',
        ],
        'app/Services/Payments/Panel/BasketOfAPreview.php' => [
            'count' => 1, 'sites' => ['C16'], 'routed' => false,
            'reason' => 'The preview of a basket runs inside the market that is previewed, so a product of another one is not found.',
        ],
        'app/Services/ProductCards/CardsOfASeller.php' => [
            'count' => 5, 'sites' => ['C15'], 'routed' => false,
            'reason' => 'A seller looks for the same article: their own products in the markets they may see, and those of others in the country of the product only.',
        ],
        'app/Services/ProductCards/EqualBarcodes.php' => [
            'count' => 2, 'sites' => ['C15'], 'routed' => false,
            'reason' => 'Pairs of one barcode, one brand and ONE country; two countries are never compared.',
        ],
        'app/Services/Wholesale/WholesaleSheet.php' => [
            'count' => 1, 'sites' => ['B3'], 'routed' => true,
            'reason' => 'The sheet of the prices of a group: ProductCodeScope::restrictToCountry keeps it to the country of the group.',
        ],
    ];

    /**
     * The sites the registry calls labelled: the files that draw the country of a product in a picker, and the text each must hold. A labelled
     * site that lists none, or a file that lost its call, fails the guard, so a label cannot be dropped without the registry saying so.
     *
     * @var array<string, array<string, string>>
     */
    private const LABELLED_BY = [
        'C2' => [
            'resources/views/admin-views/pos/partials/_search-product.blade.php' => 'countryTag(',
        ],
        'C3' => [
            'resources/views/admin-views/pos/partials/_single-product.blade.php' => 'countryTag(',
            'resources/views/admin-views/product/product-gallery.blade.php' => '$marketOf($product)',
            'resources/views/admin-views/product/partials/offcanvas/_product-gallery-details-offcanvas.blade.php' => '$marketOf($product)',
            'resources/views/file-exports/product-list.blade.php' => 'countryColumn',
            'app/Http/Controllers/Admin/Product/ProductController.php' => 'countryColumn',
        ],
        'C4' => [
            'resources/views/admin-views/order/partials/_search-product.blade.php' => 'admin-views.partials._market-of-a-product',
            'resources/views/admin-views/deal/clearance-sale/partials/_search-product.blade.php' => 'admin-views.partials._market-of-a-product',
            'resources/views/admin-views/deal/clearance-sale/partials/_select-product.blade.php' => 'admin-views.partials._market-of-a-product',
        ],
        'C5' => [
            'resources/views/admin-views/partials/_search-product.blade.php' => 'admin-views.partials._market-of-a-product',
            'resources/views/admin-views/partials/_select-product.blade.php' => 'admin-views.partials._market-of-a-product',
        ],
        'C6' => [
            'resources/views/admin-views/partials/_search-product.blade.php' => 'admin-views.partials._market-of-a-product',
            'resources/views/admin-views/partials/_select-product.blade.php' => 'admin-views.partials._market-of-a-product',
        ],
        'C12' => [
            'app/Services/Marketplace/GoodsByNumber.php' => "'market' =>",
            'resources/assets/lavkoo-panels/areas/supply.js' => 'product.market',
        ],
        'D7' => [
            'app/Http/Controllers/Admin/SalesChannels/Support/ProductDirectory.php' => 'tagPickerRows(',
            'resources/assets/lavkoo-panels/areas/channels.js' => 'country_tag',
        ],
        'F1' => [
            'app/Http/Controllers/Admin/OperationalCosts/ProductCostController.php' => 'tagPickerRows(',
            'resources/assets/lavkoo-panels/areas/costs.js' => 'country_tag',
        ],
        'C13' => [
            'resources/views/admin-views/fulfillment/where-goods-stand.blade.php' => 'countryTag(product: $one)',
        ],
    ];

    /** The one file that may look a product up by its code without an entry: it is the answer. */
    private const THE_SCOPE = 'app/Services/Catalog/ProductCodeScope.php';

    /** @return list<array{file: string, line: int, kind: string, subject: string, text: string}> */
    private function lookupsOf(string $source, string $file = 'app/Probe.php'): array
    {
        return array_values(array_filter(
            (new ProductCodeLookupScanner())->scanSource(source: $source, file: $file),
            static fn (array $lookup): bool => $lookup['subject'] !== ProductCodeLookupScanner::OTHER,
        ));
    }

    /**
     * What is wrong between what the scanner found and what the table says.
     *
     * @param list<array{file: string, line: int, kind: string, subject: string, text: string}> $found
     * @param array<string, array{count: int, sites: list<string>, routed: bool, reason: string}> $table
     * @param callable(string): string $contentsOf
     * @return list<string>
     */
    public static function problemsOf(array $found, array $table, array $siteIds, callable $contentsOf): array
    {
        $problems = [];
        $counted = [];
        foreach ($found as $lookup) {
            if ($lookup['file'] !== self::THE_SCOPE) {
                $counted[$lookup['file']][] = $lookup;
            }
        }

        foreach ($counted as $file => $lookups) {
            $listed = $table[$file] ?? null;
            if ($listed === null) {
                $lines = implode(', ', array_column($lookups, 'line'));
                $problems[] = "{$file} looks a record up by code or barcode (line {$lines}, {$lookups[0]['subject']}) and is neither routed through ProductCodeScope nor listed in the table of this test.";
            } elseif ($listed['count'] !== count($lookups)) {
                $problems[] = sprintf('%s holds %d such lookups and the table says %d: list the new one with its survey site and a reason, or route it through ProductCodeScope.', $file, count($lookups), $listed['count']);
            }
        }
        foreach ($table as $file => $listed) {
            if (!isset($counted[$file])) {
                $problems[] = "{$file} is listed but no longer holds a lookup: remove its entry.";

                continue;
            }
            if (trim($listed['reason']) === '') {
                $problems[] = "{$file} is listed without a reason.";
            }
            if ($listed['routed'] && !str_contains($contentsOf($file), 'ProductCodeScope')) {
                $problems[] = "{$file} is listed as routed through ProductCodeScope but does not use it.";
            }
            foreach ($listed['sites'] as $site) {
                if (!in_array($site, $siteIds, true)) {
                    $problems[] = "{$file} names the survey site {$site}, which ProductCodeSites does not know.";
                }
            }
        }

        return $problems;
    }

    // ---- the real tree ---------------------------------------------------------------------------------------------------------

    public function test_every_lookup_of_a_product_by_code_or_barcode_is_routed_or_listed(): void
    {
        $found = array_values(array_filter(
            (new ProductCodeLookupScanner())->scan(roots: [app_path(), base_path('Modules')], base: base_path()),
            static fn (array $lookup): bool => $lookup['subject'] !== ProductCodeLookupScanner::OTHER,
        ));
        $siteIds = array_column(ProductCodeSites::all(), 'id');

        $problems = self::problemsOf($found, self::LOOKUPS, $siteIds, static fn (string $file): string => (string) file_get_contents(base_path($file)));

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_every_entry_names_a_site_the_registry_knows_or_says_it_is_not_a_product_or_dead_code(): void
    {
        $siteIds = array_column(ProductCodeSites::all(), 'id');

        foreach (self::LOOKUPS as $file => $entry) {
            $this->assertFileExists(base_path($file));
            foreach ($entry['sites'] as $site) {
                $this->assertContains($site, $siteIds, $file);
            }
            $this->assertTrue($entry['sites'] !== [] || str_starts_with($entry['reason'], 'Not a product') || str_starts_with($entry['reason'], 'Dead code'), "{$file} has no survey site and does not say it is not a product or dead code");
        }
    }

    public function test_the_registry_does_not_call_a_site_covered_while_its_lookup_is_still_unrouted(): void
    {
        $covered = array_column(array_filter(ProductCodeSites::all(), static fn (array $site): bool => $site['status'] === ProductCodeSites::COVERED), 'id');

        foreach (self::LOOKUPS as $file => $entry) {
            if (!$entry['routed']) {
                $this->assertSame([], array_values(array_intersect($entry['sites'], $covered)), "{$file} is not routed through ProductCodeScope, so its sites are not covered");
            }
        }
    }

    /**
     * What is wrong between the sites the registry calls labelled and the files that are said to draw their label.
     *
     * @param list<string> $labelled
     * @param array<string, array<string, string>> $table
     * @param callable(string): ?string $contentsOf the text of a file, or null when it does not exist
     * @return list<string>
     */
    public static function labelProblemsOf(array $labelled, array $table, callable $contentsOf): array
    {
        $problems = [];
        foreach (array_diff($labelled, array_keys($table)) as $site) {
            $problems[] = "{$site} is labelled in the registry and names no file that draws its label.";
        }
        foreach (array_diff(array_keys($table), $labelled) as $site) {
            $problems[] = "{$site} lists label files but is not labelled in the registry.";
        }
        foreach ($table as $site => $files) {
            foreach ($files as $file => $needle) {
                $text = $contentsOf($file);
                if ($text === null) {
                    $problems[] = "{$file} (a label file of {$site}) does not exist.";
                } elseif (!str_contains($text, $needle)) {
                    $problems[] = "{$file} no longer draws the country label of {$site}.";
                }
            }
        }

        return $problems;
    }

    public function test_every_labelled_site_names_the_files_that_draw_its_label_and_each_still_does(): void
    {
        $labelled = array_column(array_filter(ProductCodeSites::all(), static fn (array $site): bool => $site['status'] === ProductCodeSites::LABELLED), 'id');

        $problems = self::labelProblemsOf($labelled, self::LABELLED_BY, static fn (string $file): ?string => is_file(base_path($file)) ? (string) file_get_contents(base_path($file)) : null);

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    public function test_a_labelled_site_without_label_files_or_with_a_file_that_lost_its_call_fails_the_guard(): void
    {
        $table = ['C5' => ['resources/views/x.blade.php' => 'countryTag(']];

        $this->assertSame([], self::labelProblemsOf(['C5'], $table, static fn (): string => '{{ $tag->countryTag(product: $product) }}'));
        $this->assertCount(1, self::labelProblemsOf(['C5', 'C6'], $table, static fn (): string => '{{ $tag->countryTag(product: $product) }}'), 'C6 names no file');
        $this->assertCount(1, self::labelProblemsOf([], $table, static fn (): string => 'countryTag('), 'C5 is not labelled any more');
        $this->assertCount(1, self::labelProblemsOf(['C5'], $table, static fn (): string => '{{ $product->name }}'), 'the call is gone');
        $this->assertCount(1, self::labelProblemsOf(['C5'], $table, static fn (): ?string => null), 'the file is gone');
    }

    // ---- the scanner and the guard are not blind --------------------------------------------------------------------------------

    public function test_a_product_lookup_is_found_whichever_way_it_is_written(): void
    {
        $sources = [
            'the model' => '<?php class A { function f($c) { return Product::where("code", $c)->first(); } }',
            'the model, qualified' => '<?php class A { function f($c) { return \App\Models\Product::whereIn(\'barcode\', $c)->get(); } }',
            'an array of columns' => '<?php class A { function f($c) { return Product::where([\'added_by\' => \'seller\', \'code\' => $c])->first(); } }',
            'the table' => '<?php class A { function f($c) { return DB::table(\'products\')->where(\'code\', $c)->exists(); } }',
            'a closure inside the model query' => '<?php class A { function f($c) { return Product::query()->where(function ($query) use ($c) { $query->where(\'code\', $c)->orWhere(\'barcode\', $c); })->get(); } }',
            'a closure inside a block inside a closure' => '<?php class A { function f($c) { return Product::when($c, function ($query) use ($c) { if ($c) { $query->orWhere(\'code\', \'like\', $c); } })->get(); } }',
            'an arrow function' => '<?php class A { function f($c) { return Product::where(fn ($query) => $query->where(\'code\', $c))->get(); } }',
            'the repository' => '<?php class A { function f($c) { return $this->productRepo->getFirstWhere(params: [\'code\' => $c]); } }',
            'the repository property' => '<?php class A { function f($c) { return $this->product->where(\'code\', $c)->first(); } }',
            'a unique rule string' => '<?php class A { function f() { return [\'code\' => \'required|unique:products\']; } }',
            'a unique rule on a column' => '<?php class A { function f() { return [\'code\' => \'required|unique:products,code,5\']; } }',
            'a unique rule object' => '<?php class A { function f() { return Rule::unique(\'products\', \'code\'); } }',
            'a nullsafe chain' => '<?php class A { function f($c) { return Product::query()?->where(\'code\', $c)->first(); } }',
            'a variant SKU filter' => '<?php class A { function f($s) { return Product::where(\'variation\', \'like\', "%".$s."%")->get(); } }',
            'a variant SKU filter on the table' => '<?php class A { function f($s) { return DB::table(\'products\')->where(\'variation\', \'like\', $s)->get(); } }',
        ];

        foreach ($sources as $name => $source) {
            $found = $this->lookupsOf($source);

            $this->assertNotEmpty($found, "the scanner missed: {$name}");
            $this->assertSame(ProductCodeLookupScanner::PRODUCT, $found[0]['subject'], "read wrongly: {$name}");
        }
    }

    public function test_a_lookup_on_another_record_is_not_a_product_lookup(): void
    {
        $sources = [
            'a colour' => '<?php class A { function f($c) { return Color::where("code", $c)->first(); } }',
            'a currency in a condition' => '<?php class A { function f($c) { if ($c && Currency::where([\'code\' => $c, \'status\' => 1])->first()) { return 1; } } }',
            'a coupon' => '<?php class A { function f($c) { return \App\Models\Coupon::where([\'code\' => $c])->first(); } }',
            'another table' => '<?php class A { function f($c) { return DB::table(\'analytics_campaigns\')->where(\'code\', $c)->first(); } }',
            'a cast around a model' => '<?php class A { function f($c) { $rate = (float) (Currency::where(\'code\', $c)->value(\'rate\') ?? 0); } }',
            'the colour repository' => '<?php class A { function f($c) { return $this->colorRepo->getFirstWhere([\'code\' => $c]); } }',
        ];

        foreach ($sources as $name => $source) {
            $all = (new ProductCodeLookupScanner())->scanSource(source: $source, file: 'app/Probe.php');

            $this->assertNotEmpty($all, "the scanner missed: {$name}");
            $this->assertSame(ProductCodeLookupScanner::OTHER, $all[0]['subject'], "read wrongly: {$name}");
        }
    }

    public function test_a_lookup_whose_subject_cannot_be_read_is_not_skipped(): void
    {
        $found = $this->lookupsOf('<?php class A { function f($query, $c) { return $query->where("code", $c)->first(); } }');

        $this->assertSame([ProductCodeLookupScanner::UNKNOWN], array_column($found, 'subject'));
    }

    public function test_a_comment_a_string_and_a_name_that_only_mention_a_lookup_are_not_lookups(): void
    {
        $source = '<?php class A {
            // Product::where("code", $c)->first()
            /** unique:products */
            function f($c) {
                $text = "Product::where(\'code\', 1)";
                $this->where_code = $c;
                return Product::where("name", $c)->whereIn("id", [1])->first();
            }
        }';

        $this->assertSame([], $this->lookupsOf($source));
    }

    public function test_a_new_unlisted_lookup_fails_the_guard(): void
    {
        $found = $this->lookupsOf('<?php class A { function f($c) { return Product::where("code", $c)->first(); } }', 'app/Services/Brand/New.php');

        $problems = self::problemsOf($found, [], ['C1'], static fn (): string => '');

        $this->assertCount(1, $problems);
        $this->assertStringContainsString('app/Services/Brand/New.php', $problems[0]);
        $this->assertStringContainsString('neither routed through ProductCodeScope nor listed', $problems[0]);
    }

    public function test_a_second_lookup_in_a_listed_file_fails_the_guard(): void
    {
        $file = 'app/Services/SellerCenter/Search.php';
        $one = $this->lookupsOf('<?php class A { function f($c) { return Product::where("code", $c)->first(); } }', $file);
        $two = $this->lookupsOf('<?php class A { function f($c) { return Product::where("code", $c)->first() ?? Product::where("barcode", $c)->first(); } }', $file);

        $this->assertSame([], self::problemsOf($one, [$file => self::LOOKUPS[$file]], ['C11'], static fn (): string => ''));
        $problems = self::problemsOf($two, [$file => self::LOOKUPS[$file]], ['C11'], static fn (): string => '');
        $this->assertCount(1, $problems);
        $this->assertStringContainsString('holds 2 such lookups and the table says 1', $problems[0]);
    }

    public function test_an_entry_that_no_longer_has_a_lookup_fails_the_guard(): void
    {
        $problems = self::problemsOf([], ['app/Services/Gone.php' => ['count' => 1, 'sites' => ['C1'], 'routed' => false, 'reason' => 'x']], ['C1'], static fn (): string => '');

        $this->assertSame(['app/Services/Gone.php is listed but no longer holds a lookup: remove its entry.'], $problems);
    }

    public function test_a_file_listed_as_routed_must_use_the_scope(): void
    {
        $file = 'app/Services/Routed.php';
        $found = $this->lookupsOf('<?php class A { function f($c) { return Product::where("code", $c)->first(); } }', $file);
        $table = [$file => ['count' => 1, 'sites' => ['C1'], 'routed' => true, 'reason' => 'x']];

        $this->assertCount(1, self::problemsOf($found, $table, ['C1'], static fn (): string => '<?php // nothing here'));
        $this->assertSame([], self::problemsOf($found, $table, ['C1'], static fn (): string => '<?php use App\Services\Catalog\ProductCodeScope;'));
    }

    public function test_an_entry_without_a_reason_or_with_an_unknown_site_fails_the_guard(): void
    {
        $file = 'app/Services/Odd.php';
        $found = $this->lookupsOf('<?php class A { function f($c) { return Product::where("code", $c)->first(); } }', $file);

        $this->assertCount(1, self::problemsOf($found, [$file => ['count' => 1, 'sites' => ['C1'], 'routed' => false, 'reason' => ' ']], ['C1'], static fn (): string => ''));
        $this->assertCount(1, self::problemsOf($found, [$file => ['count' => 1, 'sites' => ['Z9'], 'routed' => false, 'reason' => 'x']], ['C1'], static fn (): string => ''));
    }

    public function test_the_scope_itself_is_the_one_file_that_needs_no_entry(): void
    {
        $found = $this->lookupsOf('<?php class A { function f($c) { return Product::where("code", $c)->first(); } }', 'app/Services/Catalog/ProductCodeScope.php');

        $this->assertSame([], self::problemsOf($found, [], [], static fn (): string => ''));
    }
}
