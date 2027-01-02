<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\ConditionOfReturnedGoods;
use App\Models\CarrierParcelStep;
use App\Models\CarrierReturnedUnit;
use App\Models\Order;
use App\Models\ReturnShipment;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Marketplace\ReturnLogisticsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The goods a company brings back wait as returns of the shop (`return_shipments`) until somebody has looked at them, and go on the shelf only through there.
 * A seal that is broken, a damage or a day that has passed keeps them off it, whatever the company writes of its own stock.
 */
class GoodsComingBack
{
    public function __construct(private readonly ReturnLogisticsService $returns)
    {
    }

    /** Opens one waiting return for each line. Called once for a step, by whoever settled it, under its lock. */
    public function expect(CarrierParcelStep $step): void
    {
        if (!Schema::hasTable('return_shipments')) {
            return;
        }
        $order = Order::find($step->order_id);
        $lines = DB::table('order_details')->whereIn('id', array_keys($step->units ?? []))->pluck('product_id', 'id');
        foreach ($step->units ?? [] as $lineId => $quantity) {
            $this->returns->authorize([
                'reference' => self::referenceOf($step, (int) $lineId), 'order_id' => $step->order_id, 'order_details_id' => (int) $lineId, 'product_id' => $lines[$lineId] ?? null,
                'seller_id' => $order?->seller_is === 'seller' ? $order->seller_id : null, 'qty' => $quantity, 'reason' => $step->note, 'restock' => false,
            ], by: $step->asked_by);
        }
    }

    /** Nobody brings them after all. @return bool false where somebody has had them in hand already */
    public function noLonger(CarrierParcelStep $step, string $because): bool
    {
        if (CarrierReturnedUnit::where('carrier_parcel_step_id', $step->id)->exists()) {
            return false;
        }
        $references = array_map(static fn (int $lineId): string => self::referenceOf($step, $lineId), array_keys($step->units ?? []));
        $waiting = Schema::hasTable('return_shipments') ? ReturnShipment::whereIn('reference', $references)->lockForUpdate()->get()->filter->isOpen() : collect();
        $waiting->each(fn (ReturnShipment $return) => $this->returns->close($return, $because));

        return true;
    }

    /**
     * What somebody saw of one line that came back, each unit once.
     *
     * @param array<string, int> $seen units by {@see ConditionOfReturnedGoods}; together they are all units of the line that were brought back
     *
     * @throws NotDone
     */
    public function look(CarrierParcelStep $step, int $lineId, array $seen, ?string $note, ?int $by): void
    {
        $seen = array_filter($seen, static fn (int $quantity): bool => $quantity !== 0);
        DB::transaction(function () use ($step, $lineId, $seen, $note, $by): void {
            $step = CarrierParcelStep::whereKey($step->id)->lockForUpdate()->firstOrFail();
            $came = (int) (($step->units ?? [])[$lineId] ?? 0);
            if ($came === 0 || min($seen ?: [0]) <= 0 || array_sum($seen) !== $came) {
                throw new NotDone(translate('say_of_every_unit_that_came_back_how_it_is'));
            }
            if (CarrierReturnedUnit::where('carrier_parcel_step_id', $step->id)->where('order_detail_id', $lineId)->exists()) {
                throw new NotDone(translate('this_is_settled_already'));
            }
            $waiting = Schema::hasTable('return_shipments') ? ReturnShipment::where('reference', self::referenceOf($step, $lineId))->lockForUpdate()->first() : null;
            if ($waiting !== null && !$waiting->isOpen()) {
                throw new NotDone(translate('this_is_settled_already'));
            }
            foreach ($seen as $condition => $quantity) {
                $condition = ConditionOfReturnedGoods::from($condition);
                $return = $waiting === null ? null : $this->partOf($waiting, $quantity, $condition);
                if ($return !== null) {
                    $settled = $condition === ConditionOfReturnedGoods::Missing
                        ? $this->returns->reject($return, translate($condition->labelKey()))
                        : $this->returns->receive($return, by: $by, isFitForSale: $condition->mayBeSoldAgain(), note: trim(translate($condition->labelKey()) . ' ' . $note));
                    $settled['ok'] || throw new NotDone(translate($settled['reason'] ?? 'this_is_settled_already'));
                }
                CarrierReturnedUnit::create([
                    'carrier_parcel_step_id' => $step->id, 'provider_fulfillment_id' => $step->provider_fulfillment_id, 'order_detail_id' => $lineId, 'quantity' => $quantity,
                    'condition' => $condition, 'return_shipment_id' => $return?->id, 'note' => $note, 'seen_by' => $by, 'seen_at' => now(),
                ]);
            }
        });
    }

    /** The waiting return itself where all of it is in one condition, and a part taken out of it where it is not. */
    private function partOf(ReturnShipment $waiting, int $quantity, ConditionOfReturnedGoods $condition): ReturnShipment
    {
        if ($waiting->qty === $quantity) {
            return $waiting;
        }
        $waiting->update(['qty' => $waiting->qty - $quantity]);

        return $this->returns->authorize([
            'reference' => $waiting->reference . '-' . $condition->value, 'qty' => $quantity, 'restock' => false,
        ] + $waiting->only(['order_id', 'order_details_id', 'product_id', 'seller_id', 'reason']), by: $waiting->created_by);
    }

    private static function referenceOf(CarrierParcelStep $step, int $lineId): string
    {
        return 'CP-' . $step->id . '-' . $lineId;
    }
}
