<?php

namespace App\Services\Vendor;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Services\Marketplace\SellerPermissionService;
use Illuminate\Support\Collection;

/** The orders of a shop that still lie on its packing table, those that wait longest first: what a morning begins with. */
final class ParcelsOnTheTable
{
    /** Each stage has its place on the table, from the first word of the shop to the hand of the rider. */
    public const PLACES = ['pending', 'confirmed', 'processing'];

    /** As many parcels as can be read at one place. The rest is a pile behind them. */
    private const IN_FRONT = 2;

    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly SellerPermissionService $permissions,
    ) {
    }

    /**
     * The period narrows the parcels as it narrows the counts beside them. Whoever may not read the orders of the shop sees how many there are, as always, and no parcel.
     *
     * @return array<string, Collection>
     */
    public function of(int $sellerId, ?string $period): array
    {
        if (!$this->mayBeRead()) {
            return array_fill_keys(self::PLACES, collect());
        }

        return collect(self::PLACES)->mapWithKeys(fn (string $status): array => [$status => collect($this->orders->getListWhereIn(
            orderBy: ['created_at' => 'asc', 'id' => 'asc'],
            filters: ['seller_is' => 'seller', 'seller_id' => $sellerId, 'order_status' => $status, 'date_type' => $period],
            relations: ['customer', 'details.productAllStatus'],
            dataLimit: self::IN_FRONT,
            offset: 1,
        )->items())])->all();
    }

    private function mayBeRead(): bool
    {
        $staff = session('seller_staff_id');

        return !$staff || $this->permissions->staffCan(staffId: $staff, permission: 'orders.view');
    }
}
