<?php

namespace Tests\Feature\Concurrency;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\BatchMovement;
use App\Models\ProductBatch;
use App\Services\Marketplace\Batches\BatchesFollowTheStock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\Concurrency\ConcurrentRunner;

/** Six customers check out the last three units at once through the real order writer, in processes of their own, and the batches and the warehouses are left with what the product has. */
final class TheBatchesFollowACheckoutTest extends ApiAddressTestCase
{
    private const PRODUCT = 1;

    private const STOCK = 3;

    private const CUSTOMERS = 6;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
        foreach (['batch_movements', 'warehouse_stock', 'warehouses', 'product_batches'] as $table) {
            Schema::dropIfExists($table);
        }
        foreach (glob(database_path('installation-tables/2026_08_09_70000[678]_*.php')) as $file) {
            (require $file)->up();
        }
        (require database_path('migrations/2027_05_13_100100_let_the_batches_follow_the_stock.php'))->up();
    }

    protected function tearDown(): void
    {
        foreach (['batch_movements', 'warehouse_stock', 'warehouses', 'product_batches'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_the_last_units_leave_their_batches_once_and_come_back_when_the_orders_are_cancelled(): void
    {
        $workers = [];
        for ($number = 0; $number < self::CUSTOMERS; $number++) {
            $customer = $this->makeCustomer(overrides: ['email' => "checkout{$number}@example.test"]);
            $this->putOneProductInTheCart(callerId: $customer->id, stock: self::STOCK);
            $workers[] = ['customer' => $customer->id, 'address' => $this->makeLegacyAddress(customerId: $customer->id)->id];
        }
        $this->batch(number: 'late', expiry: now()->addYear(), units: 1);
        $this->batch(number: 'soon', expiry: now()->addMonth(), units: 2);
        DB::table('business_settings')->updateOrInsert(['type' => BatchesFollowTheStock::SWITCH], ['value' => '1']);
        cacheRemoveByType(type: 'business_settings');
        app(BatchesFollowTheStock::class)->bringTogetherWhatIsApart();

        $reports = ConcurrentRunner::run('checkout.generate_order', $workers);

        foreach ($reports as $report) {
            $this->assertTrue($report['ok'], ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
        $orders = array_merge(...array_column($reports, 'result'));
        $this->assertCount(self::STOCK, $orders);
        $this->assertHeld(late: 0, soon: 0);
        $this->assertSame(array_fill(0, self::STOCK, -1), BatchMovement::whereIn('order_id', $orders)->pluck('units')->all());

        if (!Schema::hasColumn('order_details', 'is_stock_decreased')) {
            Schema::table('order_details', static fn (Blueprint $table) => $table->boolean('is_stock_decreased')->default(1));
        }
        foreach ($orders as $order) {
            DB::table('orders')->where('id', $order)->update(['order_status' => 'canceled']);
            app(OrderRepositoryInterface::class)->updateStockOnOrderStatusChange(orderId: $order, status: 'canceled');
        }
        $this->assertHeld(late: 1, soon: 2);
    }

    private function batch(string $number, mixed $expiry, int $units): void
    {
        ProductBatch::create(['product_id' => self::PRODUCT, 'batch_number' => $number, 'expiry_date' => $expiry, 'quantity' => $units, 'initial_quantity' => $units, 'status' => ProductBatch::STATUS_ACTIVE]);
    }

    private function assertHeld(int $late, int $soon): void
    {
        $this->assertSame(['late' => $late, 'soon' => $soon], ProductBatch::orderBy('id')->pluck('quantity', 'batch_number')->all());
        $this->assertSame([$late + $soon, $late + $soon], [(int) DB::table('products')->where('id', self::PRODUCT)->value('current_stock'), (int) DB::table('warehouse_stock')->sum('quantity')]);
    }
}
