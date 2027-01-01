<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** How many units of one sku stood in a place of a company on one day, by its last count of that day. A day nobody counted has no row. */
class CarrierStockDay extends Model
{
    protected $table = 'carrier_stock_days';

    protected $guarded = [];

    protected $casts = ['units' => 'integer'];

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
