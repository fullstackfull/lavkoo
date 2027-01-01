<?php

namespace App\Models;

use App\Enums\Fulfillment\StateOfAnAsk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A box parcels are packed in, by the name the shipping company knows it by. */
class CarrierBox extends Model
{
    protected $table = 'carrier_boxes';

    protected $guarded = [];

    protected $casts = [
        'state' => StateOfAnAsk::class,
    ];

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
