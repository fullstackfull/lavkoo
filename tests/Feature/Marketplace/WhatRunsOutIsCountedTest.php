<?php

namespace Tests\Feature\Marketplace;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Marketplace\Buying\Advice;
use App\Services\Platform\Policy;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsBuyingWorld;
use Tests\TestCase;

/** What the shop takes for a sale, for a day in stock and for goods that are on their way. */
final class WhatRunsOutIsCountedTest extends TestCase
{
    use BuildsBuyingWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBuyingWorld();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    private function pace(int $productId, string $variant = ''): array
    {
        $row = DB::table('sales_paces')->where(['product_id' => $productId, 'variant' => $variant])->first();

        return $row === null ? [] : [(int) $row->sold_30, (int) $row->sold_90, (int) $row->days_30, (int) $row->days_90];
    }

    public function test_only_real_sales_of_whole_days_are_counted(): void
    {
        $this->goods(id: 1, left: 10);
        $this->sold(productId: 1, pieces: 6, daysAgo: 1);
        $this->sold(productId: 1, pieces: 7, daysAgo: 30);
        $this->sold(productId: 1, pieces: 8, daysAgo: 60, order: ['order_status' => 'pending', 'payment_status' => 'unpaid']);
        $this->sold(productId: 1, pieces: 100, daysAgo: 0);
        $this->sold(productId: 1, pieces: 100, daysAgo: 91);
        foreach (['canceled', 'failed', 'returned'] as $state) {
            $this->sold(productId: 1, pieces: 100, daysAgo: 5, order: ['order_status' => $state]);
        }
        $this->sold(productId: 1, pieces: 100, daysAgo: 5, order: ['payment_method' => 'exchange', 'order_status' => 'confirmed']);
        $this->countThePaces();

        $this->assertSame([13, 21, 30, 90], $this->pace(1));
    }

    /** @return array<string, array{?int, string, int}> */
    public static function returns(): array
    {
        return ['two of five came back' => [2, 'refunded', 3], 'all of it did' => [null, 'refunded', 0], 'it was only asked for' => [2, 'pending', 5], 'or refused' => [5, 'rejected', 5]];
    }

    #[DataProvider('returns')]
    public function test_pieces_that_came_back_were_not_sold(?int $pieces, string $state, int $left): void
    {
        $this->goods(id: 1, left: 10);
        $line = $this->sold(productId: 1, pieces: 5, daysAgo: 3);
        $this->shop->row('refund_requests', 'customer', ['order_details_id' => $line, 'quantity' => $pieces, 'status' => $state, 'product_id' => 1]);
        $this->countThePaces();

        $this->assertSame($left === 0 ? [] : [$left, $left, 30, 90], $this->pace(1));
    }

    public function test_a_day_without_stock_is_not_a_day_without_demand(): void
    {
        $this->goods(id: 1, left: 0);
        $this->sold(productId: 1, pieces: 20, daysAgo: 20);
        foreach ([[-20, 0, 20], [30, 30, 12], [-30, 0, 10]] as $at => [$change, $after, $daysAgo]) {
            $this->shop->row('stock_movements', 'platform', ['id' => $at + 1, 'product_id' => 1, 'qty_change' => $change, 'balance_after' => $after, 'created_at' => now()->subDays($daysAgo)]);
        }
        $this->countThePaces();

        $this->assertSame([20, 20, 30 - 7 - 9, 90 - 7 - 9], $this->pace(1), 'empty on the 7 whole days between, and on the 9 since');
    }

    public function test_a_kind_that_stands_empty_is_written_down_night_after_night(): void
    {
        $this->goods(id: 1, left: 0, kinds: ['Red' => 0, 'Blue' => 9]);
        $this->sold(productId: 1, pieces: 10, daysAgo: 21, variant: 'Red');
        $this->sold(productId: 1, pieces: 10, daysAgo: 21, variant: 'Blue');
        $this->countThePaces();
        $this->assertSame([10, 10, 10, 70], $this->pace(1, 'Red'), 'it was sold out 21 days ago: 20 whole days');
        $this->assertSame([10, 10, 30, 90], $this->pace(1, 'Blue'));

        $this->travel(2)->days();
        $this->countThePaces();
        $this->assertSame([10, 10, 8, 68], $this->pace(1, 'Red'));

        DB::table('products')->where('id', 1)->update(['variation' => json_encode([['type' => 'Red', 'qty' => 5], ['type' => 'Blue', 'qty' => 9]]), 'current_stock' => 14]);
        $this->shop->row('stock_movements', 'platform', ['product_id' => 1, 'qty_change' => 5, 'balance_after' => 14, 'created_at' => now()]);
        $this->travel(3)->days();
        $this->countThePaces();
        $this->assertSame([10, 10, 30 - 22, 90 - 22], $this->pace(1, 'Red'), 'the days it was empty stay what they were');
        $this->assertSame(1, DB::table('empty_shelves')->count());
    }

