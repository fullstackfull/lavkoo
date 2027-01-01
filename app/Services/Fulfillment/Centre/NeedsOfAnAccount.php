<?php

namespace App\Services\Fulfillment\Centre;

use App\Models\CarrierAccount;
use App\Models\CarrierPlace;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Providers\Aramex\AramexAccount;
use App\Services\Fulfillment\Providers\Aramex\AramexPickups;
use App\Services\Fulfillment\Providers\Direct\DirectFileDesk;
use App\Services\Fulfillment\Providers\Mylerz\MylerzAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Settings\TablesOfTheShop;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What a carrier without a platform needs written in its account before a parcel can go with it: the words of its agreement, and the places it collects from. */
final readonly class NeedsOfAnAccount
{
    /** The words an agreement with Aramex gives, in the heaps the page shows them in. */
    public const TERMS = [
        'the_account' => ['account_number', 'account_entity', 'test_address', 'reference_prefix'],
        'the_service' => ['product_group', 'product_type', 'return_product_type', 'payment_type', 'payment_options', 'cash_service_code', 'contact_type', 'service_mode'],
        'units' => ['weight_unit', 'length_unit', 'volume_unit', 'volumetric_divisor', 'pickup_package_type'],
        'the_waybill' => ['label_report_id', 'label_report_type'],
    ];

    public const HOURS = ['ready_from', 'collected_until', 'closes_at'];

    private const PLACES = 'pickup_places';
    private const STATUS_MAP = 'status_map';
    private const WHERE_IT_IS = ['contact', 'phone', 'line1', 'city', 'country'];

    public function __construct(private TablesOfTheShop $tables)
    {
    }

    public static function isAskedOf(string $provider): bool
    {
        return in_array($provider, [AramexAccount::CODE, MylerzAccount::CODE], true);
    }

    /** @return array<string, mixed> */
    public function of(ProviderConfig $account): array
    {
        $isAramex = $account->provider->code() === AramexAccount::CODE;
        $places = self::placesIn($account);

        return [
            'isAramex' => $isAramex,
            'terms' => $isAramex ? self::TERMS : [],
            'kept' => $isAramex ? $account->settings() : [],
            'statusMap' => (array) $account->get(self::STATUS_MAP),
            'states' => self::statesOf($account),
            'places' => $places->map(static fn (array $place): array => $place + ['lacks' => $isAramex ? self::lacks($place) : []]),
            'warehouses' => $this->warehousesOf($account),
            'termsMissing' => $isAramex ? (new AramexAccount($account))->missingForAShipment() : [],
            'hasAPlace' => $places->contains(static fn (array $place): bool => self::isUsed($place)),
        ];
    }

    /** What a code of theirs may mean: what a carrier can say of a parcel, and whatever stands in the account already. @return list<string> */
    public static function statesOf(ProviderConfig $account): array
    {
        return array_values(array_unique([...DirectFileDesk::STATES, ...array_filter((array) $account->get(self::STATUS_MAP), is_string(...))]));
    }

    /** What the place of a parcel lacks before a courier can be asked for from the page of the parcel. @return list<string>|null null where nothing is known of the place */
    public static function hoursMissingAt(ProviderConfig $account, string $placeCode): ?array
    {
        $place = self::placesIn($account)->firstWhere('code', $placeCode);

        return $place === null ? null : self::hoursMissing($place);
    }

    /** @param array<string, string|null> $terms @param array<string, string> $statusMap */
    public function writeTerms(int $account, array $terms, array $statusMap): void
    {
        $known = array_intersect_key($terms, array_flip(Arr::flatten(self::TERMS)));
        CarrierAccountBook::of(AramexAccount::CODE)->save(id: $account, settings: array_map(static fn (?string $term): string => trim((string) $term), $known) + [self::STATUS_MAP => $statusMap]);
    }

    /** A place is changed by its code, and one without a code is new. Parcels are written down with the code, so it never changes and no place is taken out: it is put out of use. @param array<string, mixed> $said */
    public function writePlace(string $provider, int $account, ?string $code, array $said): void
    {
        $this->changePlaces($provider, $account, static function (Collection $places) use ($code, $said): Collection {
            if ($code === null) {
                return $places->push(['code' => self::nextCode($places)] + $said);
            }
            abort_unless($places->contains('code', $code), 404);

            return $places->map(static fn (array $place): array => ($place['code'] ?? null) === $code ? array_replace($place, $said) : $place);
        });
    }

    /** @param Closure(Collection<int, array<string, mixed>>): Collection<int, array<string, mixed>> $change */
    private function changePlaces(string $provider, int $account, Closure $change): void
    {
        DB::transaction(static function () use ($provider, $account, $change): void {
            CarrierAccount::query()->ofProvider($provider)->whereKey($account)->lockForUpdate()->firstOrFail();
            $book = CarrierAccountBook::of($provider);
            $book->save(id: $account, settings: [self::PLACES => $change(self::placesIn($book->account($account)))->values()->all()]);
        });
    }

    /** @return Collection<int, array<string, mixed>> */
    private static function placesIn(ProviderConfig $account): Collection
    {
        return collect((array) $account->get(self::PLACES))->filter(static fn (mixed $place): bool => is_array($place) && ($place['code'] ?? '') !== '')->values();
    }

    private static function nextCode(Collection $places): string
    {
        $number = $places->count() + 1;
        while ($places->contains('code', 'P' . $number)) {
            $number++;
        }

        return 'P' . $number;
    }

    private static function isUsed(array $place): bool
    {
        return filter_var($place['is_used'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<string> */
    private static function lacks(array $place): array
    {
        return [...array_values(array_filter(self::WHERE_IT_IS, static fn (string $word): bool => trim((string) ($place[$word] ?? '')) === '')), ...self::hoursMissing($place)];
    }

    /** @return list<string> */
    private static function hoursMissing(array $place): array
    {
        return AramexPickups::hoursOf($place) !== null ? [] : array_values(array_filter(self::HOURS, static fn (string $hour): bool => trim((string) ($place[$hour] ?? '')) === ''));
    }

    /** Which warehouse of ours the desk of the company says a place is. @return Collection<string, string|null> */
    private function warehousesOf(ProviderConfig $account): Collection
    {
        return !$this->tables->has('carrier_places') ? collect() : CarrierPlace::query()->with('warehouse')->ofAccount($account->provider->code(), (string) $account->accountId)->where('is_active', true)->get()
            ->mapWithKeys(static fn (CarrierPlace $place): array => [(string) $place->place_code => $place->warehouse?->name]);
    }
}
