<?php

namespace App\Services\Geography\Matching;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Models\CarrierPlaceScope;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Services\Address\AddressSnapshot;
use App\Services\Address\LegacyCityMatcher;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\ShipmentAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The orders that stand still because an account does not know where they go, by the place of ours they wait for. It reads them and moves none. */
final readonly class WaitingOrders
{
    private const PART = 200;

    public function __construct(private LegacyCityMatcher $matcher, private PlacesToLink $places, private CarrierAccounts $accounts)
    {
    }

    /** @return array<int, int> how many orders wait, by the number of our place */
    public function byPlace(CarrierPlaceScope $scope): array
    {
        $orders = [];
        $this->each($scope, static function (array $waiting) use (&$orders): void {
            if ($waiting['place_id'] !== null) {
                $orders[$waiting['place_id']][$waiting['order_id']] = true;
            }
        });

        return array_map(count(...), $orders);
    }

    /** @return Collection<int, array{id: int, order_id: int, reference: string, place_id: int|null, text: string, since: \Carbon\CarbonInterface|null}> the longest waiting first */
    public function of(CarrierPlaceScope $scope, ?int $placeId = null, int $limit = 100): Collection
    {
        $found = collect();
        $this->each($scope, static function (array $waiting) use ($found, $placeId, $limit): bool {
            if ($placeId === null || $waiting['place_id'] === $placeId) {
                $found->push($waiting);
            }

            return $found->count() < $limit;
        });

        return $found;
    }

    /** @param callable(array<string, mixed>): (bool|void) $tell false ends it */
    private function each(CarrierPlaceScope $scope, callable $tell): void
    {
        if (!FulfillmentSchema::ready()) {
            return;
        }

        $readings = [];
        $this->shipments($scope)->chunkById(self::PART, function (Collection $part) use ($scope, $tell, &$readings): bool {
            $addresses = Order::query()->whereIn('id', $part->pluck('order_id'))->pluck('shipping_address_data', 'id');
            $waiting = $part->map(function (ProviderFulfillment $shipment) use ($addresses, &$readings): array {
                $snapshot = $addresses[$shipment->order_id] ?? null;
                $snapshot = is_string($snapshot) ? json_decode($snapshot, true) : $snapshot;
                $snapshot = is_object($snapshot) || is_array($snapshot) ? (array) $snapshot : [];

                return [
                    'id' => (int) $shipment->id,
                    'order_id' => (int) $shipment->order_id,
                    'reference' => (string) $shipment->reference,
                    'place_id' => $this->placeOf(snapshot: $snapshot, readings: $readings),
                    'text' => $snapshot === [] ? '' : AddressSnapshot::plain($snapshot, 'city'),
                    'since' => $shipment->created_at,
                ];
            });
            $ofThisCountry = $this->places->of(country: $scope->country, ids: $waiting->pluck('place_id')->filter()->unique()->values()->all());

            foreach ($waiting as $one) {
                // A place of another country is another scope's; a text nobody can place belongs to the account, and is shown wherever it is looked at.
                if (($one['place_id'] === null || $ofThisCountry->has($one['place_id'])) && $tell($one) === false) {
                    return false;
                }
            }

            return true;
        });
    }

    /** @return Builder<ProviderFulfillment> */
    private function shipments(CarrierPlaceScope $scope): Builder
    {
        $isPlatformWide = ($this->accounts->find(carrier: $scope->carrier, id: $scope->account_id)?->country ?? '') === '';

        return ProviderFulfillment::query()
            ->where('provider', $scope->carrier)
            ->where('status', FulfillmentStatus::Held->value)
            ->where('hold_reason', HoldReason::CITY_UNMAPPED)
            ->when(FulfillmentSchema::shipmentsNameTheirAccount(), static fn (Builder $query) => $query->where(static fn (Builder $account) => $account
                ->where(ShipmentAccounts::COLUMN, $scope->account_id)
                ->when($isPlatformWide, static fn (Builder $unnamed) => $unnamed->orWhereNull(ShipmentAccounts::COLUMN))));
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, int|null> $readings
     */
    private function placeOf(array $snapshot, array &$readings): ?int
    {
        if ($snapshot === []) {
            return null;
        }
        if ((int) ($snapshot['city_id'] ?? 0) > 0) {
            return (int) $snapshot['city_id'];
        }

        $city = AddressSnapshot::plain($snapshot, 'city');
        $state = AddressSnapshot::plain($snapshot, 'state');
        $asked = $city . '|' . $state;
        if (!array_key_exists($asked, $readings)) {
            $match = $this->matcher->match(cityText: $city, regionText: $state === '' ? null : $state);
            $readings[$asked] = $match->matched() ? (int) $match->city->id : null;
        }

        return $readings[$asked];
    }
}
