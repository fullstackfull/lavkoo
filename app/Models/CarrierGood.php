<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What a shipping company calls a product of the shop, or one variant of it. */
class CarrierGood extends Model
{
    protected $table = 'carrier_goods';

    protected $guarded = [];

    protected $casts = [
        'product_id' => 'integer',
        'updated_by' => 'integer',
    ];

    public const SUGGESTED = 'suggested';

    public const MATCHED = 'matched';

    /** Asked to be made there; whether it was is not known yet. */
    public const ASKED = 'asked';

    public const REFUSED = 'refused';

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
