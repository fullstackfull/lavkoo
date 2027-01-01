<?php

namespace App\Contracts\Repositories;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The statements behind the orders the shop suggests. Each is asked once for a whole list and none for a single product. The goods are read through their
 * model, so an employee of some countries is told of their own; what is asked about "these goods" is asked with that same query.
 *
 * `$sellerId` is null for the goods of the house.
 */
interface BuyingRepositoryInterface
{
    /** The goods somebody buys in: on sale, with a shelf of their own, and not sent by a fulfilment company. */
    public function goodsOf(?int $sellerId): Builder;

    /** Those of them that sold lately or stand at the figure written on them, with what a list says of each. @return Collection<int, object> */
    public function goodsWorthALook(?int $sellerId, ?string $country = null, ?int $warehouseId = null, ?array $onlyThese = null, string $search = ''): Collection;

    /** What was really sold, and not given back or exchanged since. @return Collection<int, object{product_id: int, variant: string, sold_30: int, sold_90: int, last_sold: string}> in the order of the products */
    public function soldBetween(Carbon $from, Carbon $latestFrom, Carbon $until): Collection;

    /** @return Collection<int, object{product_id: int, variant: string, units: int}> what open orders keep, which left the shelf when they were placed */
    public function keptByOpenOrders(Builder $goods): Collection;

    /** @return Collection<int, object{product_id: int, variant: ?string, sku: ?string, drafted: int, coming: int}> what is ordered from suppliers and has not come */
    public function onTheWay(Builder $goods, ?int $sellerId): Collection;

    /** @return Collection<int, object{product_id: int, variant: ?string, sku: ?string, supplier_id: int, unit_cost: string, currency: ?string}> the latest line each kind was ordered with */
    public function lastOrdered(Builder $goods, ?int $sellerId): Collection;

    /** @return Collection<int, object{product_id: int, variant: ?string, quantity: int, expiry_date: string, days_it_keeps: int}> the batches with a day on them, the earliest first */
    public function datedBatches(Builder $goods): Collection;

    /** @return Collection<int, object{product_id: int, warehouse: string, quantity: int}> */
    public function standsIn(array $productIds): Collection;

    /** @return Collection<int, ?string> the money of the latest order each supplier got that names one */
    public function moneyOfSuppliers(array $supplierIds): Collection;
}
