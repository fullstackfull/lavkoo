<?php

namespace App\Services\Fulfillment\Providers\Oto;

use App\Enums\Geography\PlaceService;
use App\Models\OtoPlace;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierPlace;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Geography\Directory\StandingLists;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Builder;

/**
 * The cities OTO lists, and what of an address of ours is one of them.
 *
 * `getCities` gives a place no number (docs.tryoto.com, Get Cities, read 2027-01-01). So a place gets an identity of ours made of its own words, the
 * same every time it is read, and what is sent back to OTO is its words and never that identity. A city on the list is not yet a city that is
 * served: where deliveries go and where parcels are collected are two further lists of OTO, kept apart, and neither is taken from the first.
 */
class OtoPlaces implements ListsPlacesOfACarrier
{
    public const CITY = 'city';

    private const ROWS = 500;
    private const MOST_PAGES = 200;

    public function __construct(
        private readonly OtoClient $client,
        private readonly OtoAccounts $accounts,
    ) {
    }

    public function carrier(): string
    {
        return OtoAccounts::CODE;
    }

    /** @return list<string> */
    public function levels(CarrierScope $scope): array
    {
        return [self::CITY];
    }

    /** @return array{rows: list<array<string, mixed>>, next: string|null, total: int|null, proves_the_end: bool} */
    public function page(CarrierScope $scope, string $level, ?string $after = null): array
    {
        $account = $this->accounts->account($scope->accountId);
        if ($account === null || $account->string('environment') !== $scope->environment) {
            throw new ProviderUnavailableException(translate('provider_account_missing'));
        }
        $page = max(1, (int) $after);
        $answer = $this->client->ask($account->account(), OtoOperation::Cities, ['country' => $scope->country, 'perPage' => self::ROWS, 'page' => $page]);
        $listed = (array) ($answer->data['getCities'] ?? []);
        $raw = $listed['Cities'] ?? $listed['cities'] ?? null;
        if (!$answer->ok() || !is_array($raw)) {
            throw new ProviderUnavailableException($answer->message ?? translate('oto_does_not_answer'));
        }

        $rows = array_values(array_filter(array_map(static fn (mixed $row): ?array => self::row($scope->country, $row), $raw)));
        $total = is_numeric($listed['totalCount'] ?? null) ? (int) $listed['totalCount'] : null;
        $size = max(1, (int) ($listed['perPage'] ?? self::ROWS));
        $isMore = $raw !== [] && $page < self::MOST_PAGES && ($total === null ? count($raw) >= $size : $page * $size < $total);

        return ['rows' => $rows, 'next' => $isMore ? (string) ($page + 1) : null, 'total' => $total, 'proves_the_end' => !$isMore && $total !== null];
    }

    /**
     * Reads the whole list of a country and keeps it. What is no longer listed is marked and stays, and only after a reading that came to its end.
     *
     * @return array{listed: int, missing: int, complete: bool}
     */
    public function read(ProviderConfig $account, string $country): array
    {
        $scope = new CarrierScope(carrier: OtoAccounts::CODE, accountId: (int) $account->accountId, environment: $account->string('environment'), country: $country);
        $begun = now()->startOfSecond();
        $seen = [];
        $after = null;
        do {
            $page = $this->page($scope, self::CITY, $after);
            foreach ($page['rows'] as $row) {
                $seen[$row['id']] = true;
                OtoPlace::updateOrCreate(['oto_account_id' => $account->accountId, 'identity' => $row['id']], [
                    'country' => $country, 'country_word' => $row['fields']['country'], 'state_word' => $row['fields']['state'] ?? '', 'city_word' => $row['fields']['city'],
                    'city_key' => self::key($row['fields']['city']), 'seen_at' => now(), 'missing_since' => null,
                ]);
            }
            $after = $page['next'];
        } while ($after !== null);

        $complete = $page['proves_the_end'] && ($page['total'] ?? 0) > 0 && count($seen) >= (int) floor($page['total'] * 0.95);
        $missing = $complete
            ? $this->kept($account, $country)->where('seen_at', '<', $begun)->whereNull('missing_since')->update(['missing_since' => now()])
            : 0;
        $this->markWhatIsServed($account, $country);

        return ['listed' => count($seen), 'missing' => $missing, 'complete' => $complete];
    }

    /** The place of a parcel, or null where nobody has said which of OTO's cities it is. It is never guessed and never the nearest. */
    public function destinationOf(ProviderConfig $account, array $address, string $country, ?string $chosen = null): ?OtoDestination
    {
        if ($chosen !== null) {
            return $this->destination($this->kept($account, $country)->where('identity', $chosen)->first());
        }

        $place = $this->linked($account, $address, $country);
        if ($place?->service === PlaceService::NotServed) {
            return null;
        }

        return isset($place?->fields['city'])
            ? new OtoDestination(country: $country, cityWord: $place->fields['city'], stateWord: $place->fields['state'] ?? null)
            : $this->destination($this->sameWords($account, $address, $country));
    }

    /** Cities a person may mean by a word, for them to choose from. None is chosen for them. @param list<int> $accountIds @return Collection<int, OtoPlace> */
    public function like(array $accountIds, ?string $country, string $word): Collection
    {
        $begins = mb_substr(self::key($word), 0, 3);

        return $begins === '' ? collect() : OtoPlace::whereIn('oto_account_id', $accountIds)->whereNull('missing_since')
            ->when($country !== null, static fn (Builder $rows) => $rows->where('country', $country))
            ->where('city_key', 'like', '%' . addcslashes($begins, '%_\\') . '%')->orderBy('city_word')->limit(60)->get();
    }

