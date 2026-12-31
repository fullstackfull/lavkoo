<?php

namespace Tests\Feature\Catalog;

use App\Models\Admin;
use App\Models\InventoryLocation;
use App\Models\ProductFact;
use App\Models\ProductWork;
use App\Models\ProductWorkLine;
use App\Models\Seller;
use App\Services\Catalog\Sheets\FullSheet;
use App\Services\Catalog\Sheets\ReadingOfASheet;
use App\Services\Catalog\Sheets\SheetOfProducts;
use App\Services\Catalog\Works\WordsOfAWork;
use App\Services\Catalogue\ProductFactForm;
use App\Services\Catalogue\ProductFacts;
use App\Services\Marketplace\ProductReview\PartsOfAProduct;
use App\Services\Marketplace\ProductReview\WhatIsLookedAt;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Rap2hpoutre\FastExcel\FastExcel;
use Tests\Feature\Pos\PosTillTestCase;
use Tests\Support\BuildsInventoryHolds;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\RunsBulkImport;

/** A sheet finds the products it names, shows what it would change, changes only the filled cells, and never makes a second product of one that is there. */
final class ASheetChangesTheProductsItNamesTest extends PosTillTestCase
{
    use BuildsInventoryHolds;
    use BuildsStaffScopeWorld;
    use RunsBulkImport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildStaffAdminTables();
        $this->buildInventoryTables();
        $this->createImportTables();
        DB::table('shops')->insertOrIgnore(['id' => 2, 'seller_id' => self::SELLER_ID, 'author_type' => 'vendor', 'name' => 'Vendor shop']);
        DB::table('inventory_locations')->updateOrInsert(['id' => 1], ['code' => 'OWN', 'name' => 'Shelf', 'type' => InventoryLocation::TYPE_OWN, 'source_of_truth' => InventoryLocation::TRUTH_PLATFORM, 'is_active' => 1]);
        (require database_path('migrations/2027_05_10_100100_create_the_works_on_many_products.php'))->up();
        foreach (['details', 'unit', 'minimum_order_qty', 'refundable', 'video_provider', 'video_url', 'barcode', 'thumbnail_storage_type', 'color_image', 'sub_category_id', 'sub_sub_category_id', 'purchase_price', 'shipping_cost', 'attributes', 'featured_status', 'shop_id', 'category_ids'] as $column) {
            Schema::hasColumn('products', $column) || Schema::table('products', static fn (Blueprint $table) => $table->string($column)->nullable());
        }
        DB::table('categories')->insert([['id' => 1, 'name' => 'Care', 'slug' => 'care', 'position' => 0, 'parent_id' => 0], ['id' => 2, 'name' => 'Face', 'slug' => 'face', 'position' => 1, 'parent_id' => 1]]);
        $this->shelfProduct(id: 1, stock: 10, price: 40);
        $this->shelfProduct(id: 2, stock: 9, price: 40, variation: json_encode([['type' => 'S', 'price' => 40, 'sku' => 'two-s', 'qty' => 2], ['type' => 'M', 'price' => 50.5, 'sku' => 'two-m', 'qty' => 7]]));
        $this->shelfProduct(id: 3, stock: 10, till: self::VENDOR_TILL, price: 40);
        DB::table('products')->update(['category_id' => 1, 'unit' => 'pc']);
        $this->asAdmin();
    }

    public function test_nothing_happens_before_the_word_and_then_only_the_filled_cells_change(): void
    {
        $work = $this->look([
            ['code' => 'CODE1', 'name' => '', 'unit_price' => 45.5, 'current_stock' => 12, 'variant' => ''],
            ['code' => 'code2', 'name' => 'Second', 'unit_price' => '', 'current_stock' => '', 'variant' => ''],
            ['code' => 'CODE2', 'name' => '', 'unit_price' => 55, 'current_stock' => 1, 'variant' => 'S'],
            ['code' => 'two-m', 'name' => '', 'unit_price' => '', 'current_stock' => 9, 'variant' => ''],
            ['code' => 'CODE1', 'name' => 'Again', 'unit_price' => '', 'current_stock' => '', 'variant' => ''],
            ['code' => 'CODE3', 'name' => 'Not mine', 'unit_price' => '', 'current_stock' => '', 'variant' => ''],
            ['code' => 'NOBODY', 'name' => 'Who', 'unit_price' => '', 'current_stock' => '', 'variant' => ''],
        ], ReadingOfASheet::CHANGE);

        $this->assertSame([ProductWork::SEEN, 7, 3], [$work->state, $work->total, $work->refused]);
        $this->assertSame(['this_code_stands_twice_in_the_sheet', 'another_product_has_this_code', 'there_is_no_product_with_this_code'], $this->reasonsOf($work));
        $this->assertSame(['unit_price' => [40, 45.5], 'current_stock' => [10, 12]], $work->lines()->where('product_id', 1)->first()->change);
        $this->assertSame([40.0, 10], [$this->of(1, 'unit_price'), $this->of(1, 'current_stock')]);

        $this->doIt($work);
        $this->assertSame(['Product 1', 45.5, 12], [$this->of(1, 'name'), $this->of(1, 'unit_price'), $this->of(1, 'current_stock')]);
        $this->assertSame(['Second', 40.0, 10], [$this->of(2, 'name'), $this->of(2, 'unit_price'), $this->of(2, 'current_stock')]);
        $kinds = json_decode(DB::table('products')->where('id', 2)->value('variation'), true);
        $this->assertSame([[55, 1], [50.5, 9]], array_map(static fn (array $kind): array => [$kind['price'], $kind['qty']], $kinds));
        $this->assertSame('Product 3', $this->of(3, 'name'));
        $this->assertSame(3, DB::table('products')->count());
        $this->assertSame([-1, 2, 2], DB::table('stock_movements')->orderBy('qty_change')->pluck('qty_change')->map(intval(...))->all());
    }

    public function test_the_sheet_the_products_left_in_comes_back_and_changes_nothing_and_what_was_sold_meanwhile_stays_sold(): void
    {
        $rows = $this->exported('admin');
        $this->assertSame([['CODE1', '', 10], ['CODE2', '', ''], ['CODE2', 'S', 2], ['CODE2', 'M', 7]], array_map(static fn (array $row): array => [$row['code'], (string) $row['variant'], $row['current_stock']], $rows));
        $this->assertSame([], $this->look($rows, ReadingOfASheet::BOTH)->lines()->get()->all());

        DB::table('products')->where('id', 1)->update(['current_stock' => 7]);
        $this->assertSame(0, $this->look($rows, ReadingOfASheet::BOTH)->total);

        $rows[0]['current_stock'] = 15;
        $this->doIt($this->look($rows, ReadingOfASheet::BOTH));
        $this->assertSame(12, $this->of(1, 'current_stock'));
    }

    public function test_a_new_line_begins_a_product_with_its_code_its_taxes_and_its_place_in_the_history_of_the_stock(): void
    {
        $new = ['code' => 'NEW-1', 'barcode' => '6281000000012', 'name' => 'Rose cream', 'category_id' => 1, 'sub_category_id' => 2, 'unit' => 'pc', 'unit_price' => 20, 'current_stock' => 6, 'tax_ids' => '1,2'];
        $work = $this->look([$new, ['code' => 'NEW-2', 'category_id' => 9], ['code' => 'NEW-3', 'name' => ''], ['code' => 'CODE1']], ReadingOfASheet::ADD);
        $this->assertSame(['the_shop_has_nothing_by_that_name', 'is_empty_and_has_to_be_filled', 'there_is_a_product_with_this_code_already'], $this->reasonsOf($work));

        $this->doIt($work);
        $product = DB::table('products')->where('code', 'NEW-1')->sole();
        $this->assertSame(['Rose cream', '6281000000012', 6, 1, 1, 2], [$product->name, $product->barcode, $product->current_stock, $product->status, $product->request_status, (int) $product->sub_category_id]);
        $this->assertSame([1, 2], $this->taxesOf($product->id));
        $this->assertSame([6, 1], array_values((array) DB::table('stock_movements')->where('product_id', $product->id)->first(['qty_change', 'created_by'])));

        $this->assertSame(['there_is_a_product_with_this_code_already'], $this->reasonsOf($this->look([$new], ReadingOfASheet::ADD)));
        $this->assertSame(0, $this->look([$new], ReadingOfASheet::BOTH)->total);
    }

    public function test_the_refused_lines_come_back_with_why_and_can_be_brought_again(): void
    {
        $work = $this->look([['code' => 'CODE1', 'unit_price' => -4], ['code' => 'CODE2', 'unit_price' => 41]], ReadingOfASheet::CHANGE);
        $rows = $this->rowsOf($this->get(route('admin.products.sheet.refused', $work))->assertOk());
        $this->assertSame([['CODE1', -4]], array_map(static fn (array $row): array => [$row['code'], (int) $row['unit_price']], $rows));
        $this->assertStringStartsWith('unit_price: ', $rows[0][FullSheet::WHY]);

        $rows[0]['unit_price'] = 44;
        $this->doIt($this->look($rows, ReadingOfASheet::CHANGE));
        $this->assertSame(44.0, $this->of(1, 'unit_price'));
    }

    public function test_a_seller_changes_only_their_own_and_their_new_ones_keep_their_taxes(): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor', 'l_name' => 'One']), 'seller');
        $this->assertSame(['CODE3'], array_column($this->exported('vendor'), 'code'));

        $work = $this->look([['code' => 'CODE1', 'unit_price' => 1], ['code' => 'CODE3', 'unit_price' => 33]], ReadingOfASheet::CHANGE, 'vendor');
        $this->doIt($work, 'vendor');
        $this->assertSame([40.0, 33.0], [$this->of(1, 'unit_price'), $this->of(3, 'unit_price')]);
        $this->asAdmin();
        $this->get(route('admin.products.sheet.show', $work))->assertNotFound();

        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor', 'l_name' => 'One']), 'seller');
        $this->post('/vendor/products/bulk-import', ['products_file' => $this->importRequest(['1,2'])->file('products_file')])->assertRedirect();
        $this->assertSame([1, 2], $this->taxesOf((int) DB::table('products')->where('name', 'Imported 1')->value('id')));
    }

    public function test_what_the_shop_looks_at_first_waits_when_a_seller_changes_it_by_a_sheet_and_the_price_does_not(): void
    {
        (require collect(glob(database_path('migrations/*.php')))->first(static fn (string $file): bool => str_contains((string) file_get_contents($file), "create('product_changes'")))->up();
        DB::table('products')->where('id', 3)->update(['request_status' => 1]);
        WhatIsLookedAt::choose(parts: [PartsOfAProduct::NAME]);
        Cache::flush();
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER_ID, 'f_name' => 'Vendor', 'l_name' => 'One']), 'seller');

        $work = $this->look([['code' => 'CODE3', 'name' => 'Another name', 'unit_price' => 33]], ReadingOfASheet::CHANGE, 'vendor');
        $this->doIt($work, 'vendor');

        $this->assertSame(['Product 3', 33.0], [$this->of(3, 'name'), $this->of(3, 'unit_price')]);
        $waiting = DB::table('product_changes')->where('product_id', 3)->sole();
        $this->assertSame(['waiting', 'sheet', self::SELLER_ID], [$waiting->state, $waiting->source, (int) $waiting->seller_id]);
        $this->assertStringContainsString('Another name', $waiting->after);
        $this->assertTrue(app(WordsOfAWork::class)->hasChangesThatWait($work), 'the seller is not told that it waits');

        $this->asAdmin();
        $this->doIt($this->look([['code' => 'CODE1', 'name' => 'Mine at once']], ReadingOfASheet::CHANGE));
        $this->assertSame('Mine at once', $this->of(1, 'name'));
    }

    public function test_what_a_product_tells_of_itself_leaves_with_the_sheet_and_comes_back(): void
    {
        (require database_path('migrations/2027_05_07_100000_let_a_product_tell_its_facts.php'))->up();
        DB::table('business_settings')->updateOrInsert(['type' => ProductFacts::SETTING], ['value' => '1']);
        Cache::flush();
        app(ProductFacts::class)->forget();
        app(ProductFactForm::class)->save(written: ['names' => ['en' => 'Skin type'], 'kind' => ProductFact::CHOICES, 'is_on' => true, 'choices' => ['new-1' => ['en' => 'Dry'], 'new-2' => ['en' => 'Oily']]]);
        app(ProductFactForm::class)->save(written: ['names' => ['en' => 'How to use'], 'kind' => ProductFact::WORDS, 'is_on' => true, 'place' => 2]);
        app(ProductFacts::class)->forget();

        $lines = [
            ['code' => 'CODE1', 'fact: Skin type' => 'dry | Oily', 'fact: How to use (en)' => 'At night'],
            ['code' => 'CODE2', 'fact: Skin type' => 'Blue', 'fact: How to use (en)' => ''],
            ['code' => 'NEW-1', 'fact: Skin type' => 'Oily', 'fact: How to use (en)' => '', 'name' => 'Rose cream', 'category_id' => 1, 'unit' => 'pc', 'unit_price' => 20],
        ];
        $lines[0] += ['name' => '', 'category_id' => '', 'unit' => '', 'unit_price' => ''];
        $lines[1] += ['name' => '', 'category_id' => '', 'unit' => '', 'unit_price' => ''];
        $work = $this->look($lines, ReadingOfASheet::BOTH);
        $this->assertSame(['the_shop_has_nothing_by_that_name'], $this->reasonsOf($work));
        $this->doIt($work);

        $exported = collect($this->exported('admin'))->where('variant', '')->keyBy('code');
        $this->assertSame(['Dry|Oily', 'At night'], [$exported['CODE1']['fact: Skin type'], $exported['CODE1']['fact: How to use (en)']]);
        $this->assertSame('Oily', $exported['NEW-1']['fact: Skin type']);
        $this->assertSame(0, $this->look($exported->values()->all(), ReadingOfASheet::BOTH)->total);

        $this->doIt($this->look([['code' => 'CODE1', 'fact: How to use (en)' => 'In the morning']], ReadingOfASheet::CHANGE));
        $exported = collect($this->exported('admin'))->where('variant', '')->keyBy('code');
        $this->assertSame(['Dry|Oily', 'In the morning'], [$exported['CODE1']['fact: Skin type'], $exported['CODE1']['fact: How to use (en)']], 'a cell that was not brought took away what stood');
    }

    private function asAdmin(): void
    {
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'name' => 'Layan', 'admin_role_id' => 1, 'status' => 1]), 'admin');
    }

    /** @param list<array<string, mixed>> $rows */
    private function look(array $rows, string $mode, string $panel = 'admin'): ProductWork
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet') . '.xlsx';
        (new FastExcel(collect($rows)->map(static fn (array $row): array => array_replace($rows[0], $row))))->export($path);
        $answer = $this->post("/$panel/products/bulk-import", ['products_file' => new UploadedFile($path, 'mine.xlsx', null, null, true), SheetOfProducts::DOES => $mode]);
        $work = ProductWork::latest('id')->firstOrFail();
        $answer->assertRedirect(route($panel . '.products.sheet.show', $work));

        return $work;
    }

    private function doIt(ProductWork $work, string $panel = 'admin'): void
    {
        $this->post(route($panel . '.products.sheet.begin', $work))->assertRedirect();
        $this->postJson(route($panel . '.products.sheet.go-on', $work))->assertOk()->assertJson(['isOpen' => false]);
    }

    /** @return list<array<string, mixed>> */
    private function exported(string $panel): array
    {
        return $this->rowsOf($this->get(route($panel . '.products.sheet.export'))->assertOk());
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(TestResponse $answer): array
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet') . '.xlsx';
        copy($answer->baseResponse->getFile()->getPathname(), $path);

        return (new FastExcel())->import($path)->all();
    }

    /** @return list<string> */
    private function reasonsOf(ProductWork $work): array
    {
        return $work->lines()->where('state', ProductWorkLine::REFUSED)->orderBy('line')->pluck('reason')->all();
    }

    private function of(int $id, string $column): float|int|string
    {
        $value = DB::table('products')->where('id', $id)->value($column);

        return $column === 'unit_price' ? (float) $value : $value;
    }
}
