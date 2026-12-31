<?php

namespace Tests\Feature\Concurrency;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Tests\Support\BuildsBuyingWorld;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\TestCase;

/** People who open the list of what to order at the same time and press at the same time write each need down once. */
final class TwoWhoOrderTheSameGoodsTest extends TestCase
{
    use BuildsBuyingWorld;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
        $this->buildBuyingWorld();
    }

    protected function tearDown(): void
    {
        if (isset($this->shop)) {
            $this->closeTheWholeShop();
        }
        parent::tearDown();
    }

    public function test_a_need_is_written_down_once_however_many_press_and_in_whatever_order_their_lines_stand(): void
    {
        [$rose, $oud] = [$this->supplierCalled('Rose')->id, $this->supplierCalled('Oud')->id];
        foreach ([501, 502, 503] as $id) {
            $this->goods(id: $id, left: 0, more: ['low_stock_at' => 5]);
        }
        $line = static fn (int $productId, int $supplier): array => ['product_id' => $productId, 'variant' => '', 'quantity' => 44, 'cost' => null, 'money' => null, 'supplier_id' => $supplier, 'held' => 0];
        $lines = [$line(501, $rose), $line(502, $oud), $line(503, $rose)];

        $reports = ConcurrentRunner::run('buying.draft', [['lines' => $lines], ['lines' => array_reverse($lines)], ['lines' => $lines], ['lines' => array_reverse($lines)]]);

        $this->assertSame([true], array_values(array_unique(array_column($reports, 'ok'))), json_encode($reports));
        $results = array_column($reports, 'result');
        $this->assertSame([2, 9], [array_sum(array_column($results, 'orders')), array_sum(array_column($results, 'left_out'))]);
        $this->assertSame([2, 3, 132], [PurchaseOrder::count(), PurchaseOrderItem::count(), (int) PurchaseOrderItem::sum('qty_ordered')]);
    }
}
