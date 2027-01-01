<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock location (Phase 3, Stage C).
 */
class Warehouse extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'seller_id', 'name', 'code', 'address', 'is_default', 'status', 'created_by', 'country_code', 'region_id', 'city_id', 'geo_place_id',
    ];

    protected $casts = [
        'seller_id' => 'integer',
        'is_default' => 'boolean',
        'created_by' => 'integer',
        'region_id' => 'integer',
        'city_id' => 'integer',
        'geo_place_id' => 'integer',
    ];

    public function standsIn(): BelongsTo
    {
        return $this->belongsTo(AddressCity::class, 'city_id');
    }

    public function stock(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function scopeOwnedBy($query, int|string|null $sellerId)
    {
        return $sellerId === null ? $query->whereNull('seller_id') : $query->where('seller_id', $sellerId);
    }
}
