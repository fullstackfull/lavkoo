<?php

namespace App\Services\Geography\Address;

use App\Enums\Address\AddressAbility;
use App\Enums\Address\CarrierPlaceNeed;
use App\Enums\Geography\PlaceService;
use App\Models\AddressCity;
use App\Models\ProviderCityAlias;
use App\Models\ProviderProductMapping;
use App\Services\Address\AddressSchema;
use App\Services\Address\LegacyCityMatcher;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ArabicText;
use App\Services\Fulfillment\Support\ProviderRouteSupport;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Data\PlaceAsked;
use App\Services\Geography\Matching\PlacesForCarriers;
use App\Services\Shipping\ShippingRefusal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a carrier takes a parcel to a place, in four answers: it does, it does not, a person has to link the place first, or nobody knows. Only the first
 * lets a customer pay. Nothing here calls a carrier.
 */
class DeliveryCoverage
{
    public function __construct(
        private readonly ResolvesPlacesForCarriers $places,
        private readonly CarrierPlacesOfTheStandingLinks $standingLinks,
        private readonly LegacyCityMatcher $writtenCities,
        private readonly ProviderRegistry $carriers,
        private readonly ProviderConnectionManager $connections,
    ) {
    }

    public static function isOn(): bool
    {
        return AddressAbilities::isOn(AddressAbility::CoverageInFourAnswers);
    }

    public function answer(string $carrier, string $source, string $destination, PlaceAsked $place): PlaceService
    {
        if (!ProviderRouteSupport::serves($carrier, $source, $destination)) {
            return PlaceService::NotServed;
        }

        return match (CarrierPlaceNeed::of($carrier)) {
            CarrierPlaceNeed::Country => PlaceService::Served,
            CarrierPlaceNeed::WrittenCity => $place->cityId !== null || $place->city !== null ? PlaceService::Served : PlaceService::Unknown,
            CarrierPlaceNeed::LinkedPlace => $this->ofALinkedPlace(carrier: $carrier, source: $source, destination: $destination, place: $place),
        };
    }

    public static function refusalOf(PlaceService $service): ?string
    {
        return match ($service) {
            PlaceService::Served => null,
            PlaceService::NotServed => ShippingRefusal::NO_CARRIER_SERVES_THIS_CITY,
            PlaceService::NeedsLink => ShippingRefusal::PLACE_IS_NOT_LINKED,
            PlaceService::Unknown => ShippingRefusal::DELIVERY_IS_NOT_CONFIRMED,
        };
    }

    /**
     * The other carriers that hold all these goods and take a parcel to this place. A carrier without the goods is no way out for a customer.
     *
     * @param Collection<int, object> $lines the goods of one parcel
     * @param list<string> $except
     * @return list<string> their codes
     */
    public function othersFor(Collection $lines, string $source, string $destination, PlaceAsked $place, array $except): array
    {
        $productIds = $lines->pluck('product_id')->unique()->values()->all();
        if ($productIds === [] || !Schema::hasTable('provider_product_mappings')) {
            return [];
        }

        $others = [];
        foreach ($this->carriers->identities() as $identity) {
            $code = $identity->code();
            if (in_array($code, $except, true) || !$this->connections->canCall($identity, $source)) {
                continue;
            }

            $held = ProviderProductMapping::query()->approved()->where('provider', $code)->whereIn('product_id', $productIds)->distinct()->count('product_id');
            if ($held === count($productIds) && !$this->isTooHeavy(carrier: $code, lines: $lines)
                && $this->answer(carrier: $code, source: $source, destination: $destination, place: $place) === PlaceService::Served) {
                $others[] = $code;
            }
        }

        return $others;
    }