    public function test_a_new_product_has_only_the_days_it_was_there(): void
    {
        $this->goods(id: 1, left: 0, more: ['created_at' => now()->subDays(6)]);
        $this->sold(productId: 1, pieces: 50, daysAgo: 2);
        $this->countThePaces();

        $this->assertSame([50, 50, 6, 6], $this->pace(1));
        $this->assertSame([Advice::TOO_LITTLE_TO_GO_ON, 0], [$this->advice()['1|']['advice']->says, $this->advice()['1|']['advice']->number]);
    }

    public function test_nothing_is_counted_while_the_shop_suggests_nothing(): void
    {
        $this->suggestions(isOn: false);
        $this->goods(id: 1, left: 0);
        $this->sold(productId: 1, pieces: 50, daysAgo: 2);

        $this->artisan('buying:count-paces')->expectsOutput('The suggestions are off. Nothing was read.')->assertSuccessful();
        $this->assertSame(0, DB::table('sales_paces')->count());
    }

    public function test_a_line_knows_its_supplier_its_cost_and_what_holds_its_need(): void
    {
        $this->goods(id: 1, left: 10);
        $this->sold(productId: 1, pieces: 60, daysAgo: 5);
        $this->sold(productId: 1, pieces: 3, daysAgo: 0, order: ['order_status' => 'confirmed']);
        $old = $this->supplierCalled('The one before', ['delivery_days' => 2]);
        $now = $this->supplierCalled('The one now', ['delivery_days' => 20]);
        $this->ordered(supplier: $old, productId: 1, pieces: 5, cost: 3, state: PurchaseOrder::STATUS_RECEIVED);
        $this->ordered(supplier: $now, productId: 1, pieces: 6, cost: 4.5);
        $this->ordered(supplier: $now, productId: 1, pieces: 99, cost: 9, state: PurchaseOrder::STATUS_CANCELED);
        $this->countThePaces();

        ['kind' => $kind, 'advice' => $advice] = $this->advice()['1|'];
        $this->assertSame([$now->id, 4.5, 'SAR', 6, 3], [$kind->supplierId, $kind->lastCost, $kind->lastCostMoney, $kind->coming, $kind->keptByOrders]);
        $this->assertSame(98, $advice->number, '2 a day for 20 + 7 + 30 days are 114, less 10 and 6');

        DB::table('purchase_terms')->insert(['product_id' => 1, 'supplier_id' => $old->id, 'is_usual' => 1, 'carton_of' => 10]);
        $this->assertSame([$old->id, 70], [$this->advice()['1|']['kind']->supplierId, $this->advice()['1|']['advice']->number], '2 a day for 39 days are 78, less 16, in tens');

        $old->update(['status' => Supplier::STATUS_INACTIVE]);
        $this->assertSame($now->id, $this->advice()['1|']['kind']->supplierId);
    }

    public function test_an_order_that_does_not_say_which_kind_is_shared_by_need(): void
    {
        $this->goods(id: 1, left: 0, kinds: ['Red' => 0, 'Blue' => 20]);
        $this->sold(productId: 1, pieces: 30, daysAgo: 1, variant: 'Red');
        $this->sold(productId: 1, pieces: 60, daysAgo: 1, variant: 'Blue');
        $this->ordered(supplier: $this->supplierCalled('A'), productId: 1, pieces: 50);
        $this->countThePaces();

        $advice = $this->advice();
        $this->assertArrayNotHasKey('1|Red', $advice, 'Red needs 44 and gets them');
        $this->assertSame([6, 62], [$advice['1|Blue']['kind']->coming, $advice['1|Blue']['advice']->number], '88 less 20 and the 6 that are over');
    }

    public function test_goods_somebody_else_sends_or_sells_and_hidden_ones_are_not_bought(): void
    {
        $this->goods(id: 1, left: 0, more: ['fulfillment_provider' => 'a-company']);
        $this->goods(id: 2, left: 0, more: ['status' => 0]);
        $this->goods(id: 3, left: 0, more: ['added_by' => 'seller', 'user_id' => 21]);
        foreach ([1, 2, 3] as $product) {
            $this->sold(productId: $product, pieces: 60, daysAgo: 2);
        }
        $this->countThePaces();

        $this->assertSame([], $this->advice());
        $this->assertSame(['3|'], array_keys($this->advice(sellerId: 21)));
        $this->assertSame([], $this->advice(sellerId: 22));
    }

    public function test_the_list_asks_the_same_number_of_questions_for_one_product_and_for_many(): void
    {
        $supplier = $this->supplierCalled('A');
        $ask = function (int $first, int $last) use ($supplier): int {
            foreach (range($first, $last) as $id) {
                $this->goods(id: $id, left: 1, kinds: ['Red' => 1, 'Blue' => 0]);
                $this->sold(productId: $id, pieces: 60, daysAgo: 2, variant: 'Red');
                $this->ordered(supplier: $supplier, productId: $id, pieces: 1, variant: 'Red');
            }
            $this->countThePaces();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->assertCount($last, $this->advice());
            $asked = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $asked;
        };

        $ask(1, 1);
        $this->assertSame($ask(2, 2), $ask(3, 30), 'the first is left out: it finds out what the tables have');
    }
}
