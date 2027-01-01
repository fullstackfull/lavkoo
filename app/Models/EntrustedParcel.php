<?php

namespace App\Models;

use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What Bosta or Flextock has to know of a parcel: whose number is whose, where it goes in their words, and how far its booking is. It stands beside the shared
 * book ({@see CarrierParcel}), which has the goods, the money and the decision.
 */
class EntrustedParcel extends Model
{
    public const NONE = 'none';
    /** Asked for, and not yet known to be done: looked for before it is ever asked again. */
    public const ASKED = 'asked';
    public const MADE = 'made';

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

    /** The units of the shared book, each with the SKU its company knows it by where the goods stand there. */
    public function units(): HasMany
    {
        return $this->hasMany(CarrierParcelUnit::class, 'provider_fulfillment_id', 'provider_fulfillment_id')
            ->leftJoin('entrusted_parcel_units as theirs', static fn (JoinClause $same) => $same
                ->on('theirs.provider_fulfillment_id', '=', 'carrier_parcel_units.provider_fulfillment_id')->on('theirs.order_detail_id', '=', 'carrier_parcel_units.order_detail_id'))
            ->select(['carrier_parcel_units.*', 'theirs.company_sku'])->orderBy('carrier_parcel_units.id');
    }

    /** One worker moves it on, and only from where it stands: false where another was first. */
    public function step(string $from, string $to): bool
    {
        $moved = DB::transaction(function () use ($from, $to): bool {
            $moved = self::whereKey($this->id)->where('state', $from)->update(['state' => $to]) === 1;
            $moved && $this->tellTheBook($to);

            return $moved;
        });
        $this->refresh();

        return $moved;
    }

    /** @param array<string, mixed> $known what the company shows of it */
    public function isThere(array $known): void
    {
        DB::transaction(function () use ($known): void {
            $wasKnown = $this->state === self::MADE;
            $this->update($known + ['state' => self::MADE]);
            $wasKnown || $this->tellTheBook(self::MADE);
        });
    }

    /** Asked for and not answered, it may be there, and its units are nobody else's. */
    private function tellTheBook(string $state): void
    {
        CarrierParcel::noteWhetherItMayBeThere((int) $this->provider_fulfillment_id, $state === self::ASKED);
    }
}