    /**
     * Whether these goods are over the heaviest parcel of the carrier's contract. Without a written limit nothing is judged; with one, goods nobody weighed are
     * not confirmed either.
     *
     * @param Collection<int, object> $lines
     */
    public function isTooHeavy(string $carrier, Collection $lines): bool
    {
        $limit = config("address_coverage.carriers.{$carrier}.max_weight_grams");
        if ($limit === null) {
            return false;
        }

        $isNotWeighed = $lines->contains(static fn (object $line): bool => (int) ($line->weight_grams ?? 0) < 1);

        return $isNotWeighed || $lines->sum(static fn (object $line): int => (int) $line->weight_grams * (int) $line->quantity) > (int) $limit;
    }

    private function ofALinkedPlace(string $carrier, string $source, string $destination, PlaceAsked $place): PlaceService
    {
        if (!AddressSchema::mastersReady()) {
            return PlaceService::Unknown;
        }

        if ($place->cityId === null) {
            return $place->directoryId !== null
                ? $this->ofAPlaceOfTheDirectory(carrier: $carrier, source: $source, destination: $destination, directoryId: $place->directoryId)
                : $this->ofAWrittenCity(carrier: $carrier, source: $source, destination: $destination, place: $place);
        }

        if (!AddressCity::query()->whereKey($place->cityId)->exists()) {
            return PlaceService::Unknown;
        }

        return $this->ofACity(carrier: $carrier, source: $source, destination: $destination, cityId: $place->cityId);
    }

    /** The links by account and service where the shop works with them, and until then the ones that stand, which know one list for each carrier. */
    private function ofACity(string $carrier, string $source, string $destination, int $cityId): PlaceService
    {
        $scope = $this->scopeOf(carrier: $carrier, source: $source, destination: $destination);
        $answer = $this->places->resolve(scope: $scope, placeId: $cityId);

        return $answer->reason === PlacesForCarriers::SWITCHED_OFF ? $this->standingLinks->resolve(scope: $scope, placeId: $cityId)->service : $answer->service;
    }

    /**
     * The carriers are linked to the cities of the list that stands, so a place of the directory is asked about by the one city of that list it was led to, or
     * the one the place above it was. A number of the directory is never given to them as a city's.
     */
    private function ofAPlaceOfTheDirectory(string $carrier, string $source, string $destination, int $directoryId): PlaceService
    {
        $path = (string) DB::table('geo_places')->where('id', $directoryId)->where('country_code', $destination)->value('path');
        foreach ([$directoryId, ...array_reverse(array_map(intval(...), array_filter(explode('/', $path))))] as $placeId) {
            $cityIds = DB::table('geo_legacy_places')->where('kind', 'city')->where('place_id', $placeId)->pluck('legacy_id');
            if ($cityIds->isNotEmpty()) {
                return $cityIds->count() === 1 ? $this->ofACity(carrier: $carrier, source: $source, destination: $destination, cityId: (int) $cityIds->first()) : PlaceService::NeedsLink;
            }
        }

        return PlaceService::NeedsLink;
    }

    /** An old address names its city in words: what a person decided about the words comes first, then the one city of ours they can mean. */
    private function ofAWrittenCity(string $carrier, string $source, string $destination, PlaceAsked $place): PlaceService
    {
        $words = ArabicText::normalize($place->city);
        if ($words === '') {
            return PlaceService::Unknown;
        }

        if (Schema::hasTable('provider_city_aliases') && ProviderCityAlias::query()->where('provider', $carrier)->where('alias', $words)->exists()) {
            return PlaceService::Served;
        }

        $match = $this->writtenCities->match(cityText: $place->city, regionText: $place->region);

        return $match->matched() && $match->city !== null
            ? $this->ofACity(carrier: $carrier, source: $source, destination: $destination, cityId: (int) $match->city->id)
            : PlaceService::Unknown;
    }

    private function scopeOf(string $carrier, string $source, string $destination): CarrierScope
    {
        $identity = $this->carriers->identity($carrier);

        return new CarrierScope(
            carrier: $carrier,
            accountId: $identity === null ? 0 : (int) $this->connections->accountIdFor($identity, $source),
            environment: $this->connections->mode()->value,
            country: $destination,
            originCountry: $source,
        );
    }
}
