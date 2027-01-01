<?php

namespace App\Models;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * One way Bosta or Flextock goes for a parcel it has brought: to take goods back, to change them, or to collect cash. What was asked and whether it is known
 * to be done is the step of the shared book; here is what only the company says of it.
 */
class EntrustedErrand extends Model
{
    protected $table = 'entrusted_errands';

    protected $guarded = ['id'];

    protected $casts = ['status' => FulfillmentStatus::class, 'status_read_at' => 'datetime'];

    public function step(): BelongsTo
    {
        return $this->belongsTo(CarrierParcelStep::class, 'carrier_parcel_step_id');
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(EntrustedParcel::class, 'provider_fulfillment_id', 'provider_fulfillment_id');
    }

    public function kind(): StepOfAParcel
    {
        return $this->step->kind;
    }

    public function isRefused(): bool
    {
        return $this->step->state === StateOfAnAsk::Refused;
    }

    /** @return Collection<int, object{order_detail_id: int, sku: string, quantity: int}> what goes back; in an exchange the same goes out again */
    public function goods(): Collection
    {
        $units = $this->step->units ?? [];

        return $this->parcel->units->whereIn('order_detail_id', array_keys($units))->map(static fn (CarrierParcelUnit $unit): object => (object) [
            'order_detail_id' => (int) $unit->order_detail_id, 'sku' => $unit->company_sku ?? $unit->sku, 'quantity' => (int) $units[$unit->order_detail_id],
        ])->values()->toBase();
    }
}
