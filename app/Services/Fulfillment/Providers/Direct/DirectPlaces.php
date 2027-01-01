<?php

namespace App\Services\Fulfillment\Providers\Direct;

use App\Enums\Geography\PlaceService;
use App\Models\DirectPlace;
use App\Services\Address\AddressSnapshot;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Geography\Contracts\ListsPlacesOfACarrier;
use App\Services\Geography\Contracts\ResolvesPlacesForCarriers;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Geography\Matching\PlacesToLink;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The places a company lists, for each account and service by itself: a governorate, and below it the smaller places a parcel is sent to.
 *
 * A name alone is never a place. The same one stands in several governorates, so it is taken only together with the governorate above it, and where that
 * leaves two, or none, a person says which.
 */
abstract class DirectPlaces implements ListsPlacesOfACarrier
{
    public function __construct(protected readonly DirectAccounts $accounts)
    {
    }

    /** @return list<array<string, mixed>> columns of `direct_places`, the whole list @throws ProviderUnavailableException where it does not come whole */
    abstract protected function wholeList(ProviderConfig $account, string $country): array;

    public function carrier(): string
    {
        return $this->accounts::code();
    }

    /** @return list<string> */
    public function levels(CarrierScope $scope): array
    {
        return [PlacesToLink::REGION, PlacesToLink::CITY];
    }

    /** @return array{rows: list<array<string, mixed>>, next: string|null, total: int|null, proves_the_end: bool} */
    public function page(CarrierScope $scope, string $level, ?string $after = null): array
    {
        $account = $this->accounts->account($scope->accountId);
        if ($account === null || $account->string('environment') !== $scope->environment || $account->string('service') !== $scope->service || $account->country !== $scope->country) {
            throw new ProviderUnavailableException(translate('provider_account_missing'));
        }
        $places = $this->wholeList($account, $scope->country);
        $rows = $level === PlacesToLink::REGION
            ? collect($places)->unique('parent_identity')->map(static fn (array $place): array => [
                'id' => $place['parent_identity'], 'level' => PlacesToLink::REGION, 'name' => $place['parent_en'] ?: $place['parent_ar'], 'parent' => null,
                'names' => array_filter(['en' => $place['parent_en'], 'ar' => $place['parent_ar']]), 'selectable' => false, 'coverage' => null, 'fields' => [],
            ])->values()->all()
            : array_map(static fn (array $place): array => [
                'id' => $place['identity'], 'level' => PlacesToLink::CITY, 'name' => $place['place_en'] ?: $place['place_ar'], 'names' => array_filter(['en' => $place['place_en'], 'ar' => $place['place_ar']]),
                'parent' => $place['parent_identity'], 'parent_names' => array_filter(['en' => $place['parent_en'], 'ar' => $place['parent_ar']]), 'selectable' => true,
                'coverage' => match ($place['takes_delivery']) {
                    true => 'served',
                    false => 'not_served',
                    default => null,
                },
                'fields' => $place['fields'],
            ], $places);

        return ['rows' => $rows, 'next' => null, 'total' => count($rows), 'proves_the_end' => $rows !== []];
    }

    /** Reads the whole list of an account and keeps it. What is no longer in it is marked and stays. @return array{listed: int, missing: int} @throws DirectRefusal */
    public function read(ProviderConfig $account): array
    {
        $this->accounts->mustBeOpen($account, DirectSwitch::Matching);

        return $this->keep($account, $this->wholeList($account, $account->country));
    }

    /** The place of a parcel, or null where nobody has said which of the company's it is. It is never guessed and never the nearest. */
    public function destinationOf(ProviderConfig $account, array $address, ?string $chosen = null): ?DirectDestination
    {
        if ($chosen !== null) {
            return self::destination($this->kept($account)->where('identity', $chosen)->first());
        }

        return $this->linked($account, $address) ?? self::destination($this->sameWords($account, $address));
    }

    /** Places a person may mean by a word, for them to choose from. None is chosen for them. @return Collection<int, DirectPlace> */
    public function like(ProviderConfig $account, string $word): Collection
    {
        $part = '%' . addcslashes(trim($word), '%_\\') . '%';

        return trim($word) === '' ? collect() : $this->kept($account)->whereNull('missing_since')
            ->where(static fn (Builder $rows): Builder => $rows->where('place_en', 'like', $part)->orWhere('place_ar', 'like', $part))->orderBy('parent_en')->orderBy('place_en')->limit(60)->get();
    }

    /** @param list<array<string, mixed>> $places @return array{listed: int, missing: int} */
    protected function keep(ProviderConfig $account, array $places): array
    {
        $begun = now()->startOfSecond();
        foreach ($places as $place) {
            DirectPlace::updateOrCreate(
                ['direct_account_id' => $account->accountId, 'identity' => $place['identity']],
                $place + ['country' => $account->country, 'seen_at' => now(), 'missing_since' => null],
            );
        }
        $missing = $places === [] ? 0 : DirectPlace::where('direct_account_id', $account->accountId)->where('seen_at', '<', $begun)->whereNull('missing_since')->update(['missing_since' => now()]);

        return ['listed' => count($places), 'missing' => $missing];
    }

    protected static function key(string $word): string
    {
        $plain = strtr(mb_strtolower($word), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);

        return trim((string) preg_replace('/[\s\-_\'’`.]+/u', ' ', $plain));
    }

    private function kept(ProviderConfig $account): Builder
    {
        return DirectPlace::where('direct_account_id', $account->accountId)->where('country', $account->country);
    }

    private function linked(ProviderConfig $account, array $address): ?DirectDestination
    {
        $placeId = (int) ($address['place_id'] ?? 0);
        if ($placeId <= 0 || !app()->bound(ResolvesPlacesForCarriers::class)) {
            return null;
        }
        $place = app(ResolvesPlacesForCarriers::class)->resolve(new CarrierScope(
            carrier: $this->carrier(),
            accountId: (int) $account->accountId,
            environment: $account->string('environment'),
            country: $account->country,
            service: $account->string('service'),
        ), $placeId);

        return $place->service === PlaceService::NotServed || $place->fields === [] ? null : new DirectDestination(fields: $place->fields);
    }

    private function sameWords(ProviderConfig $account, array $address): ?DirectPlace
    {
        $governorate = self::keysOf([AddressSnapshot::regionName($address, 'en'), AddressSnapshot::regionName($address, 'ar')]);
        $names = self::keysOf([AddressSnapshot::district($address), AddressSnapshot::cityName($address, 'en'), AddressSnapshot::cityName($address, 'ar'), $address['city'] ?? null]);
        if ($governorate === [] || $names === []) {
            return null;
        }
        $within = $this->kept($account)->whereNull('missing_since')->get()->filter(static fn (DirectPlace $place): bool => array_intersect($governorate, self::keysOf([$place->parent_en, $place->parent_ar])) !== []);
        foreach ($names as $name) {
            $found = $within->filter(static fn (DirectPlace $place): bool => in_array($name, self::keysOf([$place->place_en, $place->place_ar]), true));
            if ($found->isNotEmpty()) {
                return $found->count() === 1 ? $found->first() : null;
            }
        }

        return null;
    }

    /** @param list<mixed> $words @return list<string> */
    private static function keysOf(array $words): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (mixed $word): string => self::key((string) $word), $words), static fn (string $key): bool => $key !== '')));
    }

    private static function destination(?DirectPlace $place): ?DirectDestination
    {
        return $place === null || $place->missing_since !== null || $place->takes_delivery === false ? null : new DirectDestination(fields: $place->fields, identity: $place->identity);
    }
}
