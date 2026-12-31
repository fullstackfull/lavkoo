<?php

namespace App\Repositories;

use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderTransaction;
use App\Models\Product;
use App\Services\Catalog\ReorderPoint;
use App\Services\Dashboard\DashboardPeriod;
use App\Services\Dashboard\SalesFigures;
use App\Services\Marketplace\ShopInTheGrant;
use App\Services\Reports\TotalsInCurrencyBlocks;
use App\Services\SellerCenter\Revenue;
use App\Services\Storefront\OrderStorefront;
use App\Services\Storefront\OrderStorefrontSnapshot;
use App\Services\Storefront\StorefrontCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class SalesFiguresRepository implements SalesFiguresRepositoryInterface
{
    public function __construct(
        private readonly Order                  $order,
        private readonly OrderDetail            $orderDetail,
        private readonly OrderTransaction       $orderTransaction,
        private readonly Product                $product,
        private readonly OrderStorefront        $storefront,
        private readonly TotalsInCurrencyBlocks $currencies,
    )
    {
    }

    public function getSalesPerMoment(DashboardPeriod $period): Collection
    {
        $cameBack = "orders.order_status IN ('" . implode("', '", SalesFigures::STAGES_OF_WHAT_CAME_BACK) . "')";
        $orders = $this->ordersOf(period: $period)
            ->selectRaw('DATE_FORMAT(orders.created_at, ?) as moment, orders.seller_is, COUNT(*) as placed', [$period->momentInSql()])
            ->selectRaw("SUM(CASE WHEN orders.payment_status = 'paid' THEN 1 ELSE 0 END) as paid")
            ->selectRaw("SUM(CASE WHEN orders.payment_status = 'paid' THEN orders.order_amount ELSE 0 END) as paid_amount")
            ->selectRaw("SUM(CASE WHEN {$cameBack} THEN orders.order_amount ELSE 0 END) as back_amount")
            ->groupBy('moment', 'orders.seller_is');

        return $this->perCurrency(query: $orders)->toBase()->get();
    }

    public function getSharesPerMoment(DashboardPeriod $period): Collection
    {
        $shares = $this->orderTransaction->newQuery()
            ->where('order_transactions.status', 'disburse')
            ->whereBetween('order_transactions.created_at', [$period->window->from, $period->window->to])
            ->when(self::isNarrowed(period: $period), fn (Builder $money): Builder => $money->whereIn('order_transactions.order_id', $this->idsOfTheOrdersOf(period: $period)))
            ->selectRaw('DATE_FORMAT(order_transactions.created_at, ?) as moment, order_transactions.seller_is', [$period->momentInSql()])
            ->selectRaw('SUM(order_transactions.seller_amount) as seller_amount, SUM(order_transactions.admin_commission) as admin_commission')
            ->groupBy('moment', 'order_transactions.seller_is');

        return $this->perCurrency(query: $shares, table: 'order_transactions')->toBase()->get();
    }

    public function getOrdersPerStage(DashboardPeriod $period): Collection
    {
        return $this->ordersOf(period: $period)
            ->selectRaw('orders.order_status, COUNT(*) as placed')
            ->groupBy('orders.order_status')
            ->toBase()
            ->pluck('placed', 'order_status')
            ->map(static fn (mixed $placed): int => (int) $placed);
    }

    public function getOrdersPerWeekdayAndHour(DashboardPeriod $period): Collection
    {
        return $this->ordersOf(period: $period)
            ->selectRaw("DAYOFWEEK(orders.created_at) as weekday, DATE_FORMAT(orders.created_at, '%H') as hour, COUNT(*) as placed")
            ->groupBy('weekday', 'hour')
            ->toBase()
            ->get();
    }

    public function getOrdersPerSource(DashboardPeriod $period): Collection
    {
        $orders = $this->ordersOf(period: $period)->selectRaw('orders.order_type, COUNT(*) as placed')->groupBy('orders.order_type');

        if (Schema::hasTable('external_order_mappings')) {
            $orders->leftJoin('external_order_mappings', 'external_order_mappings.order_id', '=', 'orders.id')
                ->addSelect('external_order_mappings.sales_channel')
                ->groupBy('external_order_mappings.sales_channel');
        }

        return $orders->toBase()->get();
    }

    public function getPaidPerMarket(DashboardPeriod $period): Collection
    {
        $orders = $this->ordersOf(period: $period)
            ->where('orders.payment_status', 'paid')
            ->selectRaw('SUM(orders.order_amount) as paid_amount');

        if (Schema::hasColumn('orders', OrderStorefrontSnapshot::COLUMN)) {
            $orders->addSelect('orders.' . OrderStorefrontSnapshot::COLUMN . ' as storefront')->groupBy('orders.' . OrderStorefrontSnapshot::COLUMN);
        }

        return $this->perCurrency(query: $orders)->toBase()->get();
    }

    public function getBestProducts(DashboardPeriod $period, int $limit): Collection
    {
        $lines = $this->deliveredLinesOf(period: $period)
            ->whereHas('productAllStatus', $period->shop === null ? null : $period->shop->products(...))
            ->selectRaw('order_details.product_id, SUM(order_details.qty) as units, SUM(' . Revenue::NET_LINE . ') as amount')
            ->groupBy('order_details.product_id')
            ->orderByDesc('units')
            ->orderBy('order_details.product_id')
            ->limit($limit);

        return $this->perCurrency(query: $lines)->toBase()->get();
    }

    public function getUnitsPerProductAndMoment(DashboardPeriod $period, array $productIds): Collection
    {
        return $this->deliveredLinesOf(period: $period)
            ->whereIn('order_details.product_id', $productIds)
            ->selectRaw('order_details.product_id, DATE_FORMAT(orders.created_at, ?) as moment, SUM(order_details.qty) as units', [$period->momentInSql()])
            ->groupBy('order_details.product_id', 'moment')
            ->toBase()
            ->get();
    }

    public function getUnitsPerCategory(DashboardPeriod $period): Collection
    {
        return $this->deliveredLinesOf(period: $period)
            ->join('products', 'products.id', '=', 'order_details.product_id')
            ->selectRaw('products.category_id, SUM(order_details.qty) as units')
            ->groupBy('products.category_id')
            ->orderByDesc('units')
            ->toBase()
            ->get();
    }

    public function getStockStates(int $platformLimit, ?string $market = null, ?ShopInTheGrant $shop = null): object
    {
        // How little is little is the shop's own limit where it has set one, as on every other screen that says so.
        $limit = ReorderPoint::sql(otherwise: 'CASE WHEN sellers.stock_limit >= 1 THEN sellers.stock_limit ELSE ' . max(1, $platformLimit) . ' END');

        return $this->product->newQuery()
            ->leftJoin('sellers', static function (JoinClause $join): void {
                $join->on('sellers.id', '=', 'products.user_id')->where('products.added_by', '=', 'seller')->whereNull('sellers.deleted_at');
            })
            ->where(['products.product_type' => 'physical', 'products.status' => 1, 'products.request_status' => 1])
            ->where(static fn (Builder $query): Builder => $query->where('products.added_by', 'admin')->orWhere('sellers.status', 'approved'))
            ->when($market !== null && StorefrontCatalog::columnReady(), static fn (Builder $query): Builder => $query->where('products.' . StorefrontCatalog::COLUMN, $market))
            ->when($shop !== null, static fn (Builder $query): Builder => $shop->products(products: $query))
            ->selectRaw("SUM(CASE WHEN products.current_stock > {$limit} THEN 1 ELSE 0 END) as plenty")
            ->selectRaw("SUM(CASE WHEN products.current_stock > 0 AND products.current_stock <= {$limit} THEN 1 ELSE 0 END) as low")
            ->selectRaw('SUM(CASE WHEN products.current_stock <= 0 THEN 1 ELSE 0 END) as sold_out')
            ->toBase()
            ->first();
    }

    public function getMomentOfTheFirstOrder(?ShopInTheGrant $shop = null): ?Carbon
    {
        $first = $this->order->newQuery()
            ->when($shop !== null, static fn (Builder $orders): Builder => $shop->orders(orders: $orders))
            ->toBase()
            ->min('orders.created_at');

        return $first === null ? null : Carbon::parse($first);
    }

    private function ordersOf(DashboardPeriod $period): Builder
    {
        return $this->ofTheMarketAndTheShop(
            orders: $this->order->newQuery()->whereBetween('orders.created_at', [$period->window->from, $period->window->to]),
            period: $period,
        );
    }

    /** The lines that were delivered, of the orders that were placed in the period. */
    private function deliveredLinesOf(DashboardPeriod $period): Builder
    {
        return $this->orderDetail->newQuery()
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->whereBetween('orders.created_at', [$period->window->from, $period->window->to])
            ->where('order_details.delivery_status', 'delivered')
            ->when(self::isNarrowed(period: $period), fn (Builder $lines): Builder => $lines->whereIn('order_details.order_id', $this->idsOfTheOrdersOf(period: $period)));
    }

    private function idsOfTheOrdersOf(DashboardPeriod $period): Builder
    {
        return $this->ofTheMarketAndTheShop(orders: $this->order->newQuery()->select('orders.id'), period: $period);
    }

    private function ofTheMarketAndTheShop(Builder $orders, DashboardPeriod $period): Builder
    {
        return $orders
            ->when($period->market !== null, fn (Builder $orders): Builder => $this->storefront->narrow(orders: $orders, country: $period->market))
            ->when($period->shop !== null, static fn (Builder $orders): Builder => $period->shop->orders(orders: $orders));
    }

    private static function isNarrowed(DashboardPeriod $period): bool
    {
        return $period->market !== null || $period->shop !== null;
    }

    private function perCurrency(Builder $query, string $table = 'orders'): Builder
    {
        return $this->currencies->areKeptApartIn(table: $table) ? TotalsInCurrencyBlocks::perCurrency(query: $query, table: $table) : $query;
    }
}
