<?php

namespace App\Services\Orders;

use App\Models\Admin;
use App\Models\OrderStaffNote;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the staff wrote on the orders, for the staff alone: the page of an order and the list read it here, and nothing else does. */
final class NotesOfTheStaff
{
    /** The filter of the list, and what it may ask. */
    public const FILTER = 'by_phone';
    public const NOT_CONFIRMED = 'not_confirmed';

    private const TABLE = 'order_staff_notes';

    public function areKept(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    /** @return Collection<int, OrderStaffNote> the latest first */
    public function of(int $orderId): Collection
    {
        return $this->areKept() ? OrderStaffNote::where('order_id', $orderId)->orderByDesc('id')->get() : collect();
    }

    /**
     * What the phone calls to the customer of each order came to: once confirmed, a call nobody answers takes nothing back.
     *
     * @param list<int> $orderIds
     * @return Collection<int, string> by the number of the order
     */
    public function callsOf(array $orderIds): Collection
    {
        return $orderIds === [] || !$this->areKept() ? collect() : OrderStaffNote::whereIn('order_id', $orderIds)
            ->whereIn('kind', [OrderStaffNote::CONFIRMED, OrderStaffNote::NO_ANSWER])
            ->orderByRaw('case when kind = ? then 1 else 0 end', [OrderStaffNote::CONFIRMED])
            ->pluck('kind', 'order_id');
    }

    public function write(int $orderId, string $kind, ?string $note, Admin $by): OrderStaffNote
    {
        return OrderStaffNote::create(['order_id' => $orderId, 'kind' => $kind, 'note' => $note, 'admin_id' => $by->id, 'admin_name' => $by->name]);
    }

    /** Narrows a list of orders to those the customer confirmed by phone, or to those nobody has confirmed yet. */
    public function narrow(Builder $orders, ?string $asked): void
    {
        if (!in_array($asked, [OrderStaffNote::CONFIRMED, self::NOT_CONFIRMED], true) || !$this->areKept()) {
            return;
        }

        $confirmed = static fn (QueryBuilder $notes): QueryBuilder => $notes->select(DB::raw(1))->from(self::TABLE)
            ->whereColumn(self::TABLE . '.order_id', 'orders.id')->where('kind', OrderStaffNote::CONFIRMED);
        $asked === OrderStaffNote::CONFIRMED ? $orders->whereExists($confirmed) : $orders->whereNotExists($confirmed);
    }
}
