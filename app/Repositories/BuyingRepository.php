<?php

namespace App\Repositories;

use App\Contracts\Repositories\BuyingRepositoryInterface;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Services\Catalog\ReorderPoint;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Refund\ExchangeOfAReturn;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BuyingRepository implements BuyingRepositoryInterface
{
    /** Orders nothing was sold by in the end. */
    private const CAME_TO_NOTHING = ['canceled', 'failed', 'returned'];

    /** Orders whose goods are still in the house. */
    private const STILL_OPEN = ['pending', 'confirmed', 'processing'];

    public function __construct(private readonly Product $product)
    {
    }

    public function goodsOf(?int $sellerId): Query
    {
        return $this->product->newQuery()->withoutGlobalScope('translate')
            ->where('products.status', 1)->where('products.product_type', 'physical')
            ->when($sellerId === null, static fn ($goods) => $goods->where('products.added_by', 'admin'), static fn ($goods) => $goods->where('products.added_by', 'seller')->where('products.user_id', $sellerId))
            ->when(FulfillmentSchema::productColumnReady(), static fn ($goods) => $goods->whereNull('products.fulfillment_provider'))
            ->toBase();
    }

    public function goodsWorthALook(?int $sellerId, ?string $country = null, ?int $warehouseId = null, ?array $onlyThese = null, string $search = ''): Collection
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $hasItsOwnFigure = ReorderPoint::isReady();

        return $this->goodsOf(sellerId: $sellerId)
            ->where(static fn (Query $goods) => $goods
                ->whereExists(static fn (Query $pace) => $pace->selectRaw('1')->from('sales_paces')->whereColumn('sales_paces.product_id', 'products.id'))
                ->when($hasItsOwnFigure, static fn (Query $low) => $low->orWhereColumn('products.current_stock', '<=', 'products.' . ReorderPoint::COLUMN)))
            ->when($country !== null, static fn (Query $goods) => $goods->where('products.' . StorefrontCatalog::COLUMN, $country))
            ->when($warehouseId !== null, static fn (Query $goods) => $goods->whereExists(static fn (Query $shelf) => $shelf->selectRaw('1')->from('warehouse_stock')
                ->whereColumn('warehouse_stock.product_id', 'products.id')->where('warehouse_stock.warehouse_id', $warehouseId)->where('warehouse_stock.quantity', '>', 0)))
            ->when($onlyThese !== null, static fn (Query $goods) => $goods->whereIn('products.id', $onlyThese))
            ->when($search !== '', static fn (Query $goods) => $goods->where(static fn (Query $named) => $named
                ->where('products.name', 'like', $like)->orWhere('products.code', 'like', $like)
                ->orWhereExists(static fn (Query $name) => $name->selectRaw('1')->from('translations')->whereColumn('translations.translationable_id', 'products.id')
                    ->where('translations.translationable_type', Product::class)->where('translations.key', 'name')->where('translations.value', 'like', $like))))
            ->orderBy('products.id')
            ->get([
                'products.id', 'products.code', 'products.current_stock', 'products.variation',
                DB::raw($hasItsOwnFigure ? 'products.' . ReorderPoint::COLUMN . ' as low_at' : 'NULL as low_at'),
                DB::raw(ProductCountry::isTracked() ? 'products.' . StorefrontCatalog::COLUMN . ' as country' : 'NULL as country'),
            ]);
    }

    public function soldBetween(Carbon $from, Carbon $latestFrom, Carbon $until): Collection
    {
        $givenBack = DB::table('refund_requests')->where('status', 'refunded')->groupBy('order_details_id')
            ->selectRaw('order_details_id, SUM(quantity) as pieces, MAX(CASE WHEN quantity IS NULL THEN 1 ELSE 0 END) as all_of_it');
        $kept = 'CASE WHEN back.all_of_it = 1 OR back.pieces >= order_details.qty THEN 0 ELSE order_details.qty - COALESCE(back.pieces, 0) END';

        return DB::table('orders')->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->join('products', 'products.id', '=', 'order_details.product_id')
            ->leftJoinSub($givenBack, 'back', 'back.order_details_id', '=', 'order_details.id')
            ->where('orders.created_at', '>=', $from)->where('orders.created_at', '<', $until)
            ->whereNotIn('orders.order_status', self::CAME_TO_NOTHING)
            ->where(static fn (Query $paid) => $paid->whereNull('orders.payment_method')->orWhere('orders.payment_method', '!=', ExchangeOfAReturn::PAID_WITH))
            ->where('products.product_type', 'physical')
            ->groupBy('order_details.product_id', DB::raw("COALESCE(order_details.variant, '')"))
            ->havingRaw("SUM({$kept}) > 0")
            ->orderBy('order_details.product_id')
            ->selectRaw("order_details.product_id, COALESCE(order_details.variant, '') as variant, SUM({$kept}) as sold_90")
            ->selectRaw("SUM(CASE WHEN orders.created_at >= ? THEN {$kept} ELSE 0 END) as sold_30", [$latestFrom])
            ->selectRaw('MAX(orders.created_at) as last_sold')
            ->get();
    }

    public function keptByOpenOrders(Builder $goods): Collection
    {
        return DB::table('orders')->join('order_details', 'order_details.order_id', '=', 'orders.id')
            ->whereIn('orders.order_status', self::STILL_OPEN)
            ->where('order_details.is_stock_decreased', 1)
            ->whereIn('order_details.product_id', $this->idsOf(goods: $goods))
            ->groupBy('order_details.product_id', DB::raw("COALESCE(order_details.variant, '')"))
            ->selectRaw("order_details.product_id, COALESCE(order_details.variant, '') as variant, SUM(order_details.qty) as units")
            ->get();
    }

    public function onTheWay(Builder $goods, ?int $sellerId): Collection
    {
        $open = 'CASE WHEN purchase_order_items.qty_ordered > purchase_order_items.qty_received THEN purchase_order_items.qty_ordered - purchase_order_items.qty_received ELSE 0 END';

        return $this->linesToSuppliers(goods: $goods, sellerId: $sellerId)
            ->whereIn('purchase_orders.status', [PurchaseOrder::STATUS_DRAFT, PurchaseOrder::STATUS_ORDERED, PurchaseOrder::STATUS_PARTIALLY_RECEIVED])
            ->groupBy('purchase_order_items.product_id', 'purchase_order_items.variant', 'purchase_order_items.sku')
            ->select('purchase_order_items.product_id', 'purchase_order_items.variant', 'purchase_order_items.sku')
            ->selectRaw("SUM(CASE WHEN purchase_orders.status = ? THEN {$open} ELSE 0 END) as drafted", [PurchaseOrder::STATUS_DRAFT])
            ->selectRaw("SUM(CASE WHEN purchase_orders.status = ? THEN 0 ELSE {$open} END) as coming", [PurchaseOrder::STATUS_DRAFT])
            ->get();
    }

    public function lastOrdered(Builder $goods, ?int $sellerId): Collection
    {
        $latest = $this->linesToSuppliers(goods: $goods, sellerId: $sellerId)
            ->where('purchase_orders.status', '!=', PurchaseOrder::STATUS_CANCELED)
            ->groupBy('purchase_order_items.product_id', 'purchase_order_items.variant', 'purchase_order_items.sku')
            ->selectRaw('MAX(purchase_order_items.id) as id');

        return DB::table('purchase_order_items as line')->joinSub($latest, 'latest', 'latest.id', '=', 'line.id')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'line.purchase_order_id')
            ->orderBy('line.id')
            ->get(['line.product_id', 'line.variant', 'line.sku', 'line.unit_cost', 'purchase_orders.supplier_id', 'purchase_orders.currency']);
    }

    public function datedBatches(Builder $goods): Collection
    {
        return DB::table('product_batches')->where('status', ProductBatch::STATUS_ACTIVE)->whereNotNull('expiry_date')
            ->whereIn('product_id', $this->idsOf(goods: $goods))
            ->orderBy('expiry_date')->orderBy('id')
            ->get(['id', 'product_id', 'variant', 'quantity', 'expiry_date', 'created_at']);
    }

    public function standsIn(array $productIds): Collection
    {
        return DB::table('warehouse_stock')->join('warehouses', 'warehouses.id', '=', 'warehouse_stock.warehouse_id')
            ->whereIn('warehouse_stock.product_id', $productIds)->where('warehouse_stock.quantity', '>', 0)
            ->orderBy('warehouses.name')
            ->get(['warehouse_stock.product_id', 'warehouses.name as warehouse', 'warehouse_stock.quantity']);
    }

    public function moneyOfSuppliers(array $supplierIds): Collection
    {
        $latest = PurchaseOrder::query()->whereIn('supplier_id', $supplierIds)->whereNotNull('currency')->where('currency', '!=', '')
            ->where('status', '!=', PurchaseOrder::STATUS_CANCELED)->groupBy('supplier_id')->selectRaw('MAX(id) as id');

        return PurchaseOrder::query()->joinSub($latest, 'latest', 'latest.id', '=', 'purchase_orders.id')->pluck('purchase_orders.currency', 'purchase_orders.supplier_id');
    }

    private function linesToSuppliers(Builder $goods, ?int $sellerId): Query
    {
        return DB::table('purchase_order_items')
            ->join('purchase_orders', static fn (JoinClause $order) => $order->on('purchase_orders.id', '=', 'purchase_order_items.purchase_order_id'))
            ->when($sellerId === null, static fn (Query $lines) => $lines->whereNull('purchase_orders.seller_id'), static fn (Query $lines) => $lines->where('purchase_orders.seller_id', $sellerId))
            ->whereIn('purchase_order_items.product_id', $this->idsOf(goods: $goods));
    }

    private function idsOf(Builder $goods): Query
    {
        return (clone $goods)->select('products.id');
    }
}
