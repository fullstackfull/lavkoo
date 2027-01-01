<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** What a parcel sent through OTO needs beside its `provider_fulfillments` row: the carrier behind OTO, what it costs, and how far its booking is. */
class OtoParcel extends Model
{
    public const NONE = 'none';
    /** Asked for, and not yet known to be done: looked for before it is ever asked again. */
    public const ASKED = 'asked';
    public const MADE = 'made';
    public const REFUSED = 'refused';
    public const CANCELLED = 'cancelled';
    public const TWO_STEPS = 'two_steps';
    public const WITH_THE_ORDER = 'with_the_order';

    protected $table = 'oto_parcels';

    protected $guarded = ['id'];

    protected $casts = [
        'weight_kg' => 'float', 'length_cm' => 'float', 'width_cm' => 'float', 'height_cm' => 'float', 'carrier_price' => 'float', 'cash_fee' => 'float',
        'return_fee' => 'float', 'price_to_review' => 'float', 'customs_value' => 'float', 'priced_at' => 'datetime', 'price_valid_until' => 'datetime',
        'promised_on' => 'date', 'facts_read_at' => 'datetime',
    ];

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(OtoParcelUnit::class, 'provider_fulfillment_id', 'provider_fulfillment_id');
    }

    public function crossesABorder(): bool
    {
        return $this->origin_country !== $this->destination_country;
    }

    /** One worker moves a step on, and only from where it stands: false where another was first. */
    public function step(string $column, string $from, string $to): bool
    {
        $moved = self::whereKey($this->id)->where($column, $from)->update([$column => $to]) === 1;
        $this->refresh();

        return $moved;
    }
}