    /** What OTO answers about the customer's own door. Without its coordinates it is not asked: the middle of a city is not the door. */
    public function serviceAt(ProviderAccount $account, string $cityWord, ?float $latitude, ?float $longitude, ?string $pickupCode = null): PlaceService
    {
        if ($latitude === null || $longitude === null) {
            return PlaceService::Unknown;
        }
        $answer = $this->client->ask($account, OtoOperation::Coverage, array_filter([
            'city' => $cityWord, 'lat' => $latitude, 'lon' => $longitude, 'pickupLocationCode' => $pickupCode,
        ], static fn (mixed $value): bool => $value !== null));
        if (!$answer->ok() || !isset($answer->data['courierDelivery'])) {
            return PlaceService::Unknown;
        }

        return in_array(true, [$answer->data['courierDelivery'], $answer->data['bulletDelivery'] ?? false], true) ? PlaceService::Served : PlaceService::NotServed;
    }

    public static function identityOf(string $country, string $state, string $city): string
    {
        return sha1(implode('|', [strtoupper($country), self::key($state), self::key($city)]));
    }

    public static function key(string $word): string
    {
        return mb_substr(mb_strtolower(trim((string) preg_replace('/[\s\-_\'’`]+/u', ' ', $word))), 0, 191);
    }

    /** @return array<string, mixed>|null */
    private static function row(string $country, mixed $row): ?array
    {
        $city = is_array($row) ? trim((string) ($row['name'] ?? '')) : '';
        if ($city === '') {
            return null;
        }
        $state = trim((string) ($row['state'] ?? ''));

        return [
            'id' => self::identityOf($country, $state, $city), 'level' => self::CITY, 'name' => $city, 'parent' => $state === '' ? null : $state, 'names' => ['en' => $city], 'selectable' => true,
            'fields' => array_filter(['country' => trim((string) ($row['country'] ?? $country)), 'state' => $state, 'city' => $city], static fn (string $word): bool => $word !== ''),
        ];
    }

    private function kept(ProviderConfig $account, string $country): Builder
    {
        return OtoPlace::where('oto_account_id', $account->accountId)->where('country', $country);
    }

    private function markWhatIsServed(ProviderConfig $account, string $country): void
    {
        foreach (['takes_delivery' => OtoOperation::AvailableCities, 'takes_pickup' => OtoOperation::AvailableCitiesForPickup] as $column => $operation) {
            $words = $this->wordsOf($account, $operation);
            if ($words === null) {
                continue;
            }
            $this->kept($account, $country)->update([$column => false]);
            foreach (array_chunk($words, 200) as $some) {
                $this->kept($account, $country)->whereIn('city_key', $some)->update([$column => true]);
            }
        }
    }

    /** @return list<string>|null null where the list did not come whole: then nothing is concluded from it */
    private function wordsOf(ProviderConfig $account, OtoOperation $operation): ?array
    {
        $words = [];
        for ($page = 1; $page <= self::MOST_PAGES; $page++) {
            $isDelivery = $operation === OtoOperation::AvailableCities;
            $answer = $this->client->ask($account->account(), $operation, $isDelivery ? ['page' => $page, 'limit' => self::ROWS] : []);
            if (!$answer->ok()) {
                return null;
            }
            $rows = (array) ($answer->data[$isDelivery ? 'orders' : 'cities'] ?? []);
            foreach ($rows as $row) {
                $words[] = self::key((string) (is_array($row) ? ($row['city'] ?? '') : $row));
            }
            if (!$isDelivery || count($rows) < self::ROWS) {
                return $words === [] ? null : array_values(array_unique(array_filter($words)));
            }
        }

        return null;
    }

    /** What the centre of the links answers for the place of an address, or null where it has nothing to say. */
    private function linked(ProviderConfig $account, array $address, string $country): ?CarrierPlace
    {
        $cityId = $this->cityOf($address, $country);
        if ($cityId === null || !app()->bound(ResolvesPlacesForCarriers::class)) {
            return null;
        }

        return app(ResolvesPlacesForCarriers::class)->resolve(
            new CarrierScope(carrier: OtoAccounts::CODE, accountId: (int) $account->accountId, environment: $account->string('environment'), country: $country),
            $cityId,
        );
    }

    /** The number a link is made to: of `address_cities`. An address of the directory names a place of the directory, and the city it stands for is asked there. */
    private function cityOf(array $address, string $country): ?int
    {
        $cityId = (int) ($address['city_id'] ?? 0);
        if ($cityId > 0) {
            return $cityId;
        }
        $placeId = (int) ($address['geo_place_id'] ?? $address['place_id'] ?? 0);

        return $placeId > 0 && DirectorySchema::isThere() ? app(StandingLists::class)->numbersOf(country: $country, placeId: $placeId)['city_id'] : null;
    }

    /** The one listed city with exactly these words. Two of one name are told apart by their state or not at all. */
    private function sameWords(ProviderConfig $account, array $address, string $country): ?OtoPlace
    {
        $words = array_values(array_unique(array_filter([self::key((string) AddressSnapshot::cityName($address, 'en')), self::key((string) ($address['city'] ?? ''))])));
        $found = $words === [] ? collect() : $this->kept($account, $country)->whereNull('missing_since')->whereIn('city_key', $words)->get();
        if ($found->count() > 1) {
            $state = self::key((string) AddressSnapshot::regionName($address, 'en'));
            $found = $state === '' ? collect() : $found->filter(static fn (OtoPlace $place): bool => self::key($place->state_word) === $state);
        }

        return $found->count() === 1 ? $found->first() : null;
    }

    private function destination(?OtoPlace $place): ?OtoDestination
    {
        return $place === null ? null : new OtoDestination(country: $place->country, cityWord: $place->city_word, stateWord: $place->state_word ?: null, identity: $place->identity);
    }
}
