<?php

namespace Tests\Feature\Inventory;

use App\Http\Controllers\RestAPI\v3\seller\ProductController;
use App\Models\Product;
use App\Services\Marketplace\ShelfAsTheFormOpened;
use App\Services\Marketplace\ShelfCountedByHand;
use App\Services\ProductService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsCodeScopeCatalog;
use Tests\Support\CallsSellerProductApi;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A product page that was open while units were sold saves its words and prices, and the shelf stays what it became. */
final class AnOpenedPagePutsNoSoldStockBackTest extends TestCase
{
    use BuildsCodeScopeCatalog;
    use CallsSellerProductApi;
    use RestoresLanguageFiles;

    private const CODE = 'SHELF100';

    private int $id;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCodeScopeProducts();
        $this->buildCodeScopeRelationTables();
        $this->createSellerTables();
        Schema::dropIfExists('colors');
        Schema::create('colors', static function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
        });
        Cache::flush();
        $this->useTaxIncludedPrices();
        $this->v3AddAnswer(self::CODE, extra: ['unit_price' => 10, 'current_stock' => 10]);
        $this->id = (int) DB::table('products')->where('code', self::CODE)->value('id');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_page_that_did_not_change_the_stock_leaves_what_a_sale_made_of_it(): void
    {
        $opened = $this->opened();
        $this->sell(3);

        $this->assertNull($this->refusal(['current_stock' => 10] + $opened));
        $this->assertSame([], $this->save(['current_stock' => 10] + $opened));
        $this->assertSame(7, $this->product()->current_stock);
    }

    public function test_a_count_typed_over_a_figure_that_moved_is_refused_and_one_that_stands_is_taken(): void
    {
        $opened = $this->opened();
        $this->assertNull($this->refusal(['current_stock' => 15] + $opened));

        $this->sell(3);
        $this->assertSame(ShelfCountedByHand::MOVED_MEANWHILE, $this->refusal(['current_stock' => 15] + $opened));
        $this->assertSame(['' => 7], $this->save(['current_stock' => 15] + $opened));
        $this->assertSame(7, $this->product()->current_stock);

        $this->save(['current_stock' => 15] + $this->opened());
        $this->assertSame(15, $this->product()->current_stock);
    }

    public function test_each_variant_is_judged_alone_and_a_total_nobody_counted_is_kept(): void
    {
        $kinds = static fn (int $small, int $large): string => json_encode([['type' => 'S.1', 'price' => 5, 'sku' => 's', 'qty' => $small], ['type' => 'L', 'price' => 5, 'sku' => 'l', 'qty' => $large]]);
        DB::table('products')->where('id', $this->id)->update(['variation' => $kinds(4, 6), 'current_stock' => 60]);
        $opened = $this->opened();

        $this->save(['current_stock' => 10, 'variation' => $kinds(4, 6)] + $opened);
        $this->assertSame(60, $this->product()->current_stock);

        DB::table('products')->where('id', $this->id)->update(['variation' => $kinds(1, 6), 'current_stock' => 7]);
        $this->assertNull($this->refusal(['current_stock' => 10, 'qty_S_1' => 4, 'qty_L' => 9] + $opened));
        $this->save(['current_stock' => 13, 'variation' => $kinds(4, 9)] + $opened);

        $this->assertSame([1, 9], array_column(json_decode($this->product()->getRawOriginal('variation'), true), 'qty'));
        $this->assertSame(10, $this->product()->current_stock);
    }

    public function test_the_app_of_a_shop_is_judged_by_the_shelf_it_was_given_to_edit(): void
    {
        $this->openInTheApp();
        $this->sell(3);

        $this->assertSame(200, $this->saveInTheApp(['current_stock' => 10])->getStatusCode());
        $this->assertSame(7, $this->product()->current_stock);

        $this->assertSame(200, $this->saveInTheApp(['current_stock' => 12])->getStatusCode());
        $this->assertSame(12, $this->product()->current_stock);

        $this->sell(2);
        $answer = $this->saveInTheApp(['current_stock' => 20]);
        $this->assertSame(403, $answer->getStatusCode());
        $this->assertSame(['current_stock'], $this->refusals($answer));
    }

    public function test_an_edit_in_the_app_is_heard_by_what_listens_to_a_product_and_keeps_its_cost(): void
    {
        DB::table('products')->where('id', $this->id)->update(['purchase_price' => 4.5]);
        $heard = [];
        Event::listen('eloquent.updated: ' . Product::class, static function (Product $product) use (&$heard): void {
            $heard = array_keys($product->getChanges());
        });

        $this->assertSame(200, $this->saveInTheApp(['unit_price' => 12, 'current_stock' => 8])->getStatusCode());

        $this->assertContains('unit_price', $heard);
        $this->assertContains('current_stock', $heard);
        $this->assertSame(4.5, $this->product()->purchase_price);
    }

    public function test_the_panels_form_says_nothing_of_the_cost(): void
    {
        $request = Request::create('/admin/products/update/1', 'POST', [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'product_type' => 'physical', 'unit' => 'pc', 'unit_price' => 10,
            'discount' => 0, 'discount_type' => 'flat', 'shipping_cost' => 0, 'current_stock' => 3, 'minimum_order_qty' => 1, 'code' => self::CODE,
        ]);

        $this->assertArrayNotHasKey('purchase_price', app(ProductService::class)->getUpdateProductData(request: $request, product: $this->product(), updateBy: 'admin'));
    }

    /** @return array<string, string> */
    private function opened(): array
    {
        return [ShelfAsTheFormOpened::FIELD => ShelfAsTheFormOpened::of(product: $this->product())];
    }

    private function sell(int $units): void
    {
        DB::table('products')->where('id', $this->id)->decrement('current_stock', $units);
    }

    private function product(): Product
    {
        return Product::withoutGlobalScopes()->findOrFail($this->id);
    }

    /** @param array<string, mixed> $form */
    private function refusal(array $form): ?string
    {
        return app(ShelfCountedByHand::class)->refusalOfTheForm(product: $this->product(), form: new Request(['product_type' => 'physical'] + $form));
    }

    /**
     * @param array<string, mixed> $form
     *
     * @return array<string, int>
     */
    private function save(array $form): array
    {
        return app(ShelfCountedByHand::class)->saveTheForm(
            productId: $this->id,
            update: array_diff_key($form, [ShelfAsTheFormOpened::FIELD => true]),
            form: new Request($form),
            write: fn (array $columns): bool => $this->product()->update($columns),
        );
    }

    private function openInTheApp(): void
    {
        app(ProductController::class)->edit($this->sellerRequest("/api/v3/seller/products/edit/{$this->id}", []), $this->id);
    }

    /** @param array<string, mixed> $form */
    private function saveInTheApp(array $form): JsonResponse
    {
        return $this->v3UpdateAnswer($this->id, self::CODE, extra: $form + ['unit_price' => 10]);
    }
}
