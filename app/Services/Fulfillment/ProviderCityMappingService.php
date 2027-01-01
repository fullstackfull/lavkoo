<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\CitySyncVerdict;
use App\Enums\Fulfillment\MappingStatus;
use App\Models\AddressCity;
use App\Models\AddressRegion;
use App\Models\ProviderCity;
use App\Models\ProviderCityMapping;
use App\Models\ProviderCitySyncRun;
use App\Services\Address\AddressSchema;
use App\Services\Address\AddressText;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Data\CityCandidate;
use App\Services\Fulfillment\Exceptions\CityMappingRefusedException;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Geography\Matching\AutomaticLinks;
use App\Services\Geography\Matching\CarrierPlacesList;
use App\Services\Geography\Matching\PlacesToLink;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "For this provider, our city is that provider city" — decided by a person, or by the one case that needs no person.
 *
 * Works for any provider (keyed by the provider's code) and never lets an id of one provider reach another: every lookup names the
 * provider, and a mapping can only point at a city that provider's own list holds.
 *
 * A name that matches is a CANDIDATE, nothing more. Candidates are found by an exact comparison of place-name keys (never by
 * similarity); a person approves one. The only automatic approval is for a city with exactly one candidate, when the provider's
 * whole list was read, when nothing about the provider's region contradicts it, and when no person has ever decided on that city.
 * Everything else waits as `pending`, with the evidence a person needs to decide.
 *
 */
#[Singleton]
class ProviderCityMappingService
{
    public const METHOD_EXACT_NAME = 'exact_name';

    public const METHOD_DISCOVERY = 'discovery';

    public const METHOD_MANUAL = 'manual';

    public const METHOD_AUTO_UNIQUE = AutomaticLinks::METHOD;

    private const INSERT_CHUNK = 250;

    private const DECISION_ATTEMPTS = 3;

    public function __construct(private readonly AuditLogger $audit, private readonly AutomaticLinks $links)
    {
    }

    /**
     * Has everything the city mapping reads and writes been migrated: the address lists, the mapping tables and the columns a provider's city
     * list is kept in? Until it has, a store behaves exactly as it did before, so a half-migrated one never matches by approved mapping.
     *
     * AddressSchema remembers a "no" only briefly, so a long-lived worker that started before the migration notices it without a restart.
     */
    public function available(): bool
    {
        return AddressSchema::mastersReady() && AddressSchema::mappingsReady() && AddressSchema::directoryColumnsReady();
    }

    public function approvedFor(string $provider, int $cityId): ?ProviderCityMapping
    {
        return ProviderCityMapping::query()->approved()->where('provider', $provider)->where('address_city_id', $cityId)->first();
    }

    /** @return list<string> the provider's ids of the candidates waiting for a person, smallest first */
    public function pendingExternalIds(string $provider, int $cityId): array
    {
        $ids = ProviderCityMapping::query()
            ->where('provider', $provider)
            ->where('address_city_id', $cityId)
            ->where('status', MappingStatus::Pending->value)
            ->pluck('external_city_id')
            ->map(static fn ($id): string => (string) $id)
            ->all();
        sort($ids, SORT_NATURAL);

        return $ids;
    }

    /** @return Collection<int, CityCandidate> */
    public function candidatesFor(string $provider, AddressCity $city): Collection
    {
        return $this->candidatesForMany(provider: $provider, cities: collect([$city]))[$city->id];
    }

    /**
     * @param Collection<int, AddressCity> $cities
     * @return array<int, Collection<int, CityCandidate>> by city id; every given city has an entry
     */
    public function candidatesForMany(string $provider, Collection $cities): array
    {
        if ($cities->isEmpty()) {
            return [];
        }

        // One index per COUNTRY, not one for the provider (H1-10). A city of ours is in a country, the carrier's city list is that
        // country's, and the regions a provider region name may confirm are that country's regions -- so a Kuwaiti city of ours is never
        // offered a candidate from the Saudi list, nor confirmed by a same-named Saudi region. With one country, which is the platform
        // today, there is one index and one region map, exactly as before.
        $candidates = [];
        foreach ($cities->groupBy(fn (AddressCity $city): string => (string) self::countryOfCity($city)) as $country => $ofThatCountry) {
            $code = $country === '' ? null : (string) $country;
            $names = $this->providerNameIndex(provider: $provider, country: $code, keys: $ofThatCountry->flatMap(fn (AddressCity $city): array => $this->keysOf($city->name_ar, $city->name_en))->unique()->values()->all());
            $regions = $this->regionIdsByKey(country: $code);

            foreach ($ofThatCountry as $city) {
                $candidates[$city->id] = $this->candidatesAmong(index: $names, regionIdsByKey: $regions, city: $city);
            }
        }

        return $candidates;
    }

    /**
     * Writes a `pending` mapping for every candidate of the given cities (default: every active city without an approved mapping) that has
     * no row yet. A candidate a person already rejected or retired is never proposed again. A pair that has a row from ANOTHER of the provider's lists
     * keeps it: the city was once decided about, so it waits for a person, who is shown the candidate as one nobody has decided on.
     *
     * @param Collection<int, AddressCity>|null $cities
     * @return int the proposals written
     */
    public function proposeCandidates(string $provider, ?Collection $cities = null, string $method = self::METHOD_EXACT_NAME): int
    {
        if ($cities === null) {
            $written = 0;
            AddressCity::query()->with('region')->where('is_active', true)->chunkById(self::INSERT_CHUNK, function (Collection $part) use ($provider, $method, &$written): void {
                $written += $this->proposeCandidates(provider: $provider, cities: $part, method: $method);
            });

            return $written;
        }

        $known = $this->mappingsByCity(provider: $provider, cityIds: $cities->pluck('id')->all());
        $cities = $cities
            ->reject(fn (AddressCity $city): bool => $this->hasApproved($known->get($city->id)))
            ->keyBy('id');

        $rows = [];
        foreach ($this->candidatesForMany(provider: $provider, cities: $cities) as $cityId => $candidates) {
            $taken = ($known->get($cityId) ?? collect())->pluck('external_city_id')->map(static fn ($id): string => (string) $id)->all();
            $considered = $candidates->map(static fn (CityCandidate $candidate): string => (string) $candidate->city->external_id)->values()->all();
            foreach ($candidates as $candidate) {
                if (!in_array((string) $candidate->city->external_id, $taken, true)) {
                    $rows[] = $this->pendingRow(provider: $provider, city: $cities[$cityId], candidate: $candidate, method: $method, considered: $considered);
                }
            }
        }

        $written = 0;
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            $written += ProviderCityMapping::insertOrIgnore($chunk);
        }

        return $written;
    }

    /**
     * Approves the mapping of one of our cities to one of the provider's, as a person's decision.
     *
     * Nothing is demoted silently: when the city already has an approved mapping to another provider city this refuses, unless the
     * caller names that mapping in `$replacing` (it is then retired in the same step and the audit trail says so).
     *
     * @throws CityMappingRefusedException when the decision cannot be made, with the key of a message fit for the administrator
     */
    public function approve(
        string $provider,
        int $cityId,
        string $externalCityId,
        ?int $adminId = null,
        ?string $adminName = null,
        string $method = self::METHOD_MANUAL,
        ?int $replacing = null,
    ): ProviderCityMapping {
        try {
            return DB::transaction(
                fn (): ProviderCityMapping => $this->approveWithin(provider: $provider, cityId: $cityId, externalCityId: $externalCityId, adminId: $adminId, adminName: $adminName, method: $method, replacing: $replacing),
                attempts: self::DECISION_ATTEMPTS,
            );
        } catch (UniqueConstraintViolationException) {
            throw new CityMappingRefusedException('city_mapping_approved_meanwhile');
        }
    }

    /**
     * A decision on a pair that has no row yet locks a row that does not exist, so two people deciding on the same pair at once end in a
     * deadlock (the transaction is repeated) or in a duplicate key (the repeat finds the row the other person just made).
     *
     * @throws CityMappingRefusedException for an approved mapping: that one is retired, not rejected
     */
    public function reject(string $provider, int $cityId, string $externalCityId, ?int $adminId = null, ?string $adminName = null): ProviderCityMapping
    {
        try {
            return $this->rejectWithin(provider: $provider, cityId: $cityId, externalCityId: $externalCityId, adminId: $adminId, adminName: $adminName);
        } catch (UniqueConstraintViolationException) {
            return $this->rejectWithin(provider: $provider, cityId: $cityId, externalCityId: $externalCityId, adminId: $adminId, adminName: $adminName);
        }
    }

    private function rejectWithin(string $provider, int $cityId, string $externalCityId, ?int $adminId, ?string $adminName): ProviderCityMapping
    {
        return DB::transaction(function () use ($provider, $cityId, $externalCityId, $adminId, $adminName): ProviderCityMapping {
            $city = $this->cityOrFail($cityId);
            $providerCity = $this->providerCityOrFail(provider: $provider, externalCityId: $externalCityId, city: $city);

            $mapping = $this->lockedRow(provider: $provider, cityId: $cityId, externalCityId: $externalCityId) ?? $this->newRow(provider: $provider, city: $city, externalCityId: $externalCityId);
            if ($mapping->isApproved()) {
                throw new CityMappingRefusedException('city_mapping_approved_is_retired_not_rejected');
            }

            $before = $mapping->exists ? ['status' => $mapping->status?->value] : null;
            $mapping->forceFill([
                'status' => MappingStatus::Rejected,
                'approved_slot' => null,
                'external_region_id' => $providerCity->region_external_id,
                'evidence' => $this->withDecision(evidence: $this->evidenceKeptOf(mapping: $mapping, city: $city, providerCity: $providerCity, why: 'rejected_candidate'), decision: 'rejected', adminId: $adminId, adminName: $adminName),
            ])->save();

            $this->audit->record(
                action: 'provider_city_mapping.rejected',
                subject: ['type' => 'provider_city_mapping', 'id' => $mapping->id],
                before: $before,
                after: $this->auditSummary($mapping),
            );

            return $mapping;
        }, attempts: self::DECISION_ATTEMPTS);
    }

    /** @throws CityMappingRefusedException when the mapping is not an approved one */
    public function retire(string $provider, int $mappingId, ?int $adminId = null, ?string $adminName = null): ProviderCityMapping
    {
        return DB::transaction(function () use ($provider, $mappingId, $adminId, $adminName): ProviderCityMapping {
            $mapping = ProviderCityMapping::query()->where('provider', $provider)->whereKey($mappingId)->lockForUpdate()->firstOrFail();
            if (!$mapping->isApproved()) {
                throw new CityMappingRefusedException('city_mapping_only_approved_can_be_retired');
            }

            $this->retireRow(mapping: $mapping, adminId: $adminId, adminName: $adminName);

            return $mapping;
        });
    }

    /**
     * Approves, without a person, every city of ours that has exactly ONE candidate — when the provider's list was proven complete by its
     * last synchronisation (not merely long), the provider lists that name exactly once (the region is no excuse: two Riyadh records are
     * two records), the provider city is not wanted by another of our cities or already mapped to one, is not marked as not selected,
     * its region (when it names one) does not contradict ours, and nobody ever approved, rejected or retired a mapping for that city.
     *
     * Of ONE of the provider's lists, and of the cities of ours that are looked up in it: that one country's list was read to its end proves
     * nothing about another's.
     *
     * @param string $list the country whose own list it is, '' for the platform-wide one
     * @return array{approved: int, skipped: ?string}
     */
    public function autoApproveUnique(string $provider, string $list = ProviderCityCountry::PLATFORM_WIDE): array
    {
        $run = $this->lastStoredRun(provider: $provider, list: $list);
        if ($run?->verdict !== CitySyncVerdict::Full->value) {
            return ['approved' => 0, 'skipped' => 'sync_not_complete'];
        }
        if (!$run->completenessProven()) {
            return ['approved' => 0, 'skipped' => 'completeness_not_proven'];
        }

        $places = CarrierPlacesList::standing(provider: $provider, country: $list);
        $approved = 0;
        foreach ($this->countriesLookedUpIn(provider: $provider, list: $list) as $country) {
            $approved += $this->links->link(list: $places, country: $country, level: PlacesToLink::CITY, run: $run);
        }

        return ['approved' => $approved, 'skipped' => null];
    }

    /** @return list<string> the countries whose cities are looked up in this list: the platform-wide one is the default storefront's, never another's */
    private function countriesLookedUpIn(string $provider, string $list): array
    {
        $lists = app(ProviderCityCountry::class);

        return AddressRegion::query()->distinct()->orderBy('country_code')->pluck('country_code')->map(strval(...))
            ->filter(static fn (string $country): bool => $lists->listFor(provider: $provider, country: $country) === $list
                && ($list !== ProviderCityCountry::PLATFORM_WIDE || !$lists->applies() || $country === self::defaultStorefrontCountry()))
            ->values()->all();
    }

    /** @return list<int> our cities with more than one candidate waiting and no approved mapping */
    /**
     * Our cities this provider has more than one pending candidate for, narrowed to the country given (H1-10).
     *
     * Both halves are narrowed, and the second is the one that matters: a city settled in ANOTHER country must not count as settled here,
     * or a conflict somebody has to resolve disappears from the only screen that can resolve it. `$country` is null for every caller that
     * asks about the whole table, and while the country scope is off, and then nothing is narrowed at all.
     *
     * @param list<string> $exceptCountries countries whose cities are another account's to match
     * @return list<int>
     */
    public function conflictedCityIds(string $provider, int $limit = 50, ?string $country = null, array $exceptCountries = []): array
    {
        $settledHere = self::ofCountry(ProviderCityMapping::query()->approved()->where('provider', $provider), $provider, $country);

        return self::exceptOfCountries(self::ofCountry(ProviderCityMapping::query(), $provider, $country), $exceptCountries)
            ->where('provider', $provider)
            ->where('status', MappingStatus::Pending->value)
            ->whereNotIn('address_city_id', $settledHere->select('address_city_id'))
            ->groupBy('address_city_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('address_city_id')
            ->limit($limit)
            ->pluck('address_city_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /** The list of the provider's cities a city of ours is looked up in: its country's own where one was imported, the platform-wide one otherwise. */
    private function listReadFor(string $provider, AddressCity $city): string
    {
        return app(ProviderCityCountry::class)->listFor(provider: $provider, country: self::countryOfCity($city));
    }

    private function lastStoredRun(string $provider, string $list): ?ProviderCitySyncRun
    {
        return RowsOfAnAccount::narrow(ProviderCitySyncRun::query(), $list)
            ->where('provider', $provider)
            ->whereIn('verdict', [CitySyncVerdict::Full->value, CitySyncVerdict::Partial->value])
            ->orderByDesc('id')
            ->first();
    }

    private function approveWithin(string $provider, int $cityId, string $externalCityId, ?int $adminId, ?string $adminName, string $method, ?int $replacing): ProviderCityMapping
    {
        $city = $this->cityOrFail($cityId);
        $providerCity = $this->providerCityOrFail(provider: $provider, externalCityId: $externalCityId, city: $city);
        if ($providerCity->missing_since !== null) {
            throw new CityMappingRefusedException('city_mapping_provider_no_longer_lists_city');
        }

        $rows = ProviderCityMapping::query()->where('provider', $provider)->where('address_city_id', $cityId)->lockForUpdate()->get();
        $approved = $rows->first(static fn (ProviderCityMapping $row): bool => $row->isApproved());
        if ($approved !== null && $approved->names($providerCity)) {
            return $approved;
        }
        if ($approved !== null) {
            if ($replacing !== $approved->id) {
                throw new CityMappingRefusedException('city_mapping_city_already_approved');
            }
            $this->retireRow(mapping: $approved, adminId: $adminId, adminName: $adminName);
        }

        $mapping = $rows->first(static fn (ProviderCityMapping $row): bool => (string) $row->external_city_id === $externalCityId) ?? $this->newRow(provider: $provider, city: $city, externalCityId: $externalCityId);
        $before = $mapping->exists ? ['status' => $mapping->status?->value] : null;

        $evidence = $this->withDecision(
            evidence: $this->evidenceKeptOf(mapping: $mapping, city: $city, providerCity: $providerCity, why: $method === self::METHOD_MANUAL ? 'chosen_by_person' : $method),
            decision: 'approved',
            adminId: $adminId,
            adminName: $adminName,
        );
        $mapping->forceFill($this->approvedFields(method: $method, providerCity: $providerCity, evidence: $evidence, adminId: $adminId))->save();

        $this->audit->record(
            action: 'provider_city_mapping.approved',
            subject: ['type' => 'provider_city_mapping', 'id' => $mapping->id],
            before: $before,
            after: $this->auditSummary($mapping),
            context: array_filter(['replaced_mapping_id' => $replacing, 'approved_by_name' => $adminName]),
        );

        return $mapping;
    }

    private function retireRow(ProviderCityMapping $mapping, ?int $adminId, ?string $adminName): void
    {
        $mapping->forceFill([
            'status' => MappingStatus::Retired,
            'approved_slot' => null,
            'evidence' => $this->withDecision(evidence: $mapping->evidence ?? [], decision: 'retired', adminId: $adminId, adminName: $adminName),
        ])->save();

        $this->audit->record(
            action: 'provider_city_mapping.retired',
            subject: ['type' => 'provider_city_mapping', 'id' => $mapping->id],
            before: ['status' => MappingStatus::Approved->value],
            after: $this->auditSummary($mapping),
            context: array_filter(['retired_by_name' => $adminName]),
        );
    }

    /** @return array<string, mixed> */
    private function approvedFields(string $method, ProviderCity $providerCity, array $evidence, ?int $adminId): array
    {
        return [
            'status' => MappingStatus::Approved,
            'method' => $method,
            'approved_slot' => ProviderCityMapping::APPROVED_SLOT,
            'external_region_id' => $providerCity->region_external_id,
            'evidence' => $evidence,
            'approved_by' => $adminId,
            'approved_at' => now(),
        ];
    }

    /**
     * @param list<string> $considered every candidate the city had when this one was proposed
     * @return array<string, mixed>
     */
    /**
     * The country a provider serves, as its own configuration states it, or null when it states none.
     *
     * This is the FALLBACK for a mapping's country, not the answer: {@see countryOfCity()} is. It is reached only for a city of ours whose
     * region names no country, which no shipped installation has -- `address_regions.country_code` defaults to SA.
     */
    public static function countryOf(string $provider): ?string
    {
        $country = strtoupper(trim((string) config("fulfillment.providers.{$provider}.default_country")));

        return $country === '' ? null : $country;
    }

    /**
     * The country OUR city is in, read from its region, or null when the region names none (H1-10).
     *
     * This is what a mapping is a fact ABOUT: "our Riyadh is the carrier's city 36189" says something about Saudi Arabia, and the same
     * sentence about a Kuwaiti city of the same name says something about Kuwait. Until this was written the mapping recorded the country
     * the PROVIDER declared instead, which is the same answer while a carrier serves one country and the wrong one as soon as it serves
     * two: every mapping of both countries would carry one code.
     */
    public static function countryOfCity(AddressCity $city): ?string
    {
        $city->loadMissing('region');
        $country = strtoupper(trim((string) $city->region?->country_code));

        return $country === '' ? null : $country;
    }

    /** The country a mapping of this city is recorded under: the city's own, or the provider's declared one when the region names none. */
    private function mappingCountry(string $provider, AddressCity $city): ?string
    {
        return self::countryOfCity($city) ?? self::countryOf($provider);
    }

    /**
     * The mappings of one provider that belong to a country: the ones that say so, and -- for ONE country -- the ones that say nothing,
     * because a mapping written before countries were stated is a mapping of the single country the platform served then.
     *
     * Every mapping WRITTEN from now on names its city's country ({@see mappingCountry()}), so the unmarked rows this covers are the ones
     * that were already in the table.
     *
     * Which country takes them is {@see countryOfUnmarkedMappings()}, and the first version of this method got it wrong in a way nothing
     * could see while nothing read it: it asked only the provider's DECLARED country, and `torod_point` declares none in the shipped
     * configuration (only `m5azn` does). So every mapping a Saudi shop had already approved would have vanished from the matching screen
     * the day the country scope was switched on. `TorodCityMappingServiceTest` now pins both halves.
     *
     * @param \Illuminate\Database\Eloquent\Builder<ProviderCityMapping> $mappings
     */
    public static function ofCountry(Builder $mappings, string $provider, ?string $country): Builder
    {
        $wanted = strtoupper(trim((string) $country));

        if ($wanted === '') {
            return $mappings;
        }

        return $mappings->where(function (Builder $inner) use ($provider, $wanted): void {
            $inner->where('country_code', $wanted);

            if (self::countryOfUnmarkedMappings($provider) === $wanted) {
                $inner->orWhereNull('country_code');
            }
        });
    }

    /**
     * The mappings of one provider without those of the countries that have an account of their own. One that names no country stays: it was made
     * for the platform-wide account.
     *
     * @param Builder<ProviderCityMapping> $mappings
     * @param list<string> $countries
     */
    public static function exceptOfCountries(Builder $mappings, array $countries): Builder
    {
        return $countries === []
            ? $mappings
            : $mappings->where(static fn (Builder $inner) => $inner->whereNull('country_code')->orWhereNotIn('country_code', $countries));
    }

    /**
     * The one country the mappings that name NO country belong to: the country this provider's configuration declares, and the DEFAULT
     * storefront's when it declares none.
     *
     * Exactly one country, deliberately. Letting both take them would list one mapping in two countries' screens, which is the pooling the
     * country was added to stop; letting neither take them would hide every mapping a one-country shop has already approved. The provider's
     * own declaration wins because a connection that says it serves Kuwait wrote Kuwaiti mappings before anything recorded a country, and
     * the default storefront is the answer for the shipped configuration -- the same rule {@see StorefrontMarketRows} states for every
     * other table of market-owning rows.
     */
    public static function countryOfUnmarkedMappings(string $provider): string
    {
        return self::countryOf($provider) ?? self::defaultStorefrontCountry();
    }

    private function pendingRow(string $provider, AddressCity $city, CityCandidate $candidate, string $method, array $considered): array
    {
        return [
            'provider' => $provider,
            'address_city_id' => $city->id,
            'external_city_id' => (string) $candidate->city->external_id,
            'external_region_id' => $candidate->city->region_external_id,
            // The country this mapping is about (H1-02, H1-10): the country OUR CITY is in, which is what the pair is a fact about.
            // The provider's declared country is the fallback, for a city whose region names none.
            'country_code' => $this->mappingCountry(provider: $provider, city: $city),
            'status' => MappingStatus::Pending->value,
            'method' => $method,
            'approved_slot' => null,
            'evidence' => json_encode($this->evidence(city: $city, providerCity: $candidate->city, why: $method, extra: ['region_check' => $candidate->region, 'candidates_considered' => $considered]), JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * What a person needs in order to judge the pair later: both sides' names and regions as they were when the decision was made.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function evidence(AddressCity $city, ProviderCity $providerCity, string $why, array $extra = []): array
    {
        $city->loadMissing('region');

        return $extra + [
            'why' => $why,
            'city' => [
                'id' => $city->id, 'name_ar' => $city->name_ar, 'name_en' => $city->name_en,
                'region_id' => $city->region_id, 'region_name_ar' => $city->region?->name_ar, 'region_name_en' => $city->region?->name_en,
            ],
            'provider_city' => [
                'external_id' => (string) $providerCity->external_id, 'name_ar' => $providerCity->name_ar, 'name_en' => $providerCity->name_en,
                'region_id' => $providerCity->region_external_id, 'region_name_ar' => $providerCity->region_name_ar, 'region_name_en' => $providerCity->region_name_en,
                'is_selected' => $providerCity->is_selected, 'prefix' => $providerCity->prefix,
            ] + ProviderCityMapping::noteOfTheList($providerCity),
        ];
    }

    /**
     * What a row already tells about the pair it is of. A row made for a city that has the same number in ANOTHER of the provider's lists tells about
     * that other city: only the decisions made on it are kept, beside what is known of the one chosen now.
     *
     * @return array<string, mixed>
     */
    private function evidenceKeptOf(ProviderCityMapping $mapping, AddressCity $city, ProviderCity $providerCity, string $why): array
    {
        if ($mapping->evidence !== null && $mapping->names($providerCity)) {
            return $mapping->evidence;
        }

        return $this->evidence(city: $city, providerCity: $providerCity, why: $why, extra: array_intersect_key($mapping->evidence ?? [], ['decisions' => true]));
    }

    /**
     * @param array<string, mixed> $evidence
     * @return array<string, mixed>
     */
    private function withDecision(array $evidence, string $decision, ?int $adminId, ?string $adminName): array
    {
        $evidence['decisions'] = [...($evidence['decisions'] ?? []), [
            'decision' => $decision,
            'by' => array_filter(['id' => $adminId, 'name' => $adminName]) ?: null,
            'at' => now()->toIso8601String(),
        ]];

        return $evidence;
    }

    /** @return array<string, mixed> */
    private function auditSummary(ProviderCityMapping $mapping): array
    {
        return [
            'provider' => $mapping->provider,
            'address_city_id' => $mapping->address_city_id,
            'external_city_id' => (string) $mapping->external_city_id,
            'external_region_id' => $mapping->external_region_id,
            'status' => $mapping->status?->value,
            'method' => $mapping->method,
        ];
    }

    private function cityOrFail(int $cityId): AddressCity
    {
        return AddressCity::query()->with('region')->find($cityId) ?? throw new CityMappingRefusedException('city_mapping_city_not_in_store_list');
    }

    /** The provider's city of this id in the list OUR city is looked up in: the same number in another country's list is another city. */
    private function providerCityOrFail(string $provider, string $externalCityId, AddressCity $city): ProviderCity
    {
        return app(ProviderCityCountry::class)->only(ProviderCity::query(), $this->listReadFor(provider: $provider, city: $city))
            ->where('provider', $provider)
            ->where('external_id', $externalCityId)
            ->first() ?? throw new CityMappingRefusedException('city_mapping_city_not_in_provider_list');
    }

    private function lockedRow(string $provider, int $cityId, string $externalCityId): ?ProviderCityMapping
    {
        return ProviderCityMapping::query()
            ->where('provider', $provider)
            ->where('address_city_id', $cityId)
            ->where('external_city_id', $externalCityId)
            ->lockForUpdate()
            ->first();
    }

    /**
     * A row for a pair nobody has proposed, which an approval or a rejection of a candidate chosen by hand makes. It carries the country
     * too: this is the path a person takes from the matching screen, and it wrote nothing at all before.
     */
    private function newRow(string $provider, AddressCity $city, string $externalCityId): ProviderCityMapping
    {
        return new ProviderCityMapping([
            'provider' => $provider,
            'address_city_id' => $city->id,
            'external_city_id' => $externalCityId,
            'country_code' => $this->mappingCountry(provider: $provider, city: $city),
        ]);
    }

    /**
     * @param list<int> $cityIds
     * @return Collection<int, Collection<int, ProviderCityMapping>> by city
     */
    private function mappingsByCity(string $provider, array $cityIds): Collection
    {
        return ProviderCityMapping::query()
            ->where('provider', $provider)
            ->whereIn('address_city_id', $cityIds)
            ->get(['id', 'address_city_id', 'external_city_id', 'status'])
            ->groupBy('address_city_id');
    }

    /** @param Collection<int, ProviderCityMapping>|null $rows */
    private function hasApproved(?Collection $rows): bool
    {
        return $rows !== null && $rows->contains(static fn (ProviderCityMapping $row): bool => $row->isApproved());
    }

    /**
     * @param list<string> $keys the names that are looked for: the list is asked for them by its index and never read whole
     * @return array<string, array<string, ProviderCity>> provider cities by name key, then by the provider's id
     */
    private function providerNameIndex(string $provider, ?string $country, array $keys): array
    {
        $lists = app(ProviderCityCountry::class);
        $isNotListed = $country !== null
            && $lists->applies()
            && $lists->listFor(provider: $provider, country: $country) === ProviderCityCountry::PLATFORM_WIDE
            && strtoupper(trim($country)) !== self::defaultStorefrontCountry();

        // The platform-wide list is the default storefront's, so a country without a list of its own has no candidates: offering it the default market's cities
        // would propose a Saudi city for a Kuwaiti address with nothing on the row to say so.
        return $isNotListed ? [] : CarrierPlacesList::standing(provider: $provider, country: $lists->listFor(provider: $provider, country: $country))->named(keys: $keys, level: PlacesToLink::CITY);
    }

    /** The market whose rows the unmarked ones are. Asked of `StorefrontMarketRows`, which is the one place that answers it. */
    private static function defaultStorefrontCountry(): string
    {
        return app(StorefrontMarketRows::class)->defaultCountry();
    }

    /**
     * @return array<string, list<int>> our regions' ids by name key, of one country when one is given
     *
     * Narrowed by country because a provider region name is checked against OUR regions: two countries with a same-named region would
     * otherwise have each one's name confirm the other's city.
     */
    private function regionIdsByKey(?string $country = null): array
    {
        $regions = [];
        $rows = AddressRegion::query()->when($country !== null, static fn ($query) => $query->where('country_code', $country));

        foreach ($rows->get(['id', 'name_ar', 'name_en']) as $region) {
            foreach ($this->keysOf($region->name_ar, $region->name_en) as $key) {
                $regions[$key][] = (int) $region->id;
            }
        }

        return $regions;
    }

    /**
     * @param array<string, array<string, ProviderCity>> $index
     * @param array<string, list<int>> $regionIdsByKey
     * @return Collection<int, CityCandidate>
     */
    private function candidatesAmong(array $index, array $regionIdsByKey, AddressCity $city): Collection
    {
        $matches = [];
        foreach ($this->keysOf($city->name_ar, $city->name_en) as $key) {
            $matches += $index[$key] ?? [];
        }

        $candidates = [];
        foreach ($matches as $providerCity) {
            $region = $this->regionCheck(providerCity: $providerCity, regionId: (int) $city->region_id, regionIdsByKey: $regionIdsByKey);
            if ($region !== null) {
                $candidates[] = new CityCandidate(city: $providerCity, region: $region, providerNamesakes: count($matches));
            }
        }

        usort($candidates, static fn (CityCandidate $a, CityCandidate $b): int => [$a->region === CityCandidate::REGION_CONFIRMED ? 0 : 1, $a->city->is_selected ? 0 : 1, (int) $a->city->external_id, (string) $a->city->external_id]
            <=> [$b->region === CityCandidate::REGION_CONFIRMED ? 0 : 1, $b->city->is_selected ? 0 : 1, (int) $b->city->external_id, (string) $b->city->external_id]);

        return collect($candidates);
    }

    /**
     * What the provider city's region name says about OUR city's region: confirmed, nothing to go on, a name we cannot place — or
     * null, when it names another of our regions (then it is not a candidate for this city at all).
     *
     * @param array<string, list<int>> $regionIdsByKey
     */
    private function regionCheck(ProviderCity $providerCity, int $regionId, array $regionIdsByKey): ?string
    {
        $keys = $this->keysOf($providerCity->region_name_ar, $providerCity->region_name_en);
        if ($keys === []) {
            return CityCandidate::REGION_UNKNOWN;
        }

        foreach ($keys as $key) {
            if (in_array($regionId, $regionIdsByKey[$key] ?? [], true)) {
                return CityCandidate::REGION_CONFIRMED;
            }
        }
        foreach ($keys as $key) {
            if (isset($regionIdsByKey[$key])) {
                return null;
            }
        }

        return CityCandidate::REGION_UNPLACEABLE;
    }

    /** @return list<string> the distinct, non-empty comparison keys of the given names */
    private function keysOf(?string ...$names): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (?string $name): string => AddressText::key($name), $names),
            static fn (string $key): bool => $key !== '',
        )));
    }
}
