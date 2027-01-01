<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Models\CarrierGood;
use App\Models\CarrierPlace;
use App\Models\CarrierStockReading;
use App\Models\CarrierStockWrite;
use App\Models\InventoryLocationBalance;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Tells a shipping company how many of a thing stand in a place, where the shop's count is the true one.
 *
 * It says what the count IS and never what to add, so the same count told twice is the same count. What got no answer stays open and stops every other change
 * of that thing in that place until a reading, or a person, says what became of it.
 */
class CountsToldToACarrier
{
    public function __construct(
        private readonly CarrierDesks $desks,
        private readonly StockPlaces $places,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @throws NotDone */
    public function tell(CarrierPlace $place, int $productId, string $variantKey, int $units, ?int $by): CarrierStockWrite
    {
        $desk = $this->desks->mustBeOn($place->provider, $place->account_key, 'writes_stock');
        $this->places->mustBeStorage($place);
        if ($desk->has_a_warehouse_system !== true) {
            throw new NotDone(translate('the_company_has_not_said_that_this_account_has_a_warehouse_system'));
        }
        if ($this->places->ownerOf($place, $productId, $variantKey) !== OwnerOfTheCount::Shop) {
            throw new NotDone(translate('the_count_of_the_carrier_is_the_true_one_here'));
        }
        if ($units < 0) {
            throw new NotDone(translate('a_count_is_never_below_zero'));
        }
        $good = CarrierGood::query()->ofAccount($place->provider, $place->account_key)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where('state', CarrierGood::MATCHED)->first() ?? throw new NotDone(translate('match_this_product_with_the_list_of_the_carrier_first'));

        $before = CarrierStockReading::query()->ofAccount($place->provider, $place->account_key)->where('scope', CarrierStockReading::PLACE)
            ->where('place_code', $place->place_code)->where('sku', $good->sku)->first();
        $last = CarrierStockWrite::query()->where('carrier_place_id', $place->id)->where('product_id', $productId)->where('variant_key', $variantKey)
            ->where('state', StateOfAnAsk::Done)->latest('id')->first();
        $isReadSince = $last !== null && $before?->read_at !== null && $before->read_at->gt($last->sent_at);
        if ($last !== null && $last->units === $units && (!$isReadSince || $before->on_hand === $units)) {
            return $last;
        }

        $write = $this->open($place, $good, $units, $before?->on_hand, $by);
        $answer = $this->desks->goods($place->provider)->setStock($this->desks->account($place->provider, $place->account_key), $place->place_code, $good->sku, $units);
        $write->fill([
            'state' => $answer->state, 'transaction_id' => $answer->reference, 'answer' => $answer->message,
            'open_key' => $answer->state->isOpen() ? $write->open_key : null, 'settled_at' => $answer->state->isOpen() ? null : now(),
        ])->save();
        $this->audit->record(action: 'carrier_stock.told', subject: $write, after: $write->getAttributes());

        return $write;
    }

    /** A person looked at the company's own pages and says whether the change was made there. */
    public function settle(CarrierStockWrite $write, bool $wasDone, ?int $by): void
    {
        $isSettled = CarrierStockWrite::query()->whereKey($write->id)->where('state', StateOfAnAsk::Unknown)
            ->update(['state' => $wasDone ? StateOfAnAsk::Done : StateOfAnAsk::Refused, 'open_key' => null, 'settled_at' => now()]);
        $isSettled === 1 || throw new NotDone(translate('this_is_settled_already'));
        $this->audit->record(action: 'carrier_stock.settled', subject: $write, after: ['was_done' => $wasDone, 'by' => $by]);
    }

    /** The row is there before the call leaves, so a call that is cut off in the middle leaves its trace and is not made again. */
    private function open(CarrierPlace $place, CarrierGood $good, int $units, ?int $before, ?int $by): CarrierStockWrite
    {
        try {
            return DB::transaction(function () use ($place, $good, $units, $before, $by): CarrierStockWrite {
                $write = CarrierStockWrite::query()->create([
                    'carrier_place_id' => $place->id, 'product_id' => $good->product_id, 'variant_key' => $good->variant_key, 'sku' => $good->sku, 'units' => $units,
                    'units_before' => $before, 'state' => StateOfAnAsk::Unknown, 'open_key' => implode('|', [$place->id, $good->product_id, hash('sha256', $good->variant_key)]),
                    'sent_at' => now(), 'asked_by' => $by,
                ]);
                InventoryLocationBalance::query()->updateOrCreate(
                    ['location_id' => $place->inventory_location_id, 'sku' => $good->sku, 'variant_key' => $good->variant_key],
                    ['product_id' => $good->product_id, 'available' => $units, 'total' => $units, 'quality' => InventoryLocationBalance::CONFIRMED, 'source_synced_at' => now()],
                );

                return $write;
            });
        } catch (UniqueConstraintViolationException) {
            throw new NotDone(translate('a_change_of_this_count_has_no_answer_yet_read_the_stock_first'));
        }
    }
}
