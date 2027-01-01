<?php

namespace App\Services\Fulfillment\Providers\TorodPoint;

use App\Enums\Fulfillment\ProviderCode;
use App\Enums\Geography\PlaceService;
use App\Models\AddressCity;
use App\Models\ProviderCity;
use App\Models\ProviderCityAlias;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressSnapshot;
use App\Services\Address\LegacyCityMatcher;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Data\CityResolution;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\ProviderCityCountry;
use App\Services\Fulfillment\ProviderCityMappingService;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\ArabicText;
use App\Services\Fulfillment\Support\FieldMap;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderSyncRecorder;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\CarrierScopes;
use App\Services\Geography\Matching\PlacesForCarriers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Finds the Torod Point city for an order's address — exactly, or not at all.
 *
 * An address that carries one of OUR cities (its `city_id`) goes through that city's approved mapping and nothing else: a name is
 * never compared and an id of ours is never sent. An old address that only has typed text goes through an administrator's alias
 * first, then through the address system's own unique, region-consistent match to one of our cities, and then through that city's
 * mapping. Whatever cannot be settled that way is `unmapped`, `ambiguous` (several candidates) or `pending_review` (one candidate
 * waiting for a person) — the order is held, and is never sent to a "nearest" city. The region of an address is a filter, never a
 * second guess at the city.
 *
 * Until the address and mapping tables have been migrated the resolver keeps the old name matching: an alias, then a unique exact
 * match on the normalised name in the cached list. The one difference is deliberate: the address's state text is no longer tried as
 * a second city, because a region is not a guess at the city.
 *
 * Resolving only reads the local database, because the dispatcher asks while it holds a row lock.
 */
class TorodCityResolver
{
    private const PROVIDER = ProviderCode::TorodPoint->value;

    public function __construct(
        private readonly TorodLastmileClient $client,
        private readonly ProviderSyncRecorder $sync,
        private readonly TorodCityDirectory $directory,
        private readonly ProviderCityMappingService $mappings,
        private readonly LegacyCityMatcher $matcher,
        private readonly AuditLogger $audit,
        private readonly ProviderCityCountry $lists,
        private readonly ProviderConnectionManager $connections,
        private readonly PlacesForCarriers $places,
        private readonly ?ProviderAccount $account = null,
    ) {
    }

    /** The same resolver for another account, whose cities are the ones IT listed. */
    public function forAccount(ProviderAccount $account): self
    {
        return new self(
            client: $this->client->forAccount($account),
            sync: $this->sync->ofAccount($account->country),
            directory: $this->directory->forAccount($account),
            mappings: $this->mappings,
            matcher: $this->matcher,
            audit: $this->audit,
            lists: $this->lists,
            connections: $this->connections,
            places: $this->places,
            account: $account,
        );
    }

    /**
     * The ONE list of the carrier's cities a lookup for this country reads (H1-11), as `ProviderCityCountry` names them.
     *
     * A carrier that serves two countries numbers its cities from 1 in each, so the lists are kept apart and a lookup reads one of them: the
     * country's own where it has imported one, and otherwise the platform-wide list, which is what every lookup read before this existed. A
     * caller that names no country -- the mapping screen, an alias being saved -- reads the platform-wide list, as it always did.
     *
     * The ids of a list mean something only to the account that imported it. A country's OWN account therefore reads the list it imported itself
     * and no other, and until it has imported one its parcels wait; and the platform-wide account, whose parcel may be going to a country that
     * has an account of its own, does not send it by that account's ids: it reads its own list for it.
     */
    private function listOf(?string $country): string
    {
        if ($this->account !== null && !$this->account->isPlatformWide()) {
            return $this->account->country;
        }

        $list = $this->lists->listFor(provider: self::PROVIDER, country: $country);
        $isAnotherAccounts = $list !== ProviderCityCountry::PLATFORM_WIDE
            && in_array($list, $this->connections->countriesWithTheirOwnAccount(ProviderCode::TorodPoint), true);

        return $isAnotherAccounts ? ProviderCityCountry::PLATFORM_WIDE : $list;
    }

    private function cities(?string $country = null): Builder
    {
        return $this->lists->only(ProviderCity::where('provider', self::PROVIDER), $this->listOf($country));
    }

