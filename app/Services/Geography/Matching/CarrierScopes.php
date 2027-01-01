<?php

namespace App\Services\Geography\Matching;

use App\Models\CarrierPlaceScope;
use App\Models\IntegrationSetting;
use App\Services\AuditLogger;
use App\Services\Geography\Contracts\ReadsAStandingList;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;

/** The scopes that are worked with: which could be, which are, and which one answers for a parcel. Opening one opens no carrier, no destination and no market. */
final readonly class CarrierScopes
{
    public const LIVE = 'live';

    public function __construct(private CarrierLists $carriers, private AuditLogger $audit)
    {
    }

    /**
     * The one that answers: the one of this very service and origin, and else the one that says its list is the same for all of them. Never another account's,
     * environment's or country's.
     */
    public function of(CarrierScope $asked): ?CarrierPlaceScope
    {
        return CarrierPlaceScope::query()->on()
            ->where(['carrier' => $asked->carrier, 'account_id' => $asked->accountId, 'environment' => $asked->environment, 'country' => strtoupper($asked->country)])
            ->whereIn('service', array_unique([(string) $asked->service, '']))
            ->whereIn('origin_country', array_unique([strtoupper((string) $asked->originCountry), '']))
            ->get()
            ->sortByDesc(static fn (CarrierPlaceScope $scope): int => ($scope->service === '' ? 0 : 2) + ($scope->origin_country === '' ? 0 : 1))
            ->first();
    }

    /**
     * What a connected account could be worked with and is not yet: every open country of delivery, for each account of a carrier that gives out a list.
     *
     * @return Collection<int, CarrierScope>
     */
    public function offered(): Collection
    {
        $known = CarrierPlaceScope::query()->get(['carrier', 'account_id', 'environment', 'country'])
            ->map(static fn (CarrierPlaceScope $scope): string => implode('|', [$scope->carrier, $scope->account_id, $scope->environment, $scope->country]))->flip();

        return IntegrationSetting::query()->whereIn('provider', array_keys($this->carriers->all()))->where('enabled', true)->orderBy('id')->get()
            ->flatMap(fn (IntegrationSetting $account): array => array_map(
                fn (string $country): CarrierScope => new CarrierScope(carrier: (string) $account->provider, accountId: (int) $account->id, environment: self::environmentOf($account), country: $country),
                $this->countriesOf($account),
            ))
            ->reject(static fn (CarrierScope $scope): bool => $known->has(implode('|', [$scope->carrier, $scope->accountId, $scope->environment, $scope->country])))
            ->values();
    }

    public function open(CarrierScope $asked): CarrierPlaceScope
    {
        $adapter = $this->carriers->of($asked->carrier);
        $scope = CarrierPlaceScope::query()->firstOrNew([
            'carrier' => $asked->carrier,
            'account_id' => $asked->accountId,
            'environment' => $asked->environment,
            'country' => strtoupper($asked->country),
            'service' => (string) $asked->service,
            'origin_country' => strtoupper((string) $asked->originCountry),
        ]);
        $scope->forceFill([
            'is_on' => true,
            'standing_list' => $adapter instanceof ReadsAStandingList ? $adapter->standingList($asked) : null,
            'levels' => $adapter?->levels($asked),
            'next_read_at' => $scope->next_read_at ?? now(),
        ]);
        $scope->account_mark ??= $this->markOf($scope);
        $scope->save();
        $this->audit->record(action: 'carrier_place_scope.opened', subject: ['type' => 'carrier_place_scope', 'id' => $scope->id], after: $this->summary($scope), country: $scope->country);

        return $scope;
    }

    /** What was linked stays where it is, for the day the carrier is connected again. */
    public function close(CarrierPlaceScope $scope): void
    {
        $scope->forceFill(['is_on' => false])->save();
        $this->audit->record(action: 'carrier_place_scope.closed', subject: ['type' => 'carrier_place_scope', 'id' => $scope->id], after: $this->summary($scope), country: $scope->country);
    }

    /** Tells the account behind a number from another one that was put in its place, without a secret going into it. Null where the account is gone. */
    public function markOf(CarrierPlaceScope $scope): ?string
    {
        $account = IntegrationSetting::query()->where('provider', $scope->carrier)->find($scope->account_id);
        if ($account === null) {
            return null;
        }

        $named = array_intersect_key((array) $account->settings, array_flip((array) config('carrier_places.settings_that_name_an_account')));
        ksort($named);

        return hash('sha256', (string) json_encode([(string) $account->base_url, array_map(static fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '', $named)]));
    }

    public static function environmentOf(IntegrationSetting $account): string
    {
        $named = ((array) $account->settings)['environment'] ?? null;

        return is_string($named) && preg_match('/^[a-z_]{1,16}$/', $named) === 1 ? $named : self::LIVE;
    }

    /** @return list<string> */
    private function countriesOf(IntegrationSetting $account): array
    {
        $open = StorefrontResolver::fromConfig()->countriesOffered();

        return (string) $account->country === '' ? $open : array_values(array_unique([(string) $account->country, ...$open]));
    }

    /** @return array<string, mixed> */
    private function summary(CarrierPlaceScope $scope): array
    {
        return $scope->only(['carrier', 'account_id', 'environment', 'country', 'service', 'origin_country', 'is_on']);
    }
}
