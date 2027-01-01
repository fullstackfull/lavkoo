<?php

namespace App\Models;

use App\Enums\Fulfillment\StateOfAnAsk;
use App\Enums\Fulfillment\StepOfAParcel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing that was asked of a company for a parcel, or that the company told of it. */
class CarrierParcelStep extends Model
{
    protected $table = 'carrier_parcel_steps';

    protected $guarded = [];

    protected $casts = [
        'kind' => StepOfAParcel::class,
        'state' => StateOfAnAsk::class,
        'units' => 'array',
        'wanted_on' => 'date',
        'by_hand' => 'boolean',
        'happened_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function returnedUnits(): HasMany
    {
        return $this->hasMany(CarrierReturnedUnit::class, 'carrier_parcel_step_id');
    }
}
