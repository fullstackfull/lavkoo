<?php

namespace Tests\Feature\Catalog;

use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\Admin\Promotion\ClearanceSaleController as AdminClearanceSaleController;
use App\Http\Requests\ProductEditImageRequest;
use App\Http\Requests\ProductUpdateRequest;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Services\ProductBarcodeSheetService;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Eleven actions of the admin catalogue were handed a row id and never asked whether a row of that id exists.
 *
 * The vendor panel asks in each of them, because there the question is also whose product it is. The admin panel may touch any product, so
 * the question was left out altogether -- and what the actions did instead was one of two things, both measured before this was written:
 *
 *  - a TypeError, answered to the operator as HTTP 500, wherever the row went on to a service that declares `object $product`:
 *    `ProductService::getUpdateProductData`, `getProcessedUpdateAdditionalImages` and `deletePreviewFile` all do;
 *  - or a view rendered with `null`, which is the same 500 one frame later: `barcode.blade.php` reads `$product->scan_code` outside the only
 *    `isset()` it has, and `partials/_update-stock.blade.php` reads `$product['added_by']` on its first line;
 *  - or, worst, a success: `deleteRestock` deleted by id with no lookup and reported `product_restock_removed_successfully` whatever the id
 *    was, `deleteClearanceProduct` reported a removal the same way, `updateProductStatus` reported a status change after updating no row,
 *    and `addClearanceProduct` added the ids it found and said nothing about the ones it did not.
 *
 * `getRequestRestockListView` is the twelfth and a different shape: it wrapped `Carbon::createFromFormat` in a `try` and showed the
 * operator `$exception->getMessage()`, so a range with no ` - ` in it answered with the library's own words ("Undefined array key 1"). The
 * vendor panel checks the shape of the range and names it. That check is now on both sides, and the catch no longer quotes the library.
 *
 * Every test here asserts the refusal AND, where the action writes, that the write did not happen; the last two assert that a row which IS
 * there is still served, so that none of this is a blanket refusal.
 */
