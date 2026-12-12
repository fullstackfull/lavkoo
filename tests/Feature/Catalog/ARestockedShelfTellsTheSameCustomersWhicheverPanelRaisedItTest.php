<?php

namespace Tests\Feature\Catalog;

use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Http\Controllers\Admin\Product\ProductController as AdminProductController;
use App\Http\Controllers\RestAPI\v3\seller\ProductController as SellerApiProductController;
use App\Http\Controllers\Vendor\Product\ProductController as VendorProductController;
use App\Http\Requests\ProductUpdateRequest;
use App\Services\ProductService;
use App\Services\StockClearanceProductService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Saving a product has two consequences besides the save: the customers waiting for a sold-out variant are told it is back, and a
 * clearance row whose discount is now larger than the product's cheapest price is switched off. Both are decided from the SAVED rows.
 *
 * The vendor panel asked a question of its own before letting either happen -- `if ($request['current_stock'] > 0)` around both calls
 * in `Vendor\Product\ProductController::update()`, present since the first commit (`34dce658`). The box that figure comes from carries
 * the total the product HAD: `value={{ $product['current_stock'] }}` in `{admin,vendor}-views/product/update/_pricing-others.blade.php`,
 * and for a product with variants `ProductService::getUpdateProductData()` writes the SUM of the posted variant quantities instead
 * (`$stockCount = isset($combinations[0]) && count($combinations[0]) > 0 ? $this->getTotalQuantity(...) : (integer) $request['current_stock']`,
 * lines 612 and 706). So a vendor who raises a variant from 0 to 50 on a sold-out product posts a 0 in that box, and the guard shut.
 *
 * Measured on one sold-out variant product, one posted form (`current_stock` 0, `qty_S` 50), with one customer waiting on variant `S`
 * and one active clearance row whose flat discount of 20 is above the product's cheapest price of 10:
 *
 *     panel                       saved current_stock   restock rows left   clearance row active
 *     admin   update()                   50                    0                    0
 *     vendor  update()  (before)         50                    1                    1
 *     vendor  update()  (after)          50                    0                    0
 *
 * The seller API's own `updateProduct` (`RestAPI/v3/seller/ProductController.php:1454-1455`) never had the guard, so the same seller
 * editing the same product from the app was already told both things. The vendor panel was the one surface of three that was not.
 *
 * The clearance half was also the same twenty lines three times: `updateStockClearanceProduct($product)` was declared in all three
 * controllers and the three were byte-identical (md5 `779832d0d3de6561587e8a42a9522294` over each method body). It now lives once, on
 * `StockClearanceProductService`, which already owns what a clearance discount may be.
 */
class ARestockedShelfTellsTheSameCustomersWhicheverPanelRaisedItTest extends TestCase
{
    use BuildsProductCatalog;
    use RestoresLanguageFiles;

    private const PRODUCT = 1;

    private const SELLER = 5;

    private const SHOP = 3;

    private const WAITING_ROW = 11;

    private const CLEARANCE_ROW = 1;

    /** The product's own price, and its only variant's: the cheapest figure a shopper can reach is 10. */
    private const LOWEST_PRICE = 10;

    /** Above LOWEST_PRICE, so a flat discount of this size would sell the product for less than nothing. */
    private const DISCOUNT_LARGER_THAN_THE_PRICE = 20;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->seedCatalog();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_a_vendor_raising_a_variant_tells_the_customers_who_were_waiting_for_it(): void
    {
        $this->soldOutVariationProductOf(addedBy: 'seller');

        $this->vendorSaves($this->editRequest(postedStock: 0, variantQuantity: 50));

        $this->assertSame(0, $this->customersStillWaiting(), 'the variant is back, so nobody is still waiting to hear it');
        $this->assertSame(50, $this->savedStock(), 'the shelf is the sum of the variants the form posted');
    }

    public function test_the_admin_raising_the_same_variant_tells_them_too(): void
    {
        $this->soldOutVariationProductOf(addedBy: 'admin');

        $this->adminSaves($this->editRequest(postedStock: 0, variantQuantity: 50));

        $this->assertSame(0, $this->customersStillWaiting());
        $this->assertSame(50, $this->savedStock());
    }

    public function test_a_vendor_whose_product_is_now_cheaper_than_its_clearance_discount_switches_the_row_off(): void
    {
        $this->soldOutVariationProductOf(addedBy: 'seller');

        $this->vendorSaves($this->editRequest(postedStock: 0, variantQuantity: 50));

        $this->assertSame(0, $this->clearanceRowIsActive(), 'a flat discount of 20 on a price of 10 is a negative selling price');
    }

    public function test_the_admin_switches_the_same_clearance_row_off(): void
    {
        $this->soldOutVariationProductOf(addedBy: 'admin');

        $this->adminSaves($this->editRequest(postedStock: 0, variantQuantity: 50));

        $this->assertSame(0, $this->clearanceRowIsActive());
    }

    /**
     * The figure the box posts is not the figure the shelf becomes, which is the whole reason a guard on the posted one was wrong.
     */
    public function test_the_posted_box_and_the_saved_shelf_are_not_the_same_figure(): void
    {
        $this->soldOutVariationProductOf(addedBy: 'seller');
        $request = $this->editRequest(postedStock: 0, variantQuantity: 50);

        $this->vendorSaves($request);

        $this->assertSame(0, (int) $request['current_stock'], 'the form posted the total the product had');
        $this->assertSame(50, $this->savedStock(), 'the total it was given is the one the variants add up to');
    }

