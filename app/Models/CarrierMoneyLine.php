<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A charge, a refund or a top-up, as a shipping company told it. */
class CarrierMoneyLine extends Model
{
    protected $table = 'carrier_money_lines';

    protected $guarded = [];

    protected $casts = [
        'provider_fulfillment_id' => 'integer',
        'order_id' => 'integer',
        'happened_at' => 'datetime',
        'told' => 'array',
    ];

    public const WALLET = 'wallet';

    public const SHIPMENT = 'shipment';

    public const EXPECTED = 'expected';

    /** Told by a file the company settles by. */
    public const STATEMENT = 'statement';

    public const CHARGE = 'charge';

    public const REFUND = 'refund';

    /** A charge the company took back in words; its refund is a line of its own, and until that is there nobody knows what it came to. */
    public const REVOKED = 'revoked';

    public const UNCLEAR = 'unclear';

    /** Money put into the wallet there: it is still the shop's, and no cost. */
    public const TOP_UP = 'top_up';

    /** Cash the company says it took at a door. It is the shop's money and no cost. */
    public const CASH = 'cash';

    /** The tax of the fees: shown beside them and booked as no cost. */
    public const TAX = 'tax';

    /** A fee that is inside a package, or that a platform takes for this company: it is a cost there, and not here a second time. */
    public const COVERED = 'covered';

    /** @param Builder<self> $query */
    public function scopeOfAccount(Builder $query, string $provider, string $accountKey): void
    {
        $query->where('provider', $provider)->where('account_key', $accountKey);
    }
}
