<?php

namespace App\Models;

use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

/** What a parcel a company takes directly needs beside its `provider_fulfillments` row: whose number is whose, where it goes in their words, and how far its booking is. */
class EntrustedParcel extends Model
{
    public const NONE = 'none';
    /** Asked for, and not yet known to be done: looked for before it is ever asked again. */
    public const ASKED = 'asked';
    public const MADE = 'made';
    public const CANCELLED = 'cancelled';

    protected $table = 'entrusted_parcels';

    protected $guarded = ['id'];

    protected $casts = [
        'service' => EntrustedService::class, 'place_fields' => 'array', 'weight_kg' => 'float', 'length_cm' => 'float', 'width_cm' => 'float', 'height_cm' => 'float',
        'chargeable_kg' => 'float', 'may_be_opened' => 'boolean', 'carrier_fee' => 'float', 'status_read_at' => 'datetime', 'label_read_at' => 'datetime',
    ];

    public static function ofShipment(int $fulfillmentId): ?self
    {
        return self::where('provider_fulfillment_id', $fulfillmentId)->first();
    }

    public function fulfillment(): BelongsTo
    {
        return $this->belongsTo(ProviderFulfillment::class, 'provider_fulfillment_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(EntrustedParcelUnit::class, 'provider_fulfillment_id', 'provider_fulfillment_id')->orderBy('id');
    }

    /** One worker moves it on, and only from where it stands: false where another was first. */
    public function step(string $from, string $to): bool
    {
        $moved = self::whereKey($this->id)->where('state', $from)->update(['state' => $to]) === 1;
        $this->refresh();

        return $moved;
    }
}
