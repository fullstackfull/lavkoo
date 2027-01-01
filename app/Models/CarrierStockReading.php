<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/** What a shipping company said it holds of one sku, in one place or in all of them, and when it was asked. */
class CarrierStockReading extends Model
{
    protected $table = 'carrier_stock_readings';

    protected $guarded = [];

    protected $casts = [
        'on_hand' => 'integer',
        'forecasted' => 'integer',
    ];

    /** Of one place. */
    public const PLACE = 'place';

    /** Of the whole account: only to compare with, and never added to the places. */
    public const EVERYWHERE = 'everywhere';

    protected function readAt(): Attribute
    {
        return Attribute::make(
            get: static fn (?string $value): ?Carbon => $value === null ? null : Carbon::parse($value),
            set: static fn (mixed $value): ?string => $value === null ? null : Carbon::parse($value)->format('Y-m-d H:i:s.v'),
        );
    }

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
