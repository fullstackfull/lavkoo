<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * No new attempt is started at this gateway until the stop is lifted. What was started is read, settled and given back as before.
 *
 * @property string $gateway
 * @property string $market empty for the whole shop
 */
class PaymentGatewayStop extends Model
{
    protected $table = 'payment_gateway_stops';

    protected $guarded = ['id'];

    protected $casts = ['stopped_at' => 'datetime', 'lifted_at' => 'datetime'];

    /** @param Builder<self> $query */
    public function scopeStanding(Builder $query, string $market): void
    {
        $query->whereNull('lifted_at')->whereIn('market', ['', $market]);
    }
}
