<?php

namespace App\Services\Vendor;

use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Models\Order;
use App\Services\Marketplace\SellerPermissionService;
use App\Services\Marketplace\SlaService;
use Illuminate\Support\Carbon;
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
        private readonly SlaService $sla,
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

    /**
     * What has to leave the house before midnight, by the clock the marketplace gives its shops ({@see SlaService}): the late ones first, then those whose time ends today.
     *
     * @return array{late: int, due: int, parcels: Collection<int, array{order: Order, before: Carbon, isLate: bool, left: float}>}
     */
    public function leavingToday(int $sellerId, int $inFront): array
    {
        $window = $this->sla->processingWindowHours();
        $lastPlaced = $window === null ? null : now()->endOfDay()->subHours($window);
        if ($lastPlaced === null || !$this->mayBeRead()) {
            return ['late' => 0, 'due' => 0, 'parcels' => collect()];
        }

        $waiting = Order::query()->withOnly([])->where(['seller_is' => 'seller', 'seller_id' => $sellerId])->whereIn('order_status', self::PLACES)->where('created_at', '<=', $lastPlaced);
        $late = (clone $waiting)->where('created_at', '<=', $this->sla->placedUntilForMinutesLeft(minutes: 0))->count();

        return [
            'late' => $late,
            'due' => (clone $waiting)->count() - $late,
            'parcels' => $waiting->with(['details.productAllStatus'])->oldest()->orderBy('id')->limit($inFront)->get()->map(fn (Order $order): array => [
                'order' => $order,
                'before' => $this->sla->processingDeadline(placedAt: $order->created_at),
                'isLate' => $this->sla->hoursUntilDeadline(placedAt: $order->created_at) <= 0,
                'left' => max(0, min(1, $this->sla->hoursUntilDeadline(placedAt: $order->created_at) / $window)),
            ]),
        ];
    }

    private function mayBeRead(): bool
    {
        $staff = session('seller_staff_id');

        return !$staff || $this->permissions->staffCan(staffId: $staff, permission: 'orders.view');
    }
}
