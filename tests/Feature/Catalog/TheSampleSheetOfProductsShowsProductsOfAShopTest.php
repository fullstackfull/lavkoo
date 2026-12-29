<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\ProductSheet;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\SystemTaxSetupsTable;
use Tests\Support\TaxesTable;
use Tests\TestCase;
use ZipArchive;

/** The sheet a seller is handed as an example held "Demo Product 22", "hhhhh", a stranger's film and the name of the script's maker. */
final class TheSampleSheetOfProductsShowsProductsOfAShopTest extends TestCase
{
    use BuildsStaffScopeWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        SystemTaxSetupsTable::createOnceAndWiden();
        TaxesTable::createOnceAndWiden();
        DB::table('shops')->insert(['id' => 1, 'author_type' => 'admin', 'name' => 'In-house']);
        $this->primeTaxSystemCache();
    }

    public function test_the_sheet_comes_in_as_it_is_handed_out(): void
    {
        $brought = $this->bringIn(sheet: 'product_bulk_format.xlsx');

        $this->assertTrue($brought['status'], (string) $brought['message']);
        $this->assertCount(2, $brought['products']);

        foreach ($brought['products'] as $product) {
            $this->assertMatchesRegularExpression('/^\p{Arabic}.*مل$/u', $product['name']);
            $this->assertMatchesRegularExpression('/^\p{Arabic}{3,} .{20,}\.$/u', $product['details'], 'a sentence that tells of the product');
            $this->assertSame('', $product['video_url']);
            $this->assertSame([1, 55, 10, 'percent', 100, 'pc'], [
                (int) $product['minimum_order_qty'], (int) $product['unit_price'], (int) $product['discount'], $product['discount_type'], (int) $product['current_stock'], $product['unit'],
            ]);
        }
        $this->assertCount(2, array_unique(array_column($brought['products'], 'name')));
        $this->assertCount(2, array_unique(array_column($brought['products'], 'details')));
    }

    /** @return array<string, array{string}> */
    public static function sheets(): array
    {
        return ['with examples' => ['product_bulk_format.xlsx'], 'empty' => ['product_bulk_format_without_data.xlsx']];
    }

    #[DataProvider('sheets')]
    public function test_the_file_names_no_stranger_and_keeps_its_shape(string $file): void
    {
        $path = public_path('assets/' . $file);
        $archive = new ZipArchive();
        $this->assertTrue($archive->open($path));
        $parts = '';
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $parts .= $archive->getFromIndex($index);
        }
        $archive->close();
        $this->assertDoesNotMatchRegularExpression('/6amtech|youtube\.com|C:\\\\Users/i', $parts);

        $book = IOFactory::load($path);
        $this->assertSame(['', ''], [$book->getProperties()->getLastModifiedBy(), $book->getProperties()->getTitle()]);
        $this->assertSame(['Sheet1'], $book->getSheetNames());
        $this->assertSame(['Q', 10], [$book->getActiveSheet()->getHighestDataColumn(), $book->getActiveSheet()->getHighestRow()]);
        $this->assertSame(array_keys(ProductSheet::COLUMNS), $book->getActiveSheet()->rangeToArray('A1:Q1')[0]);
    }

    /** @return array<string, mixed> */
    private function bringIn(string $sheet): array
    {
        $request = Request::create('/admin/products/bulk-import', 'POST', files: ['products_file' => new UploadedFile(public_path('assets/' . $sheet), $sheet, null, null, true)]);
        $this->app->instance('request', $request);

        return app(ProductService::class)->getImportBulkProductData(request: $request, addedBy: 'admin', shopId: 1);
    }
}
