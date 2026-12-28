<?php

namespace App\Services\Vendor;

use App\Models\Order;
use App\Services\Marketplace\SellerPermissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The orders a shop has with the person who writes to it, so that "where is my parcel?" is answered with the parcel before one's eyes. Of this shop alone: what somebody bought next door is not told. */
final class WhatLiesBetween
{
    private const LAST = 3;

    public function __construct(private readonly SellerPermissionService $permissions)
    {
    }

    /** @return array{many: int, last: Collection<int, Order>}|null null where whoever reads may not read the orders of the shop */
    public function andTheCustomer(int $customerId, int $sellerId): ?array
    {
        return $this->mayBeRead() ? $this->told(orders: Order::query()->ownedByCustomer($customerId), sellerId: $sellerId) : null;
    }

    /** @return array{many: int, last: Collection<int, Order>, onTheWay: int}|null those still on the way stand first, for a rider writes about them */
    public function andTheRider(int $riderId, int $sellerId): ?array
    {
        if (!$this->mayBeRead()) {
            return null;
        }
        $orders = Order::query()->where('delivery_man_id', $riderId);
        $marks = implode(',', array_fill(0, count(Order::ON_ITS_WAY), '?'));

        return $this->told(orders: $orders->clone()->orderByRaw("CASE WHEN order_status IN ($marks) THEN 0 ELSE 1 END", Order::ON_ITS_WAY), sellerId: $sellerId)
            + ['onTheWay' => $this->ofTheShop(orders: $orders->clone(), sellerId: $sellerId)->whereIn('order_status', Order::ON_ITS_WAY)->count()];
    }

    /** @return array{many: int, last: Collection<int, Order>} */
    private function told(Builder $orders, int $sellerId): array
    {
        $orders = $this->ofTheShop(orders: $orders, sellerId: $sellerId);

        return ['many' => $orders->clone()->reorder()->count(), 'last' => $orders->with(['details.productAllStatus'])->orderByDesc('id')->limit(self::LAST)->get()];
    }

    private function ofTheShop(Builder $orders, int $sellerId): Builder
    {
        return $orders->where(['seller_is' => 'seller', 'seller_id' => $sellerId]);
    }

    private function mayBeRead(): bool
    {
        $staff = session('seller_staff_id');

        return !$staff || $this->permissions->staffCan(staffId: $staff, permission: 'orders.view');
    }
}
