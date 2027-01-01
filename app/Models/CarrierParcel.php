<?php

namespace App\Models;

use App\Models\Concerns\StaysAsItWasBooked;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a parcel of the shop's own goods was decided to be: whose account, which service, from where, at what price, and why. */
class CarrierParcel extends Model
{
    use StaysAsItWasBooked;

    public const DIRECT = 'direct';

    public const THROUGH_A_PLATFORM = 'platform';

    protected $table = 'carrier_parcels';

    protected $guarded = ['id'];

    protected $casts = [
        'provider_fulfillment_id' => 'integer',
        'order_id' => 'integer',
        'replaces_fulfillment_id' => 'integer',
        'price_is_estimate' => 'boolean',
        'may_be_there' => 'boolean',
        'promised_on' => 'date',
        'decided_at' => 'datetime',
        'made_by' => 'integer',
    ];

    /** Was the company asked for this parcel, with nobody knowing yet what became of it? Then it changes no more, and its units are nobody else's. */
    public static function mayBeThere(int $shipmentId): bool
    {
        return self::query()->where('provider_fulfillment_id', $shipmentId)->where('may_be_there', true)->exists();
    }

    /** Written by the connector with the step of its booking. It is no part of what was decided. */
    public static function noteWhetherItMayBeThere(int $shipmentId, bool $mayBe): void
    {
        self::query()->where('provider_fulfillment_id', $shipmentId)->update(['may_be_there' => $mayBe]);
    }

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(CarrierParcelUnit::class, 'provider_fulfillment_id', 'provider_fulfillment_id');
    }
}