class AnAdminProductActionAnswersAProductThatIsNotThereTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const NO_SUCH_ID = 7707;

    private const RESTOCK_ID = 11;

    private const CLEARED_PRODUCT = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
        DB::table('restock_products')->insert(['id' => self::RESTOCK_ID, 'product_id' => self::CLEARED_PRODUCT]);
        DB::table('stock_clearance_products')->insert(['id' => 1, 'product_id' => self::CLEARED_PRODUCT, 'is_active' => 1, 'added_by' => 'admin']);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function toasts(): array
    {
        return array_map(
            static fn (array $message): array => ['type' => $message['type'], 'message' => $message['message']],
            session('laravel-toaster-magic::messages', []),
        );
    }

    private function refusal(): string
    {
        return translate('product_not_found') . '!';
    }

    private function admin(): AdminProductController
    {
        return app(AdminProductController::class);
    }

    private function clearance(): AdminClearanceSaleController
    {
        return app(AdminClearanceSaleController::class);
    }

    /**
     * `ProductUpdateRequest` takes its repository in the constructor, so `Request::create` cannot build one; and resolving it through the
     * container fires Laravel's own form-request validation before the action is ever called. It is built by hand and filled instead.
     */
    private function formRequest(string $class, array $parameters): object
    {
        $instance = $class === ProductUpdateRequest::class ? new ProductUpdateRequest(app(ProductRepositoryInterface::class)) : new $class();
        $request = $class::createFrom(Request::create('/admin/products', 'POST', $parameters), $instance);
        $request->setContainer(app());

        return $request;
    }

    public function test_an_update_of_a_product_that_is_not_there_is_refused_not_crashed(): void
    {
        $response = $this->admin()->update(
            $this->formRequest(ProductUpdateRequest::class, []),
            app(ProductService::class),
            self::NO_SUCH_ID,
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
    }

    public function test_an_image_update_of_a_product_that_is_not_there_is_refused_not_crashed(): void
    {
        $response = $this->admin()->updateProductImages(
            $this->formRequest(ProductEditImageRequest::class, []),
            app(ProductService::class),
            self::NO_SUCH_ID,
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
    }

    public function test_a_preview_file_delete_of_a_product_that_is_not_there_is_refused_not_crashed(): void
    {
        $response = $this->admin()->deletePreviewFile(
            Request::create('/admin/products/delete-preview-file', 'POST', ['product_id' => self::NO_SUCH_ID]),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['status' => 0, 'message' => translate('product_not_found')], $response->getData(true));
    }

    public function test_the_variation_panel_of_a_product_that_is_not_there_is_refused_not_rendered(): void
    {
        $response = $this->admin()->getVariations(
            Request::create('/admin/products/variations', 'POST', ['id' => self::NO_SUCH_ID]),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['status' => 0, 'message' => translate('product_not_found')], $response->getData(true));
    }

    public function test_the_barcode_sheet_of_a_product_that_is_not_there_is_refused_not_rendered(): void
    {
        $response = $this->admin()->getBarcodeView(
            Request::create('/admin/products/barcode', 'GET'),
            self::NO_SUCH_ID,
            app(ProductBarcodeSheetService::class),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
    }

    public function test_a_restock_row_that_is_not_there_is_not_reported_as_removed(): void
    {
        $this->admin()->deleteRestock(self::NO_SUCH_ID);

        $this->assertSame([['type' => 'error', 'message' => translate('product_restock_removed_failed')]], $this->toasts());
        $this->assertSame(1, DB::table('restock_products')->count(), 'nothing was there to delete, so nothing may be deleted');
    }

    public function test_a_restock_row_that_is_there_is_still_removed(): void
    {
        $this->admin()->deleteRestock(self::RESTOCK_ID);

        $this->assertSame([['type' => 'success', 'message' => translate('product_restock_removed_successfully')]], $this->toasts());
        $this->assertSame(0, DB::table('restock_products')->count());
    }

    public function test_a_restock_date_range_of_the_wrong_shape_is_named_not_quoted_from_the_library(): void
    {
        $response = $this->admin()->getRequestRestockListView(
            Request::create('/admin/products/restock-requests', 'GET', ['restock_date' => '01 Jan 2026']),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => translate('Invalid_date_range_format')]], $this->toasts());
    }

    public function test_a_clearance_discount_for_a_product_that_is_not_there_is_refused(): void
    {
        $response = $this->clearance()->updateDiscountAmount(
            Request::create('/admin/clearance-sale/discount', 'POST', ['product_id' => self::NO_SUCH_ID, 'discount_amount' => 5]),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(translate('product_not_found'), $response->getData(true)['message']);
    }

    public function test_a_clearance_status_change_for_a_product_that_is_not_there_is_refused(): void
    {
        $response = $this->clearance()->updateProductStatus(
            Request::create('/admin/clearance-sale/status', 'POST', ['product_id' => self::NO_SUCH_ID, 'status' => 1]),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(translate('product_not_found'), $response->getData(true)['message']);
    }

    public function test_a_clearance_add_that_names_an_absent_product_is_refused_whole(): void
    {
        $response = $this->clearance()->addClearanceProduct(
            Request::create('/admin/clearance-sale/add', 'POST', ['productIds' => [self::CLEARED_PRODUCT, self::NO_SUCH_ID]]),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(translate('product_not_found'), $response->getData(true)['message']);
    }

    public function test_a_clearance_row_that_is_not_there_is_not_reported_as_removed(): void
    {
        $this->clearance()->deleteClearanceProduct(self::NO_SUCH_ID);

        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
        $this->assertSame(1, DB::table('stock_clearance_products')->count());
    }

    public function test_a_clearance_row_that_is_there_is_still_removed(): void
    {
        $this->clearance()->deleteClearanceProduct(self::CLEARED_PRODUCT);

        $this->assertSame([['type' => 'success', 'message' => translate('stock_clearance_product_removed_successfully')]], $this->toasts());
        $this->assertSame(0, DB::table('stock_clearance_products')->count());
    }

    public function test_a_stock_change_for_a_product_that_is_not_there_is_refused_not_crashed(): void
    {
        $before = DB::table('products')->orderBy('id')->pluck('current_stock', 'id')->all();

        $response = $this->admin()->updateQuantity(
            Request::create('/admin/products/update-quantity', 'POST', ['product_id' => self::NO_SUCH_ID, 'current_stock' => 99]),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'error', 'message' => $this->refusal()]], $this->toasts());
        $this->assertSame($before, DB::table('products')->orderBy('id')->pluck('current_stock', 'id')->all(), 'no row was named, so no stock may move');
    }

    public function test_a_stock_change_for_a_product_that_is_there_is_still_written(): void
    {
        $response = $this->admin()->updateQuantity(
            Request::create('/admin/products/update-quantity', 'POST', ['product_id' => self::CLEARED_PRODUCT, 'current_stock' => 99]),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'success', 'message' => translate('product_quantity_updated_successfully')]], $this->toasts());
        $this->assertSame(99, (int) DB::table('products')->where('id', self::CLEARED_PRODUCT)->value('current_stock'));
    }

    public function test_a_negative_stock_is_still_the_answer_the_screen_gives_before_any_lookup(): void
    {
        $response = $this->admin()->updateQuantity(
            Request::create('/admin/products/update-quantity', 'POST', ['product_id' => self::NO_SUCH_ID, 'current_stock' => -1]),
        );

        $this->assertTrue($response->isRedirect());
        $this->assertSame([['type' => 'warning', 'message' => translate('product_quantity_can_not_be_less_than_0_')]], $this->toasts());
    }

    /**
     * The fix is the caller's, not the helper's: a product that is not there is a mistake of whoever called, and the type is what caught it.
     *
     * Were these two parameters widened to `object|array|null` instead, every one of the six callers would go back to running the helper
     * over nothing -- silently this time, which is how the stock screen's own bug would have been hidden rather than found.
     */
    public function test_the_restock_helper_still_refuses_a_product_that_is_not_there_by_its_type(): void
    {
        $parameters = (new \ReflectionMethod(\App\Traits\ProductTrait::class, 'updateRestockRequestListAndNotify'))->getParameters();

        $this->assertSame(['product', 'updatedProduct'], array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), $parameters));

        foreach ($parameters as $parameter) {
            $this->assertFalse($parameter->getType()->allowsNull(), $parameter->getName() . ' must not accept null: the caller checks, not the helper');
        }
    }
}
