<?php

namespace Tests\Feature\Security;

use App\Contracts\Repositories\RestockProductRepositoryInterface;
use App\Models\Currency;
use App\Models\Product;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Rap2hpoutre\FastExcel\FastExcel;

/**
 * The two pages of a shop that are one thought -- what is nearly empty, and who asked for it again -- and what it is told of a sheet of products
 * that cannot be taken. Each of them counts and names what is the shop's own and nothing of anybody else's.
 */
class WhatRunsOutInAShopAndWhoWaitsForItTest extends VendorPanelTestCase
{
    private const EMPTY_AND_WANTED = 41;

    private const EMPTY_AND_SOLD_BEFORE = 42;

    private const NEARLY_EMPTY = 43;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('restock_products', static function (Blueprint $table): void {
            $table->id();
            $table->integer('product_id');
            $table->string('variant')->nullable();
            $table->timestamps();
        });
        Schema::create('restock_product_customers', static function (Blueprint $table): void {
            $table->id();
            $table->integer('restock_product_id');
            $table->integer('customer_id')->nullable();
            $table->string('variant')->nullable();
            $table->timestamps();
        });

        $this->withSession(['system_default_currency_info' => (new Currency())->forceFill(['code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]), 'currency_code' => 'SAR', 'currency_symbol' => 'SAR', 'currency_exchange_rate' => 1, 'usd' => 1]);

        DB::table('sellers')->update(['stock_limit' => 5]);
        foreach ([self::EMPTY_AND_WANTED => 0, self::EMPTY_AND_SOLD_BEFORE => 0, self::NEARLY_EMPTY => 2] as $product => $left) {
            $this->insertProduct(id: $product, userId: self::SELLER, addedBy: 'seller', name: "Product {$product}", overrides: ['current_stock' => $left, 'product_type' => 'physical']);
        }
        $this->insertProduct(id: 44, userId: self::OTHER_SELLER, addedBy: 'seller', name: 'Empty at another shop', overrides: ['current_stock' => 0, 'product_type' => 'physical']);
    }

    private function askFor(int $product, int $customers): void
    {
        $asked = DB::table('restock_products')->insertGetId(['product_id' => $product, 'created_at' => now(), 'updated_at' => now()]);
        foreach (range(1, $customers) as $customer) {
            DB::table('restock_product_customers')->insert(['restock_product_id' => $asked, 'customer_id' => $customer]);
        }
    }

    public function test_the_emptiest_stand_first_with_the_number_of_those_who_wait_for_them(): void
    {
        $this->askFor(product: self::EMPTY_AND_WANTED, customers: 3);
        $this->askFor(product: 44, customers: 2);

        $page = $this->signInAs(self::SELLER)->get('/vendor/products/stock-limit-list')->assertOk();

        $this->assertSame([0, 0, 2], $page->viewData('products')->pluck('current_stock')->all());
        $this->assertSame(['gone' => 2, 'low' => 1], $page->viewData('counts'));
        $this->assertSame([self::EMPTY_AND_WANTED => 3], $page->viewData('waiting'));
        $this->assertSame(1, $page->viewData('askedAgain'), 'what is asked of another shop is not counted here');
    }

    public function test_the_rack_can_be_narrowed_to_what_is_gone_and_to_what_is_low(): void
    {
        $this->signInAs(self::SELLER);

        $this->assertEqualsCanonicalizing([self::EMPTY_AND_WANTED, self::EMPTY_AND_SOLD_BEFORE], $this->get('/vendor/products/stock-limit-list?level=gone')->viewData('products')->pluck('id')->all());
        $this->assertSame([self::NEARLY_EMPTY], $this->get('/vendor/products/stock-limit-list?level=low')->viewData('products')->pluck('id')->all());
        $this->assertCount(3, $this->get('/vendor/products/stock-limit-list?level=anything')->viewData('products'));
    }

    public function test_the_requests_can_be_read_with_the_most_waited_for_first(): void
    {
        $this->askFor(product: self::EMPTY_AND_WANTED, customers: 4);
        $this->askFor(product: self::NEARLY_EMPTY, customers: 1);
        DB::table('restock_products')->where('product_id', self::EMPTY_AND_WANTED)->update(['updated_at' => now()->subDay()]);
        $this->signInAs(self::SELLER);
        $order = fn (string $address): array => $this->get($address)->assertOk()->viewData('restockProducts')->pluck('product_id')->all();

        $this->assertSame([self::NEARLY_EMPTY, self::EMPTY_AND_WANTED], $order('/vendor/products/request-restock-list'));
        $this->assertSame([self::EMPTY_AND_WANTED, self::NEARLY_EMPTY], $order('/vendor/products/request-restock-list?sort=waiting'));
    }

    public function test_a_sheet_that_cannot_be_taken_comes_back_with_every_line_that_is_wrong(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shop-import') . '.xlsx';
        (new FastExcel(collect([['name' => 'Rose cream', 'unit' => ''], ['name' => '', 'unit' => 'pc']])))->export($path);
        $products = DB::table('products')->count();

        $answer = $this->signInAs(self::SELLER)->from('/vendor/products/bulk-import')
            ->post('/vendor/products/bulk-import', ['products_file' => new UploadedFile($path, 'products.xlsx', null, null, true)]);
        unlink($path);

        $answer->assertRedirect('/vendor/products/bulk-import');
        $this->assertEqualsCanonicalizing([1, 2, 3], array_values(array_unique(array_column(session('sheetRefusal')['faults'], 'line'))), 'the heading misses columns, and both rows leave one empty');
        $this->assertSame($products, DB::table('products')->count(), 'nothing of a refused sheet is taken');
    }

    public function test_the_window_of_one_product_marks_only_what_was_asked_of_that_product(): void
    {
        $this->askFor(product: self::EMPTY_AND_WANTED, customers: 1);
        DB::table('restock_products')->update(['variant' => '50ml']);
        $askedOf = static fn (int $product): array => app(RestockProductRepositoryInterface::class)->getListWhereBetween(filters: ['product_id' => $product])->pluck('variant')->all();

        $this->assertSame(['50ml'], $askedOf(self::EMPTY_AND_WANTED));
        $this->assertSame([], $askedOf(self::NEARLY_EMPTY));
    }

    public function test_the_number_on_a_label_is_the_one_the_supplier_printed_where_there_is_one(): void
    {
        DB::table('products')->where('id', self::OWN_PRODUCT)->update(['barcode' => '6281000000017']);
        $scanned = static fn (int $product): string => Product::findOrFail($product)->scan_code;

        $this->assertSame('6281000000017', $scanned(self::OWN_PRODUCT));
        $this->assertSame('CODE' . self::NEARLY_EMPTY, $scanned(self::NEARLY_EMPTY));
        foreach (['barcode', 'barcode-pdf'] as $sheet) {
            $this->assertStringContainsString('->scan_code', (string) file_get_contents(resource_path("views/vendor-views/product/{$sheet}.blade.php")));
        }
    }
}
