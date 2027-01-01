<?php

namespace App\Models;

use App\Enums\Fulfillment\StateOfAnAsk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One count of the shop that was told to a shipping company, and what it answered. */
class CarrierStockWrite extends Model
{
    protected $table = 'carrier_stock_writes';

    protected $guarded = [];

    protected $casts = [
        'carrier_place_id' => 'integer',
        'product_id' => 'integer',
        'units' => 'integer',
        'units_before' => 'integer',
        'state' => StateOfAnAsk::class,
        'sent_at' => 'datetime',
        'settled_at' => 'datetime',
        'asked_by' => 'integer',
    ];

    public function place(): BelongsTo
    {
        return $this->belongsTo(CarrierPlace::class, 'carrier_place_id');
    }
}
