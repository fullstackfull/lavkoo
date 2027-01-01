<?php

namespace App\Models;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use App\Services\Fulfillment\OwnGoods\CarrierParcelSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** One thing that was asked of a company for a parcel, or that the company told of it. */
class CarrierParcelStep extends Model
{
    protected $table = 'carrier_parcel_steps';

    protected $guarded = [];

    protected $casts = [
        'kind' => StepOfAParcel::class,
        'state' => StateOfAnAsk::class,
        'units' => 'array',
        'cash' => 'float',
        'wanted_on' => 'date',
        'by_hand' => 'boolean',
        'happened_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    /** @return Collection<int, self> what companies were asked to collect of an order without bringing goods for it, answered or not */
    public static function thatCollect(int $orderId): Collection
    {
        return !CarrierParcelSchema::ready() ? collect() : self::query()->where('order_id', $orderId)->where('kind', StepOfAParcel::CollectCash->value)->where('state', '!=', StateOfAnAsk::Refused->value)->get();
    }

    public static function cashAskedFor(int $orderId): float
    {
        return (float) self::thatCollect($orderId)->sum('cash');
    }

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function returnedUnits(): HasMany
    {
        return $this->hasMany(CarrierReturnedUnit::class, 'carrier_parcel_step_id');
    }
}
