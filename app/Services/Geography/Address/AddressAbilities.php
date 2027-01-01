<?php

namespace App\Services\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Models\BusinessSetting;
use App\Services\Address\AddressSchema;
use App\Services\AuditLogger;
use App\Services\Shipping\CrossBorderPolicy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;

/** Which of the abilities of the address are switched on in this shop, and the one place that switches them. */
class AddressAbilities
{
    public const PROPOSALS_TABLE = 'address_place_proposals';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /** What a person chose in the panel, whether or not it can be in force. A shop whose settings cannot be read yet has chosen nothing. */
    public static function chosen(AddressAbility $ability): bool
    {
        try {
            return (int) getWebConfig(name: $ability->value) === 1;
        } catch (QueryException) {
            return false;
        }
    }

    /** The form rests on the lists of the structured address, so it is in force only while that is: `unified_address_mode` keeps its meaning. */
    public static function isOn(AddressAbility $ability): bool
    {
        return self::chosen($ability) && match ($ability) {
            AddressAbility::PlacesForm => AddressSchema::enabled(),
            AddressAbility::MissingPlaces => AddressSchema::enabled() && self::chosen(AddressAbility::PlacesForm) && Schema::hasTable(self::PROPOSALS_TABLE),
            AddressAbility::DeliveryOutsideMarkets, AddressAbility::CoverageInFourAnswers => true,
        };
    }

    public function switch(AddressAbility $ability, bool $on): void
    {
        $was = self::chosen($ability);
        if ($was === $on) {
            return;
        }

        BusinessSetting::query()->updateOrCreate(['type' => $ability->value], ['value' => $on ? '1' : '0']);
        clearWebConfigCacheKeys();
        CrossBorderPolicy::forget();
        $this->audit->record(action: 'address.ability_switched', before: [$ability->value => $was], after: [$ability->value => $on]);
    }
}
