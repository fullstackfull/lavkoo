<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A thing in the list of a shipping company, as the company wrote it. */
class CarrierListedGood extends Model
{
    protected $table = 'carrier_listed_goods';

    protected $guarded = [];

    protected $casts = [
        'seen_at' => 'datetime',
    ];

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