    /** A sale that really empties the shelf still tells nobody it is back, because the helper asks the rows, not the panel. */
    public function test_a_vendor_leaving_the_variant_at_nothing_tells_nobody_it_is_back(): void
    {
        $this->soldOutVariationProductOf(addedBy: 'seller');

        $this->vendorSaves($this->editRequest(postedStock: 0, variantQuantity: 0));

        $this->assertSame(1, $this->customersStillWaiting(), 'the variant is still sold out, so the waiting customer keeps waiting');
        $this->assertSame(0, $this->savedStock());
    }

    public function test_neither_panel_decides_the_consequences_of_a_save_from_the_figure_the_form_posted(): void
    {
        foreach ([VendorProductController::class, AdminProductController::class, SellerApiProductController::class] as $controller) {
            $source = $this->sourceOf($controller);

            $this->assertStringNotContainsString(
                "if (\$request['current_stock'] > 0) {",
                $source,
                $controller . ' gates what a save means on the box the form posted, which is not the shelf the save produced',
            );
            $this->assertStringContainsString(
                '$this->stockClearanceProductService->deactivateWhenTheDiscountNowExceedsTheLowestPrice(',
                $source,
                $controller . ' no longer reaches the one owner of the clearance question',
            );
        }
    }

    public function test_the_clearance_check_is_written_once_and_not_in_any_controller(): void
    {
        foreach ([VendorProductController::class, AdminProductController::class, SellerApiProductController::class] as $controller) {
            $this->assertStringNotContainsString(
                'function updateStockClearanceProduct(',
                $this->sourceOf($controller),
                $controller . ' still carries its own copy of the clearance check',
            );
        }

        $this->assertTrue(
            method_exists(StockClearanceProductService::class, 'deactivateWhenTheDiscountNowExceedsTheLowestPrice'),
            'the one owner of the clearance question is the service that already owns what a clearance discount may be',
        );
    }

    private function sourceOf(string $controller): string
    {
        return file_get_contents((new ReflectionClass($controller))->getFileName());
    }

    /**
     * A product that is sold out, has one variant `S` at nothing, one customer waiting for that variant, and an active clearance row
     * whose flat discount is larger than the cheapest price the product can be reached at.
     */
    private function soldOutVariationProductOf(string $addedBy): void
    {
        DB::table('products')->where('id', self::PRODUCT)->update([
            'added_by' => $addedBy,
            'user_id' => $addedBy === 'admin' ? null : self::SELLER,
            'current_stock' => 0,
            'product_type' => 'physical',
            'unit_price' => self::LOWEST_PRICE,
            'choice_options' => json_encode([['name' => 'choice_1', 'title' => 'Size', 'options' => ['S']]]),
            'attributes' => json_encode(['1']),
            'variation' => json_encode([['type' => 'S', 'price' => self::LOWEST_PRICE, 'sku' => 'SKU-S', 'qty' => 0]]),
        ]);
        DB::table('restock_products')->insert(['id' => self::WAITING_ROW, 'product_id' => self::PRODUCT, 'variant' => 'S']);
        DB::table('stock_clearance_setups')->insert([
            'id' => 1,
            'setup_by' => $addedBy === 'admin' ? 'admin' : 'vendor',
            'shop_id' => $addedBy === 'admin' ? 0 : self::SHOP,
            'discount_type' => 'product_wise',
            'is_active' => 1,
        ]);
        DB::table('stock_clearance_products')->insert([
            'id' => self::CLEARANCE_ROW,
            'product_id' => self::PRODUCT,
            'setup_id' => 1,
            'added_by' => $addedBy,
            'is_active' => 1,
            'discount_type' => 'flat',
            'discount_amount' => self::DISCOUNT_LARGER_THAN_THE_PRICE,
        ]);
    }

    private function vendorSaves(ProductUpdateRequest $request): void
    {
        DB::table('sellers')->insert(['id' => self::SELLER, 'status' => 'approved']);
        DB::table('shops')->insert(['id' => self::SHOP, 'seller_id' => self::SELLER, 'name' => 'The shop']);
        auth('seller')->loginUsingId(self::SELLER);

        app(VendorProductController::class)->update($request, app(ProductService::class), self::PRODUCT);
    }

    private function adminSaves(ProductUpdateRequest $request): void
    {
        app(AdminProductController::class)->update($request, app(ProductService::class), self::PRODUCT);
    }

    /** The product-edit form of either panel, with the stock box and the one variant's quantity as the caller states them. */
    private function editRequest(int $postedStock, int $variantQuantity): ProductUpdateRequest
    {
        $fields = [
            'name' => ['Serum'], 'lang' => ['en'], 'description' => ['A serum'], 'code' => 'SER12345',
            'category_id' => 1, 'product_type' => 'physical', 'unit' => 'pc', 'unit_price' => self::LOWEST_PRICE,
            'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'discount' => 0,
            'discount_type' => 'percent', 'minimum_order_qty' => 1, 'shipping_cost' => 0,
            'existing_thumbnail' => 'existing.webp', 'current_stock' => $postedStock,
            'choice_no' => [1], 'choice' => ['Size'], 'choice_options_1' => ['S'],
            'price_S' => self::LOWEST_PRICE, 'qty_S' => $variantQuantity, 'sku_S' => 'SKU-S',
        ];
        $base = Request::create('/products/update/' . self::PRODUCT, 'POST', $fields);
        $request = ProductUpdateRequest::createFrom($base, new ProductUpdateRequest(app(ProductRepositoryInterface::class)));
        $request->setContainer(app());

        return $request;
    }

    private function customersStillWaiting(): int
    {
        return DB::table('restock_products')->where('product_id', self::PRODUCT)->count();
    }

    private function savedStock(): int
    {
        return (int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock');
    }

    private function clearanceRowIsActive(): int
    {
        return (int) DB::table('stock_clearance_products')->where('id', self::CLEARANCE_ROW)->value('is_active');
    }
}
