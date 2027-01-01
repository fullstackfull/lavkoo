<?php

namespace App\Models;

use App\Enums\Fulfillment\OwnerOfTheCount;
use App\Enums\Fulfillment\PatternOfAPlace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A place a shipping company takes parcels from, or holds goods of the shop in, with the code the company knows it by. */
class CarrierPlace extends Model
{
    protected $table = 'carrier_places';

    protected $guarded = [];

    protected $casts = [
        'pattern' => PatternOfAPlace::class,
        'owner' => OwnerOfTheCount::class,
        'warehouse_id' => 'integer',
        'inventory_location_id' => 'integer',
        'contract_from' => 'date',
        'contract_until' => 'date',
        'contract_proved_at' => 'datetime',
        'is_active' => 'boolean',
        'updated_by' => 'integer',
    ];

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InventoryLocation::class, 'inventory_location_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }
}
