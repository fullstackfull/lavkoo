<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A parcel given to a carrier on an account of this shop with no platform between, or by hand: by which channel, on which account, by whom it is really
 * carried, under which service and waybill, and how far its booking is. A delivery stands beside its `provider_fulfillments` row; a return has none of its
 * own and names the one it brings back.
 */
class DirectParcel extends Model
{
    public const DELIVERY = 'delivery';
    public const RETURN = 'return';

    /** Booked by our own connection to the carrier. */
    public const DIRECT = 'direct';
    /** Booked by a person outside, and brought back here in a file. */
    public const BY_HAND = 'by_hand';

    public const NONE = 'none';
    /** Asked for, and not yet known to be done: looked for before it is ever asked again. */
    public const ASKED = 'asked';
    public const MADE = 'made';

    protected $table = 'direct_parcels';

    protected $guarded = ['id'];

    protected $casts = [
        'weight_kg' => 'float', 'volumetric_kg' => 'float', 'charged_kg' => 'float', 'length_cm' => 'float', 'width_cm' => 'float', 'height_cm' => 'float',
        'customs_value' => 'float', 'price' => 'float', 'price_tax' => 'float', 'price_to_review' => 'float', 'price_parts' => 'array', 'priced_at' => 'datetime', 'status_at' => 'datetime',
    ];

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(DirectParcelUnit::class, 'direct_parcel_id');
    }

    public function isReturn(): bool
    {
        return $this->direction === self::RETURN;
    }

    /** One worker moves a step on, and only from where it stands: false where another was first. */
    public function step(string $column, string $from, string $to): bool
    {
        $moved = self::whereKey($this->id)->where($column, $from)->update([$column => $to]) === 1;
        $this->refresh();

        return $moved;
    }
}