    /** @param array<array-key, mixed> $address the order's address snapshot as an array */
    public function resolveForAddress(array $address): CityResolution
    {
        $typedCity = AddressSnapshot::plain($address, 'city');
        // Where the parcel is going decides which of the carrier's city lists is read. The address's own country, not the order's market: a
        // cross-border order is sold in one country and delivered in another, and it is the delivery country whose cities the carrier lists.
        $country = AddressSnapshot::plain($address, 'country');

        if (!$this->mappings->available()) {
            $city = $this->resolve($typedCity, country: $country);

            return $city === null ? CityResolution::unmappedAsBefore($typedCity) : CityResolution::resolved(city: $city);
        }

        $cityId = (int) ($address['city_id'] ?? 0);
        if ($cityId > 0) {
            return $this->fromApprovedMapping(cityId: $cityId, cityName: AddressSnapshot::cityName($address, 'ar') ?? $typedCity, country: $country);
        }

        $normalized = ArabicText::normalize($typedCity);
        $aliased = $normalized === '' ? null : $this->fromAlias($normalized, country: $country);
        if ($aliased !== null) {
            return $aliased->missing_since === null ? CityResolution::resolved(city: $aliased) : CityResolution::providerCityMissing(cityName: $typedCity);
        }

        return $this->fromTypedCity(address: $address, typedCity: $typedCity, country: $country);
    }

    /** The cached city for a typed name: an administrator's alias, else the one city that name matches exactly. */
    public function resolve(?string $city, ?string $country = null): ?ProviderCity
    {
        $normalized = ArabicText::normalize($city);

        return $normalized === '' ? null : ($this->fromAlias($normalized, country: $country) ?? $this->fromCityList($normalized, country: $country));
    }

    /** @return array{ok: bool, count?: int, verdict?: string, reason?: ?string, error?: string} */
    public function sync(): array
    {
        return $this->mappings->available() ? $this->directory->sync() : $this->syncOnce();
    }

    /**
     * Looks for the provider's cities that are named like one of ours, and proposes the exact ones for a person to approve.
     *
     * @param bool $apply false only asks the provider and reports
     * @return array{ok: bool, error?: string, found?: int, matches?: list<string>, proposed?: ?int, applied?: bool}
     */
    public function discoverForCity(AddressCity $city, bool $apply = true): array
    {
        return $this->directory->discoverForCity(city: $city, apply: $apply);
    }

    /**
     * Remembers that an old spelling means a city the provider lists. The alias is a human routing decision, so it is audited, and it
     * is refused when it would match every address with a blank city or point at a city the provider does not list.
     *
     * @throws CityMappingRefusedException with the key of a message fit for the administrator
     */
    public function addAlias(string $alias, string $externalCityId, ?int $by = null): ProviderCityAlias
    {
        $normalized = ArabicText::normalize($alias);
        if ($normalized === '') {
            throw new CityMappingRefusedException('city_alias_spelling_empty');
        }

        $city = $this->cities()->where('external_id', $externalCityId)->first();
        if ($city === null || $city->missing_since !== null) {
            throw new CityMappingRefusedException('city_alias_city_not_listed');
        }

        $saved = ProviderCityAlias::updateOrCreate(
            ['provider' => self::PROVIDER, 'alias' => $normalized] + RowsOfAnAccount::stamp($this->listOf(null), 'provider_city_aliases'),
            ['external_city_id' => $externalCityId, 'created_by' => $by],
        );
        $this->audit->record(action: 'provider_city_alias.saved', subject: ['type' => 'provider_city_alias', 'id' => $saved->id], after: ['provider' => self::PROVIDER, 'external_city_id' => $externalCityId]);

        return $saved;
    }

    /** @return Collection<int, ProviderCity> cached cities whose name contains the query, for the mapping screen */
    public function search(string $query, int $limit = 20): Collection
    {
        $normalized = ArabicText::normalize($query);
        if ($normalized === '') {
            return collect();
        }

        return $this->cities()
            ->where(static fn ($builder) => $builder->where('normalized_ar', 'like', '%' . $normalized . '%')->orWhere('normalized_en', 'like', '%' . $normalized . '%'))
            ->orderBy('name_en')
            ->limit($limit)
            ->get();
    }

    /** An old address: only its typed text says where it goes, so its internal city must be certain before a mapping is consulted. */
    private function fromTypedCity(array $address, string $typedCity, ?string $country = null): CityResolution
    {
        if (!AddressSchema::hasCities()) {
            $listed = $this->fromCityList(ArabicText::normalize($typedCity), country: $country);

            return $listed === null ? CityResolution::unmapped(cityName: $typedCity) : CityResolution::resolved(city: $listed);
        }

        $state = $address['state'] ?? null;
        $match = $this->matcher->match(cityText: $typedCity, regionText: is_scalar($state) ? (string) $state : null);

        return $match->matched()
            ? $this->fromApprovedMapping(cityId: (int) $match->city->id, cityName: (string) $match->city->name_ar, country: $country)
            : CityResolution::unmapped(cityName: $typedCity);
    }

