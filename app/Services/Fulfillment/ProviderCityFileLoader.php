<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\CitySyncVerdict;
use App\Models\AddressCity;
use App\Models\ProviderCity;
use App\Models\ProviderCitySyncRun;
use App\Services\AuditLogger;
use App\Services\Fulfillment\Support\RowsOfAnAccount;
use App\Services\Storefront\StorefrontMarketRows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Takes the city list of ONE courier in ONE country from a file the courier gave, and proposes which of our cities each is. It approves nothing: a person does,
 * whatever the file says about itself. Another country's list and its matches are never read or written here.
 */
final class ProviderCityFileLoader
{
    public const EVIDENCE = 'file_of_the_courier';

    private const LOCK_SECONDS = 600;

    public function __construct(
        private readonly ProviderCityListStore $store,
        private readonly ProviderCityCountry $lists,
        private readonly ProviderCityMappingService $mappings,
        private readonly StorefrontMarketRows $markets,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * @param bool $isTheWholeList the person says that the courier has no city beside these, so the ones it no longer names are marked as missing
     * @return array{list: string, cities: int, new: int, gone: int, proposed: int|null} `proposed` is null while nothing was written
     *
     * @throws InvalidArgumentException when the file, or the country's part of this database, cannot take a list
     */
    public function load(string $provider, string $country, string $path, bool $isTheWholeList, bool $apply): array
    {
        $ours = $this->citiesOf($country);
        if ($ours->isEmpty()) {
            throw new InvalidArgumentException(sprintf('The store has no city of %s to match: import its cities with address:import first.', $country));
        }
        $list = $this->listOf(provider: $provider, country: $country);
        $cities = ProviderCityFile::read(path: $path, country: $country);
        $found = $this->comparedWithTheList(provider: $provider, list: $list, codes: array_column($cities, 'code'), isTheWholeList: $isTheWholeList);
        if (!$apply) {
            return $found + ['proposed' => null];
        }

        $proposed = $this->store->lock(provider: $provider, list: $list, seconds: self::LOCK_SECONDS)
            ->get(fn (): int => DB::transaction(function () use ($provider, $country, $list, $path, $cities, $isTheWholeList, $found, $ours): int {
                $this->write(provider: $provider, list: $list, cities: $cities, isTheWholeList: $isTheWholeList);
                $proposed = $this->mappings->proposeCandidates(provider: $provider, cities: $ours);
                $this->audit->record(
                    action: 'provider_city_list.loaded_from_file',
                    subject: ['type' => 'provider_city_list', 'id' => $provider . ':' . $country],
                    after: ['cities' => $found['cities'], 'new' => $found['new'], 'gone' => $found['gone'], 'proposed' => $proposed],
                    context: ['by' => 'artisan', 'sha256' => hash_file('sha256', $path)],
                );

                return $proposed;
            }));

        return $proposed === false
            ? throw new InvalidArgumentException('Another reading of this list is running: try again when it has finished.')
            : $found + ['proposed' => $proposed];
    }

    /** @return Collection<int, AddressCity> */
    public function citiesOf(string $country): Collection
    {
        return AddressCity::query()->with('region')->where('is_active', true)
            ->whereHas('region', static fn ($region) => $region->where('country_code', $country))->orderBy('id')->get();
    }

    /**
     * The list the file belongs to. The default storefront's is the platform-wide one it has always read, unless it has been given one of its own; every other
     * country's is its own, which takes the columns that keep two lists apart.
     */
    private function listOf(string $provider, string $country): string
    {
        if ($country === $this->markets->defaultCountry()) {
            return $this->lists->listFor(provider: $provider, country: $country);
        }
        if (!$this->lists->applies() || !FulfillmentSchema::accountsKeepTheirOwnLists()) {
            throw new InvalidArgumentException('The migrations that keep the lists of two countries apart have not been run yet.');
        }

        return $this->lists->stampFor($country);
    }

    /**
     * @param list<string> $codes
     * @return array{list: string, cities: int, new: int, gone: int}
     */
    private function comparedWithTheList(string $provider, string $list, array $codes, bool $isTheWholeList): array
    {
        $known = $this->lists->only(ProviderCity::query(), $list)->where('provider', $provider)->get(['external_id', 'missing_since']);

        return [
            'list' => $list,
            'cities' => count($codes),
            'new' => count(array_diff($codes, $known->pluck('external_id')->map(static fn ($id): string => (string) $id)->all())),
            'gone' => $isTheWholeList ? count(array_diff($known->whereNull('missing_since')->pluck('external_id')->map(static fn ($id): string => (string) $id)->all(), $codes)) : 0,
        ];
    }

    /** @param list<array<string, string>> $cities */
    private function write(string $provider, string $list, array $cities, bool $isTheWholeList): void
    {
        $now = now();
        $text = static fn (string $cell): ?string => $cell === '' ? null : $cell;
        $rows = array_map(static fn (array $city): array => ProviderCityListStore::row(provider: $provider, city: [
            'external_id' => $city['code'],
            'name_ar' => $text($city['name_ar']),
            'name_en' => $text($city['name_en']),
            'region_external_id' => $text($city['region_code']),
            'region_name_ar' => $text($city['region_ar']),
            'region_name_en' => $text($city['region_en']),
            'prefix' => null,
            'is_selected' => null,
        ], source: $city, readAt: $now), $cities);

        $this->store->write(provider: $provider, list: $list, rows: $rows, isTheWholeList: $isTheWholeList, readAt: $now);
        ProviderCitySyncRun::create(RowsOfAnAccount::stamp($list, 'provider_city_sync_runs') + [
            'provider' => $provider,
            'verdict' => ($isTheWholeList ? CitySyncVerdict::Full : CitySyncVerdict::Partial)->value,
            'pages' => 0,
            'fetched' => count($rows),
            'distinct_ids' => count($rows),
            'expected_total' => $isTheWholeList ? count($rows) : null,
            'regions_seen' => count(array_unique(array_filter(array_column($cities, 'region_code')))),
            'request' => ['strategy' => 'file', 'evidence' => $isTheWholeList ? self::EVIDENCE : 'none'],
            'reason' => $isTheWholeList ? null : 'a file that nobody said is the whole list',
            'started_at' => $now,
            'finished_at' => now(),
        ]);
    }
}
