<?php

namespace App\Services\Geography\Matching;

use App\Enums\Address\CarrierPlaceNeed;
use App\Models\CarrierPlaceScope;
use App\Services\AuditLogger;
use App\Services\Geography\Contracts\ReadsAStandingList;
use App\Services\Geography\Data\CarrierScope;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;

/** The scopes that are worked with: which could be, which are, and which one answers for a parcel. Opening one opens no carrier, no destination and no market. */
final readonly class CarrierScopes
{
    public const LIVE = 'live';

    public function __construct(private CarrierLists $carriers, private CarrierAccounts $accounts, private AuditLogger $audit)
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
     * What a connected account could be worked with and is not yet: every open country of delivery, for each account of a carrier that gives out a list, or
     * that needs a linked place and cannot be asked for one: its list comes as a file.
     *
     * @return Collection<int, CarrierScope>
     */
    public function offered(): Collection
    {
        $known = CarrierPlaceScope::query()->get(['carrier', 'account_id', 'environment', 'country'])
            ->map(static fn (CarrierPlaceScope $scope): string => implode('|', [$scope->carrier, $scope->account_id, $scope->environment, $scope->country]))->flip();

        return collect([...array_keys($this->carriers->all()), ...$this->withoutAList()])
            ->flatMap(fn (string $carrier): array => $this->accounts->of($carrier)->where('isEnabled', true)->values()->all())
            ->flatMap(fn (AccountOfACarrier $account): array => array_map(
                static fn (string $country): CarrierScope => new CarrierScope(carrier: $account->carrier, accountId: $account->id, environment: $account->environment, country: $country),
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
            'levels' => $adapter === null ? $scope->levels : $adapter->levels($asked),
            'next_read_at' => $adapter === null ? $scope->next_read_at : $scope->next_read_at ?? now(),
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

    /** Null where the account is gone. */
    public function markOf(CarrierPlaceScope $scope): ?string
    {
        return $this->accounts->find(carrier: $scope->carrier, id: $scope->account_id)?->mark();
    }

    /** @return list<string> */
    private function withoutAList(): array
    {
        return array_values(array_filter(
            array_diff(array_keys((array) config('fulfillment.providers')), array_keys($this->carriers->all())),
            static fn (string $carrier): bool => CarrierPlaceNeed::of($carrier) === CarrierPlaceNeed::LinkedPlace,
        ));
    }

    /** @return list<string> */
    private function countriesOf(AccountOfACarrier $account): array
    {
        $open = StorefrontResolver::fromConfig()->countriesOffered();

        return $account->country === '' ? $open : array_values(array_unique([$account->country, ...$open]));
    }

    /** @return array<string, mixed> */
    private function summary(CarrierPlaceScope $scope): array
    {
        return $scope->only(['carrier', 'account_id', 'environment', 'country', 'service', 'origin_country', 'is_on']);
    }
}