    private function fromApprovedMapping(int $cityId, string $cityName, ?string $country = null): CityResolution
    {
        if ($this->placeInItsScope($cityId)?->service === PlaceService::NotServed) {
            return CityResolution::notServed(cityName: $cityName, addressCityId: $cityId);
        }

        $mapping = $this->mappings->approvedFor(provider: self::PROVIDER, cityId: $cityId);
        if ($mapping !== null) {
            // An id is only an id within the list it was read from. A mapping approved on another list than the one this parcel is looked up in
            // would name whatever city happens to carry the same number there, so it is no answer until a person maps the city again.
            $city = $mapping->listOfItsCity() === $this->listOf($country) ? $this->cities($country)->where('external_id', $mapping->external_city_id)->first() : null;

            return $city !== null && $city->missing_since === null
                ? CityResolution::resolved(city: $city, addressCityId: $cityId)
                : CityResolution::providerCityMissing(cityName: $cityName, addressCityId: $cityId);
        }

        $pending = $this->mappings->pendingExternalIds(provider: self::PROVIDER, cityId: $cityId);

        return match (count($pending)) {
            0 => CityResolution::unmapped(cityName: $cityName, addressCityId: $cityId),
            1 => CityResolution::pendingReview(cityName: $cityName, addressCityId: $cityId, candidateId: $pending[0]),
            default => CityResolution::ambiguous(cityName: $cityName, addressCityId: $cityId, candidateIds: $pending),
        };
    }

    /** What the links of the scope say of the city, where the shop works with scopes: the country is the city's own and never the one somebody typed. */
    private function placeInItsScope(int $cityId): ?CarrierPlace
    {
        if (!$this->places->areWorkedWith()) {
            return null;
        }

        $accountId = $this->account?->id ?? $this->connections->accountIdFor(ProviderCode::TorodPoint);
        $country = $accountId === null ? null : AddressCity::query()->with('region')->find($cityId)?->region?->country_code;

        return $country === null ? null : $this->places->resolve(
            scope: new CarrierScope(carrier: self::PROVIDER, accountId: $accountId, environment: $this->connections->config(ProviderCode::TorodPoint)->string('environment', CarrierScopes::LIVE), country: (string) $country),
            placeId: $cityId,
        );
    }

    private function fromAlias(string $normalized, ?string $country = null): ?ProviderCity
    {
        $alias = RowsOfAnAccount::narrow(ProviderCityAlias::where('provider', self::PROVIDER), $this->listOf($country))->where('alias', $normalized)->first();

        return $alias === null ? null : $this->cities($country)->where('external_id', $alias->external_city_id)->first();
    }

    private function fromCityList(string $normalized, ?string $country = null): ?ProviderCity
    {
        $matches = $this->cities($country)
            ->where(static fn ($builder) => $builder->where('normalized_ar', $normalized)->orWhere('normalized_en', $normalized))
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    /**
     * The city list as it has always been read: one response, whatever it holds, written city by city. It runs only on a store that
     * has not migrated the tables a completeness-aware reading records itself in.
     *
     * @return array{ok: bool, count?: int, error?: string}
     */
    private function syncOnce(): array
    {
        $this->sync->attempted(self::PROVIDER, ProviderSyncRecorder::CITIES);

        $result = $this->client->cities();
        $cities = $result->ok() && $result->json !== null ? FieldMap::extractItems($result->json) : null;
        if ($cities === null) {
            $message = $result->ok() ? 'The city list response contains no list.' : $result->message();
            $this->sync->failed(self::PROVIDER, ProviderSyncRecorder::CITIES, $message);

            return ['ok' => false, 'error' => $message];
        }

        $count = 0;
        foreach ($cities as $city) {
            if (!isset($city['id'])) {
                continue;
            }
            $arabic = isset($city['arabicName']) ? (string) $city['arabicName'] : null;
            $english = (string) ($city['englishName'] ?? $city['name'] ?? '');

            ProviderCity::updateOrCreate(
                // The list of the account that was asked, which is the platform-wide one on every store this path runs on today: it runs only
                // where the mapping tables have not been migrated at all.
                $this->lists->applies()
                    ? ['provider' => self::PROVIDER, ProviderCityCountry::COLUMN => $this->listOf(null), 'external_id' => (string) $city['id']]
                    : ['provider' => self::PROVIDER, 'external_id' => (string) $city['id']],
                [
                    'name_ar' => $arabic,
                    'name_en' => $english !== '' ? $english : null,
                    'region_external_id' => isset($city['regionId']) ? (string) $city['regionId'] : null,
                    'normalized_ar' => $arabic !== null ? ArabicText::normalize($arabic) : null,
                    'normalized_en' => $english !== '' ? ArabicText::normalize($english) : null,
                    'raw' => $city,
                    'synced_at' => now(),
                ],
            );
            $count++;
        }

        $this->sync->succeeded(self::PROVIDER, ProviderSyncRecorder::CITIES, ['cities' => $count]);

        return ['ok' => true, 'count' => $count];
    }
}
