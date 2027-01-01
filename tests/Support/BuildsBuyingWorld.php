<?php

namespace Tests\Support;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Marketplace\Buying\CountsThePaces;
use App\Services\Marketplace\Buying\WhatToOrder;
use App\Services\Marketplace\PurchaseOrderService;
use App\Services\Platform\Policy;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;

/**
 * A whole shop on the first of a month, emptied of everything that is sold, ordered and counted, so that each test says what was. The rule in it: an order
 * lasts 30 days, a supplier takes 7 and 7 days are kept in reserve; a number is given from 5 pieces sold on 14 days in stock.
 */
trait BuildsBuyingWorld
{
    use OpensTheWholeShop;

    protected function buildBuyingWorld(bool $isOn = true): void
    {
        $this->travelTo(Carbon::parse('2027-07-01 09:00:00'));
        $this->openTheWholeShop();
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {      // a shop's own server may insist on it
            DB::statement("SET SESSION sql_mode = CONCAT(@@sql_mode, ',ONLY_FULL_GROUP_BY')");
        }
        foreach (['products', 'orders', 'order_details', 'refund_requests', 'suppliers', 'purchase_orders', 'purchase_order_items', 'purchase_terms', 'sales_paces', 'empty_shelves', 'product_batches', 'inventory_reservations', 'stock_movements', 'warehouse_stock', 'warehouses'] as $table) {
            DB::table($table)->delete();
        }
        $this->suggestions(isOn: $isOn);
    }

    protected function suggestions(bool $isOn, bool $forSellers = false): void
    {
        app(Policy::class)->save([
            'the_shop_suggests_what_to_order' => $isOn, 'sellers_see_what_to_order' => $forSellers,
            'buying_cover_days' => 30, 'buying_delivery_days' => 7, 'buying_reserve_days' => 7, 'buying_least_sold' => 5, 'buying_least_days' => 14,
        ]);
        $this->app->forgetInstance(Policy::class);
        foreach (app('router')->getRoutes() as $route) {      // a route keeps the controller of the request before, and that one the policy it was given
            $route->flushController();
        }
    }

    /** @param array<string, int> $kinds how many are left of each kind, or none for a product that comes in one */
    protected function goods(int $id, int $left, array $kinds = [], array $more = []): int
    {
        $this->shop->row('products', ($more['added_by'] ?? 'admin') === 'admin' ? WholeShop::PLATFORM : WholeShop::SHOP, $more + [
            'id' => $id, 'name' => "Goods {$id}", 'code' => "G-{$id}", 'slug' => "goods-{$id}", 'added_by' => 'admin', 'user_id' => 1, 'status' => 1, 'request_status' => 1, 'product_type' => 'physical',
            'fulfillment_provider' => null, 'current_stock' => $kinds === [] ? $left : array_sum($kinds), 'low_stock_at' => null, 'storefront_country' => 'SA', 'thumbnail_storage_type' => 'public',
            'variation' => json_encode(collect($kinds)->map(static fn (int $qty, string $type): array => ['type' => $type, 'price' => 10, 'sku' => "G-{$id}-{$type}", 'qty' => $qty])->values()->all()),
            'created_at' => now()->subYear(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param array<string, mixed> $order what is different about the order @return int the line */
    protected function sold(int $productId, int $pieces, int $daysAgo, ?string $variant = null, array $order = []): int
    {
        $orderId = 1 + (int) DB::table('orders')->max('id');
        $this->shop->row('orders', WholeShop::CUSTOMER, $order + [
            'id' => $orderId, 'customer_id' => WholeShop::CUSTOMER_ID, 'order_status' => 'delivered', 'payment_method' => 'cash_on_delivery', 'payment_status' => 'paid', 'seller_id' => 1, 'seller_is' => 'admin',
            'created_at' => now()->subDays($daysAgo), 'updated_at' => now(), 'storefront_country' => 'SA', 'currency_code' => 'SAR', 'order_type' => 'default_type',
        ]);
        $this->shop->row('order_details', WholeShop::CUSTOMER, ['order_id' => $orderId, 'product_id' => $productId, 'qty' => $pieces, 'variant' => $variant, 'is_stock_decreased' => 1, 'created_at' => now()->subDays($daysAgo)]);

        return (int) DB::table('order_details')->max('id');
    }

    protected function supplierCalled(string $name, array $more = []): Supplier
    {
        return Supplier::create($more + ['name' => $name, 'status' => Supplier::STATUS_ACTIVE]);
    }

    protected function ordered(Supplier $supplier, int $productId, int $pieces, float $cost = 4, ?string $variant = null, string $state = PurchaseOrder::STATUS_ORDERED, ?string $currency = 'SAR'): PurchaseOrder
    {
        $order = app(PurchaseOrderService::class)->create(supplierId: $supplier->id, sellerId: null, attributes: ['currency' => $currency], items: [['product_id' => $productId, 'variant' => $variant, 'qty_ordered' => $pieces, 'unit_cost' => $cost]]);
        $order->update(['status' => $state]);

        return $order;
    }

    protected function countThePaces(): void
    {
        app(CountsThePaces::class)->count();
    }

    /** @return array<string, array{kind: \App\Services\Marketplace\Buying\Kind, advice: \App\Services\Marketplace\Buying\Advice}> by product and kind */
    protected function advice(?int $sellerId = null, ?string $country = null, ?int $warehouseId = null): array
    {
        return app(WhatToOrder::class)->lines(sellerId: $sellerId, country: $country, warehouseId: $warehouseId)->keyBy(static fn (array $line): string => $line['kind']->key())->all();
    }
}
