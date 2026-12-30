<?php

namespace App\Services\Marketplace;

use App\Models\ReturnShipment;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many of an order line's units may still be put back on the shelf.
 *
 * Two writers restock the same line and neither knew about the other: a return receipt
 * (ReturnLogisticsService::receive) worked from the return's quantity, and the order status writer
 * (OrderManager::getStockUpdateOnOrderStatusChange and its twin in OrderRepository, on
 * returned/failed/canceled) worked from the line's. So a partial return followed by marking the order
 * returned put four units back for three that left, and a return typed for more units than the line
 * held put back the typed figure.
 *
 * The line's quantity is the budget both draw on: units already back through a received return are
 * spent, and what is left is all either writer may add. The shelf can then never gain more than left it.
 *
 * The budget is that of one round. An order that is taken up again sends its goods out once more, and closes the returns of the round before
 * (`return_shipments.round_closed_at`), so what comes back a second time is counted from nothing.
 *
 * Nothing is spent where `return_shipments` does not exist (it comes from the installation dump) or
 * where the line has no returns, so every path that has never seen a return behaves exactly as before.
 */
final class RestockBudget
{
    private const TABLE = 'return_shipments';

    /** When the round a return belongs to ended; null while it goes on. */
    public const ROUND = 'round_closed_at';

    /** What of a line was looked at, on the shelf or not. */
    public const SETTLED = [ReturnShipment::STATUS_RESTOCKED, ReturnShipment::STATUS_RECEIVED];

    /** What is left of the line's units for a restock to put back: never negative, never more than the line held. */
    public function unspentUnitsOf(int|string|null $orderDetailsId, int|string|null $lineQuantity): int
    {
        $held = $this->unitsHeldBy($lineQuantity);

        // Floored as well as capped. Both status writers pass this straight to increment('current_stock'),
        // so a negative figure here would make a RESTORE take stock off the shelf.
        return max(0, $held - $this->unitsAlreadyBack($orderDetailsId, $held));
    }

    /**
     * Units of this line already put back by a return that was received and restocked.
     *
     * Capped by what the line held, because the receipt caps itself the same way: a return typed for
     * more units than the line held restocks the line's quantity and not the typed one, so the typed
     * figure read back out of `return_shipments` would overstate what reached the shelf.
     */
    public function unitsAlreadyBack(int|string|null $orderDetailsId, int|string|null $lineQuantity): int
    {
        $held = $this->unitsHeldBy($lineQuantity);

        if (!$orderDetailsId || $held === 0) {
            return 0;
        }

        return min($held, max(0, $this->unitsOfTheReturns($orderDetailsId, [ReturnShipment::STATUS_RESTOCKED])));
    }

    /**
     * The units of this line's returns of the round that is going on.
     *
     * @param list<string> $statuses
     */
    public function unitsOfTheReturns(int|string $orderDetailsId, array $statuses): int
    {
        $columns = Schema::getColumnListing(self::TABLE);

        return $columns === [] ? 0 : (int) DB::table(self::TABLE)
            ->where('order_details_id', $orderDetailsId)
            ->whereIn('status', $statuses)
            ->when(in_array(self::ROUND, $columns, true), static fn (Builder $returns): Builder => $returns->whereNull(self::ROUND))
            ->sum('qty');
    }

    /**
     * Every unit of these lines is off the shelf again, so what earlier returns settled is not spent any more. The lines are locked by the caller.
     *
     * @param list<int|string> $orderDetailsIds
     * @param list<string> $statuses
     */
    public function beginANewRoundOf(array $orderDetailsIds, array $statuses = self::SETTLED): void
    {
        if ($orderDetailsIds === [] || !Schema::hasColumn(self::TABLE, self::ROUND)) {
            return;
        }

        DB::table(self::TABLE)->whereIn('order_details_id', $orderDetailsIds)->whereIn('status', $statuses)->whereNull(self::ROUND)
            ->update([self::ROUND => now()]);
    }

    private function unitsHeldBy(int|string|null $lineQuantity): int
    {
        return max(0, (int) $lineQuantity);
    }
}
