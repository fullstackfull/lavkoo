<?php

namespace Tests\Feature\Inventory;

use App\Events\ProductStockMoved;
use App\Exceptions\InsufficientStockException;
use App\Models\BatchMovement;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use App\Services\Marketplace\Batches\StockCause;
use App\Services\Marketplace\BatchService;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\WarehouseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Pos\PosTillTestCase;

/** Switched on, the batches and the warehouses hold what the product holds after everything that can move it. Off, a sale changes neither. */
final class TheBatchesFollowTheStockTest extends PosTillTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['product_batches', 'warehouses', 'warehouse_stock'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (glob(database_path('installation-tables/2026_08_09_70000[678]_*.php')) as $file) {
            (require $file)->up();
        }
        (require database_path('migrations/2027_05_13_100100_let_the_batches_follow_the_stock.php'))->up();
        $this->shelfProduct(id: 1, stock: 10, price: 40);
        $this->shelfProduct(id: 2, stock: 9, price: 40, variation: json_encode([['type' => 'S', 'price' => 40, 'sku' => 's', 'qty' => 2], ['type' => 'M', 'price' => 40, 'sku' => 'm', 'qty' => 7]]));
        Carbon::setTestNow('2027-05-13 10:00:00');
    }

    public function test_off_a_sale_changes_no_batch(): void
    {
        $batch = app(BatchService::class)->addBatch(productId: 1, batchNumber: 'A', expiryDate: '2027-09-01', qty: 4);
        $this->sell(product: 1, units: 3, order: 7);

        $this->assertSame([4, 0], [$batch->fresh()->quantity, BatchMovement::count()]);
        app(InventoryService::class)->adjust(productId: 1, delta: -5, reason: 'loss');
        $this->assertSame([true, 2], array_values(array_intersect_key(app(BatchService::class)->writeOff($batch), ['ok' => 1, 'units' => 1])));
        $this->assertSame(0, (int) DB::table('products')->where('id', 1)->value('current_stock'));
    }

    public function test_a_sale_leaves_what_expires_first_and_comes_back_to_where_it_was(): void
    {
        $this->records(['late' => ['2028-01-01', 4], 'soon' => ['2027-06-01', 3]]);
        $this->switchOn();
        $this->assertSame(['late' => 4, 'soon' => 3, '' => 3], $this->batchesOf(1));

        $this->sell(product: 1, units: 5, order: 7);
        $this->assertSame(['late' => 2, 'soon' => 0, '' => 3], $this->batchesOf(1));
        $this->assertTogether();

        $this->comesBack(product: 1, units: 2, order: 7);
        $this->assertSame(['late' => 2, 'soon' => 2, '' => 3], $this->batchesOf(1));
        $this->comesBack(product: 1, units: 3, order: 7);
        $this->assertSame(['late' => 4, 'soon' => 3, '' => 3], $this->batchesOf(1));
        $this->assertTogether();
    }

    public function test_each_kind_has_its_own_batches_and_one_that_names_none_stands_for_the_kind_that_misses(): void
    {
        $this->records(['old' => ['2027-06-01', 4]], product: 2);
        $this->switchOn();
        $this->sell(product: 2, units: 2, order: 8, variant: 'S');
        $this->sell(product: 2, units: 1, order: 8, variant: 'M');
        $this->assertTogether();

        $this->receives(product: 2, units: 5, variant: 'S', batch: ['number' => 'new', 'expiry' => '2028-02-01']);
        $this->assertSame(['S', 5, 5], array_values(ProductBatch::firstWhere('batch_number', 'new')->only(['variant', 'quantity', 'initial_quantity'])));
        $this->sell(product: 2, units: 5, order: 9, variant: 'S');
        $this->assertSame(0, ProductBatch::firstWhere('batch_number', 'new')->quantity);
        $this->assertTogether();
    }

    public function test_expired_units_are_not_sold_and_leave_the_shelf_by_themselves(): void
    {
        $this->records(['gone' => ['2027-05-12', 6]]);
        $this->switchOn();
        $this->sell(product: 1, units: 3, order: 7);
        $this->assertSame(['gone' => 6, '' => 1], $this->batchesOf(1));

        try {
            $this->sell(product: 1, units: 2, order: 8);
            $this->fail('two units were sold and only one of them has not expired');
        } catch (InsufficientStockException) {
            $this->assertSame(7, (int) DB::table('products')->where('id', 1)->value('current_stock'));
        }

        app(BatchService::class)->takeOffWhatMayNotBeSold();
        $this->assertSame([1, 'expiry'], [(int) DB::table('products')->where('id', 1)->value('current_stock'), DB::table('stock_movements')->latest('id')->value('reason')]);
        $this->assertTogether();
    }

    public function test_a_batch_that_is_called_back_leaves_the_stock_and_what_its_customers_bring_back_is_not_sold_again(): void
    {
        $this->records(['bad' => ['2027-08-01', 6]]);
        $this->switchOn();
        $this->sell(product: 1, units: 2, order: 7);
        $batch = ProductBatch::firstWhere('batch_number', 'bad');
        $this->assertTrue(app(BatchService::class)->callBack(batch: $batch, isCalledBack: true)['ok']);
        $this->assertSame([4, 0], [(int) DB::table('products')->where('id', 1)->value('current_stock'), $batch->fresh()->quantity]);

        $this->comesBack(product: 1, units: 2, order: 7);
        app(BatchService::class)->takeOffWhatMayNotBeSold();
        $this->assertSame(4, (int) DB::table('products')->where('id', 1)->value('current_stock'));

        $this->assertTrue(app(BatchService::class)->callBack(batch: $batch, isCalledBack: false)['ok']);
        $this->assertSame([10, 6, ProductBatch::STATUS_ACTIVE], [(int) DB::table('products')->where('id', 1)->value('current_stock'), $batch->fresh()->quantity, $batch->fresh()->status]);
        $this->assertTogether();
    }

    public function test_the_warehouses_hold_what_the_batches_in_them_hold(): void
    {
        [$main, $other] = [$this->warehouse('Main', true), $this->warehouse('Other')];
        app(WarehouseService::class)->place($other, 1, 4);
        $this->records(['soon' => ['2027-06-01', 3]]);
        $this->switchOn();
        $this->assertSame([$main => 6, $other => 4], $this->warehousesOf(1));

        $this->assertTrue(app(WarehouseService::class)->transfer($other, $main, 1, 2)['ok']);
        $this->assertFalse(app(WarehouseService::class)->transfer($other, $main, 1, 9)['ok']);
        $this->assertSame([$main => 8, $other => 2], $this->warehousesOf(1));
        $this->sell(product: 1, units: 9, order: 7);
        $this->assertTogether();

        $named = app(BatchService::class)->nameUnits(productId: 1, units: 5, said: StockCause::receipt(batch: ['number' => 'x']));
        $this->assertSame('that_many_units_do_not_stand_without_a_batch', $named['reason']);
    }

    public function test_a_count_typed_over_the_stock_and_a_change_nobody_explained_are_followed(): void
    {
        $this->records(['soon' => ['2027-06-01', 3]]);
        $this->switchOn();
        Product::find(1)->update(['current_stock' => 2]);
        $this->assertTogether();
        DB::table('products')->where('id', 1)->update(['current_stock' => 30]);
        $this->assertSame([1], app(BatchesFollowTheStock::class)->apart(most: 9));
        $this->artisan('seller:run-stuck-bulk-jobs');
        $this->assertTogether();
    }

    /** @param array<string, array{0: string, 1: int}> $batches */
    private function records(array $batches, int $product = 1): void
    {
        foreach ($batches as $number => [$expiry, $units]) {
            app(BatchService::class)->addBatch(productId: $product, batchNumber: $number, expiryDate: $expiry, qty: $units);
        }
    }

    private function switchOn(): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => BatchesFollowTheStock::SWITCH], ['value' => '1']);
        cacheRemoveByType(type: 'business_settings');
        $this->assertGreaterThan(0, app(BatchesFollowTheStock::class)->bringTogetherWhatIsApart());
        $this->assertTogether();
    }

    private function sell(int $product, int $units, int $order, ?string $variant = null): void
    {
        DB::transaction(static fn () => app(InventoryService::class)->takeForSale(productId: $product, quantity: $units, variant: $variant, referenceType: 'pos_order', referenceId: $order));
    }

    private function comesBack(int $product, int $units, int $order): void
    {
        DB::transaction(static function () use ($product, $units, $order): void {
            $before = (int) DB::table('products')->where('id', $product)->value('current_stock');
            DB::table('products')->where('id', $product)->increment('current_stock', $units);
            ProductStockMoved::tell(productId: $product, before: $before, after: $before + $units, cause: StockCause::order(orderId: $order));
        });
    }

    private function receives(int $product, int $units, string $variant, array $batch): void
    {
        DB::transaction(static fn () => app(InventoryService::class)->shelve(locked: DB::table('products')->find($product), units: $units, variant: $variant, cause: StockCause::receipt(batch: $batch, variant: $variant)));
    }

    private function warehouse(string $name, bool $isDefault = false): int
    {
        return Warehouse::create(['name' => $name, 'is_default' => $isDefault, 'status' => Warehouse::STATUS_ACTIVE])->id;
    }

    /** @return array<string, int> */
    private function batchesOf(int $product): array
    {
        return ProductBatch::where('product_id', $product)->orderBy('id')->get()->mapWithKeys(static fn (ProductBatch $batch): array => [(string) $batch->batch_number => $batch->quantity])->all();
    }

    private function warehousesOf(int $product): array
    {
        return DB::table('warehouse_stock')->where('product_id', $product)->orderBy('warehouse_id')->pluck('quantity', 'warehouse_id')->map(intval(...))->all();
    }

    private function assertTogether(): void
    {
        foreach (DB::table('products')->get() as $product) {
            $held = [
                (int) ProductBatch::where('product_id', $product->id)->sum('quantity'),
                (int) DB::table('warehouse_stock')->where('product_id', $product->id)->sum('quantity'),
            ];
            $this->assertSame(array_fill(0, 2, (int) $product->current_stock), $held, "product {$product->id}");
        }
    }
}
