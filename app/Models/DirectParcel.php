<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What a carrier without a platform between, or one that is worked with by hand, has to know of a parcel: on which account, under which service and waybill, and
 * how far its booking is. It stands beside the shared book ({@see CarrierParcel}), which has the goods and the decision. Goods on their way back have no
 * shipment of their own and name the step that asked for them.
 */
class DirectParcel extends Model
{
    public const DELIVERY = 'delivery';
    public const RETURN = 'return';

    /** Booked by our own connection to the carrier. */
    public const DIRECT = 'direct';
    /** Booked by a person outside, and brought back here in a file. */
    public const BY_HAND = 'by_hand';

    public const NONE = 'none';
    /** Asked for, and not yet known to be done: looked for before it is ever asked again. */
    public const ASKED = 'asked';
    public const MADE = 'made';

    protected $table = 'direct_parcels';

    protected $guarded = ['id'];

    protected $casts = [
        'weight_kg' => 'float', 'volumetric_kg' => 'float', 'charged_kg' => 'float', 'length_cm' => 'float', 'width_cm' => 'float', 'height_cm' => 'float',
        'customs_value' => 'float', 'price' => 'float', 'price_tax' => 'float', 'price_to_review' => 'float', 'price_parts' => 'array', 'priced_at' => 'datetime', 'status_at' => 'datetime',
    ];

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function returnStep(): BelongsTo
    {
        return $this->belongsTo(CarrierParcelStep::class, 'carrier_parcel_step_id');
    }

    /** @return Collection<int, object{quantity: int, title: string}> by order line: what is in it, out of the shared book */
    public function goods(): Collection
    {
        $comingBack = $this->isReturn() ? $this->returnStep->units : null;
        $shipmentId = $this->isReturn() ? $this->returnStep->provider_fulfillment_id : $this->provider_fulfillment_id;

        return CarrierParcelUnit::where('provider_fulfillment_id', $shipmentId)->orderBy('id')->get()
            ->when($comingBack !== null, static fn (Collection $units): Collection => $units->whereIn('order_detail_id', array_keys($comingBack)))
            ->mapWithKeys(static fn (CarrierParcelUnit $unit): array => [(int) $unit->order_detail_id => (object) ['quantity' => (int) ($comingBack[$unit->order_detail_id] ?? $unit->quantity), 'title' => $unit->title]]);
    }

    public function isReturn(): bool
    {
        return $this->direction === self::RETURN;
    }

    /** One worker moves a step on, and only from where it stands: false where another was first. */
    public function step(string $column, string $from, string $to): bool
    {
        $moved = DB::transaction(function () use ($column, $from, $to): bool {
            $moved = self::whereKey($this->id)->where($column, $from)->update([$column => $to]) === 1;
            $moved && $column === 'booking_state' && $this->tellTheBook($to);

            return $moved;
        });
        $this->refresh();

        return $moved;
    }

    /** @param array<string, mixed> $known the waybill and what the company said with it */
    public function isMade(array $known): void
    {
        DB::transaction(function () use ($known): void {
            $this->update($known + ['booking_state' => self::MADE, 'number_state' => self::MADE]);
            $this->tellTheBook(self::MADE);
        });
    }

    /** Asked for and not answered, it may be there, and its units are nobody else's. */
    private function tellTheBook(string $state): void
    {
        $this->isReturn() || CarrierParcel::noteWhetherItMayBeThere((int) $this->provider_fulfillment_id, $state === self::ASKED);
    }
}
