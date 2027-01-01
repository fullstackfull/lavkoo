<?php

namespace App\Models;

use App\Enums\Fulfillment\StateOfAnAsk;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Goods sent to a place of a shipping company, or asked to leave it. That it was asked for does not say that anything arrived. */
class CarrierGoodsSent extends Model
{
    protected $table = 'carrier_goods_sent';

    protected $guarded = [];

    protected $casts = [
        'carrier_place_id' => 'integer',
        'expected_on' => 'date',
        'state' => StateOfAnAsk::class,
        'sent_at' => 'datetime',
        'closed_at' => 'datetime',
        'asked_by' => 'integer',
        'closed_by' => 'integer',
    ];

    public const IN = 'in';

    public const OUT = 'out';

    public function place(): BelongsTo
    {
        return $this->belongsTo(CarrierPlace::class, 'carrier_place_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CarrierGoodsSentLine::class, 'carrier_goods_sent_id');
    }
}
