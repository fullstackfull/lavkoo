<?php

namespace App\Services\Marketplace;

use App\Models\ReturnShipment;
use App\Services\Platform\Policy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What happens to the goods of an order that is marked returned or failed: nobody has looked at them, so none of them goes on sale by itself.
 *
 * Their units wait as a return of their own (`return_shipments`), which the administration or the shop receives and says of it whether the goods are fit for
 * sale. Whoever changes the status with the goods in their hands may say it there and then. The line keeps its claim (`is_stock_decreased` = 1) until
 * every unit of it is settled. An order that is taken up again is live for all of its units, so all of them leave the shelf again. An order that is cancelled puts its units back as it always did, unless goods of the line are on their way back already.
 *
 * A shop that wants every returned order straight back on the shelf switches it off under the rules of the stock.
 */
final class GoodsThatCameBack
{
    public const SWITCH = 'returned_goods_wait_for_a_look';

    /** `created_by_type` of a return that a status opened: it is closed again when the order is taken up again. */
    public const OPENED_BY = 'order_status';

    /** What a panel asks beside the statuses that bring goods back. */
    public const FIELD = 'goods_are_fit_for_sale';

    public const STATUSES = ['returned', 'failed'];

    private const OPEN = [ReturnShipment::STATUS_AUTHORIZED, ReturnShipment::STATUS_IN_TRANSIT];

    private const SETTLED = [ReturnShipment::STATUS_RESTOCKED, ReturnShipment::STATUS_RECEIVED];

    public function __construct(
        private readonly Policy $policy,
        private readonly RestockBudget $budget,
        private readonly ReturnLogisticsService $returns,
    ) {
    }

    public function waitForALook(): bool
    {
        return Schema::hasTable('return_shipments') && (bool) $this->policy->get(self::SWITCH);
    }

    /**
     * The units of a line that go on the shelf because its order is closed. What does not go there waits as a return.
     *
     * @param object $line the row of `order_details`, locked by the caller
     */
    public function unitsForTheShelf(object $line, string $status, bool $isFitForSale): int
    {
        if ((int) $line->is_stock_decreased !== 1 || !$this->waitForALook() || !$this->isSomethingToHold($line)) {
            return $this->budget->unspentUnitsOf($line->id, $line->qty);
        }

        $unsettled = max(0, (int) $line->qty - $this->unitsOf(lineId: $line->id, statuses: self::SETTLED));
        $onTheirWay = $this->unitsOf(lineId: $line->id, statuses: self::OPEN);

        if (!in_array($status, self::STATUSES, true)) {
            return $onTheirWay === 0 ? $unsettled : 0;
        }

        if ($isFitForSale) {
            $this->waitingFor($line)->update(['status' => ReturnShipment::STATUS_RESTOCKED, 'restock' => true, 'received_at' => now()]);

            return $unsettled;
        }

        if ($unsettled > $onTheirWay) {
            $this->openFor(line: $line, units: $unsettled - $onTheirWay);
        }

        return 0;
    }

    /**
     * The units a line takes off the shelf when its order is taken up again while its goods were waited for; null where a status opened no return for it.
     * The units that were still waited for never came to the shelf, so only the settled ones are taken again.
     *
     * @param object $line the row of `order_details`, locked by the caller
     */
    public function unitsTakenUpAgain(object $line): ?int
    {
        if ((int) $line->is_stock_decreased !== 1 || !Schema::hasTable('return_shipments')) {
            return null;
        }

        $waiting = $this->waitingFor($line)->get();
        if ($waiting->isEmpty()) {
            return null;
        }

        $waiting->each(fn (ReturnShipment $return): array => $this->returns->reject($return));

        return min((int) $line->qty, $this->unitsOf(lineId: $line->id, statuses: self::SETTLED));
    }

    /** Whether the return being received is the last of its line: every unit of it was looked at, on the shelf or not. The line is locked by the caller. */
    public function settlesTheLine(ReturnShipment $return, object $line): bool
    {
        return $this->waitForALook()
            && $this->unitsOf(lineId: $line->id, statuses: self::SETTLED) + (int) $return->qty >= (int) $line->qty;
    }

    private function openFor(object $line, int $units): void
    {
        $order = DB::table('orders')->where('id', $line->order_id)->first(['seller_is', 'seller_id']);
        $earlier = ReturnShipment::where('order_details_id', $line->id)->count();

        $this->returns->authorize(data: [
            'reference' => 'RMA-O' . $line->order_id . '-' . $line->id . '-' . ($earlier + 1),
            'order_id' => $line->order_id,
            'order_details_id' => $line->id,
            'product_id' => $line->product_id,
            'seller_id' => $order?->seller_is === 'seller' ? $order->seller_id : null,
            'qty' => $units,
            'restock' => false,
        ], byType: self::OPENED_BY);
    }

    /** The returns a status opened for this line and nobody received yet. */
    private function waitingFor(object $line): Builder
    {
        return ReturnShipment::where('order_details_id', $line->id)->where('created_by_type', self::OPENED_BY)->whereIn('status', self::OPEN);
    }

    /** A file has nothing to look at. */
    private function isSomethingToHold(object $line): bool
    {
        $sold = json_decode((string) ($line->product_details ?? ''), true);
        $type = $sold['product_type'] ?? DB::table('products')->where('id', $line->product_id)->value('product_type');

        return ($type ?? 'physical') === 'physical';
    }

    /** @param list<string> $statuses */
    private function unitsOf(int|string $lineId, array $statuses): int
    {
        return (int) DB::table('return_shipments')->where('order_details_id', $lineId)->whereIn('status', $statuses)->sum('qty');
    }
}
