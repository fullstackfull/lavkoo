<?php

namespace Tests\Feature\Inventory;

use App\Http\Controllers\Admin\Marketplace\InventoryAdjustmentController;
use App\Models\ProductBatch;
use App\Models\PurchaseOrderItem;
use App\Services\Marketplace\BatchService;
use App\Services\Marketplace\InventoryService;
use App\Services\Marketplace\PurchaseOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsPurchaseOrderWorld;
use Tests\TestCase;

/** Goods that are received, corrected or written off move the variant they are of and the total by the same units. */
final class UnitsThatComeInReachTheirKindTest extends TestCase
{
    use BuildsPurchaseOrderWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrderWorld();
        (require database_path('migrations/2027_04_03_100000_carry_three_decimals_on_purchase_orders.php'))->up();
    }

    public function test_received_units_go_to_the_variant_that_came(): void
    {
        $product = $this->shades(rose: 0, coral: 4);
        $line = $this->purchaseOrder(supplier: $this->supplier(), lines: [[$product, 50, 5]])->items->first();

        $this->assertSame(['ok' => false, 'reason' => InventoryService::WHICH_KIND], $this->receive($line, 50));
        $this->assertSame([[0, 4], 4, 0], [$this->kinds($product), $this->total($product), $line->fresh()->qty_received]);

        $this->assertTrue($this->receive($line, 30, 'Rose')['ok']);
        $this->assertTrue($this->receive($line, 20, 'Coral')['ok']);
        $this->assertSame([[30, 24], 54, 50], [$this->kinds($product), $this->total($product), $line->fresh()->qty_received]);
    }

    public function test_receiving_everything_leaves_only_the_lines_whose_variant_has_to_be_said(): void
    {
        $shades = $this->shades(rose: 1, coral: 1);
        $one = $this->platformProduct(['current_stock' => 2, 'variation' => [['type' => 'Rose', 'price' => 5, 'sku' => 'r', 'qty' => 2]]]);
        $plain = $this->platformProduct(['current_stock' => 3]);
        $order = $this->purchaseOrder(supplier: $this->supplier(), lines: [[$shades, 5, 5], [$one, 5, 5], [$plain, 5, 5]]);

        $this->assertSame(1, app(PurchaseOrderService::class)->receiveAll($order)['waiting']);
        $this->assertSame([2, [7], 7, 8], [$this->total($shades), $this->kinds($one), $this->total($one), $this->total($plain)]);
    }

    public function test_a_correction_and_a_batch_that_is_written_off_name_the_variant(): void
    {
        $product = $this->shades(rose: 5, coral: 5);
        $inventory = app(InventoryService::class);

        $this->assertSame(InventoryService::WHICH_KIND, $inventory->adjust(productId: $product, delta: 3, reason: 'count_correction')['reason']);
        $this->assertTrue($inventory->adjust(productId: $product, delta: 3, reason: 'count_correction', variant: 'Rose')['ok']);

        $batch = ProductBatch::create(['product_id' => $product, 'quantity' => 2, 'initial_quantity' => 2, 'status' => ProductBatch::STATUS_ACTIVE]);
        $this->assertSame(InventoryService::WHICH_KIND, app(BatchService::class)->writeOff($batch)['reason']);
        $this->assertSame(2, $batch->fresh()->quantity);
        $this->assertTrue(app(BatchService::class)->writeOff($batch, null, 'Coral')['ok']);

        $this->assertSame([[8, 3], 11], [$this->kinds($product), $this->total($product)]);
    }

    public function test_the_page_of_corrections_asks_again_with_the_product_on_it(): void
    {
        $product = $this->shades(rose: 5, coral: 5);
        $post = static fn (array $more) => app(InventoryAdjustmentController::class)->adjust(tap(Request::create('/', 'POST', [
            'product_id' => $product, 'direction' => 'increase', 'quantity' => 2, 'reason' => 'count_correction',
        ] + $more), static fn (Request $request) => $request->setLaravelSession(app('session.store'))));

        $this->assertStringContainsString('product_id=' . $product, $post([])->getTargetUrl());
        $post(['variant' => 'Coral']);
        $this->assertSame([[5, 7], 12], [$this->kinds($product), $this->total($product)]);
    }

    public function test_a_cost_of_three_decimals_is_kept_as_it_was_typed(): void
    {
        $order = $this->purchaseOrder(supplier: $this->supplier(), lines: [[$this->platformProduct(), 100, 1.375]], currency: 'KWD');

        $this->assertSame([1.375, 137.5], [$order->items->first()->unit_cost, (float) $order->total]);
        foreach (['purchase_orders' => ['subtotal', 'total'], 'purchase_order_items' => ['unit_cost', 'line_total']] as $table => $columns) {
            $types = array_column(Schema::getColumns($table), 'type', 'name');
            if (DB::connection()->getDriverName() !== 'sqlite') {
                $this->assertSame(['decimal(25,3)', 'decimal(25,3)'], array_map(static fn (string $column): string => $types[$column], $columns));
            }
        }
    }

    private function shades(int $rose, int $coral): int
    {
        return $this->platformProduct(['current_stock' => $rose + $coral, 'variation' => [['type' => 'Rose', 'price' => 5, 'sku' => 'r', 'qty' => $rose], ['type' => 'Coral', 'price' => 5, 'sku' => 'c', 'qty' => $coral]]]);
    }

    /** @return array<string, mixed> */
    private function receive(PurchaseOrderItem $line, int $units, ?string $variant = null): array
    {
        return app(PurchaseOrderService::class)->receiveItem($line->fresh(), $units, null, $variant);
    }

    /** @return list<int> */
    private function kinds(int $product): array
    {
        return array_column(json_decode(DB::table('products')->where('id', $product)->value('variation'), true), 'qty');
    }

    private function total(int $product): int
    {
        return (int) DB::table('products')->where('id', $product)->value('current_stock');
    }
}
