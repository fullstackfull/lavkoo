<?php

namespace App\Services\Fulfillment\OwnGoods;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HowItIsBooked;
use App\Enums\Fulfillment\WhoShipsOutcome;
use App\Models\CarrierPlace;
use App\Models\Order;
use App\Models\ProviderFulfillment;
use App\Models\WhoShipsDecision;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\Parcels\WhoShipsAnOrder;
use App\Services\Fulfillment\Decision\Prices\KeptPrices;
use App\Services\Fulfillment\Depots\CarrierDesks;
use App\Services\Fulfillment\Depots\NotDone;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Makes the shipments of an order out of what was decided for its parcels: each parcel one shipment, by the company, service and lines that were kept. A
 * parcel gets its shipment once. Nothing leaves here; the one dispatcher asks the rules again before it books.
 *
 * Only for companies that bring the shop's own goods and whose parcels lie in the shared book. A parcel of a company with a page of its own, of a supplier,
 * or one that a store prepares for another company to drive, is left for the hand or the road that makes it.
 */
final readonly class ShipmentsOfTheDecisions
{
    public function __construct(
        private WhoShipsAnOrder $whoShips,
        private KeptDecisions $kept,
        private ParcelsOfOwnGoods $parcels,
        private CarrierDesks $desks,
        private ProviderRegistry $carriers,
        private KeptPrices $prices,
    ) {
    }

    public function isAsked(): bool
    {
        return $this->whoShips->isAsked();
    }

    /**
     * @return array{made: list<int>, waiting: array<string, string>} the shipments that were made, and why a parcel has none yet, by its name
     */
    public function makeFor(int $orderId): array
    {
        $told = ['made' => [], 'waiting' => []];
        if (!$this->isAsked() || $this->waitingIn([$orderId])->doesntExist()) {
            return $told;
        }

        foreach ($this->kept->ofOrder($orderId)->keys() as $name) {
            try {
                $shipment = $this->makeOne($orderId, (string) $name);
            } catch (NotDone $why) {
                $told['waiting'][$name] = $why->getMessage();
                continue;
            }
            if ($shipment !== null) {
                $told['made'][] = (int) $shipment->id;
            }
        }

        return $told;
    }

    /**
     * Makes the shipment of one parcel with what a person says the company should know of it. It waits like every other until it is released.
     *
     * @throws NotDone
     */
    public function makeWith(int $orderId, string $name, BoxOfAParcel $box): ProviderFulfillment
    {
        return ($this->isAsked() ? $this->makeOne($orderId, $name, $box) : null) ?? throw new NotDone(translate('this_parcel_has_its_shipment_or_is_not_made_here'));
    }

    /**
     * The kept parcels that could have a shipment made here and have none.
     *
     * @param list<int>|null $orderIds all orders where null
     * @return Builder<WhoShipsDecision>
     */
    public function waitingIn(?array $orderIds = null): Builder
    {
        $companies = array_values(array_filter(array_keys((array) config('fulfillment.providers')), ParcelsOfOwnGoods::isFor(...)));

        return WhoShipsDecision::query()
            ->where('outcome', WhoShipsOutcome::Chosen->value)->whereIn('provider', $companies)->whereNull('booked_at')
            ->where(static fn (Builder $open) => $open->whereNull('provider_fulfillment_id')->orWhereExists(self::cancelledOfAnother(...)))
            ->when($orderIds !== null, static fn (Builder $rows) => $rows->whereIn('order_id', $orderIds));
    }

    /** The parcel was given to another account since, and the shipment the first one had is cancelled. One that was cancelled and not given anew is a person's. */
    private static function cancelledOfAnother(QueryBuilder $shipments): void
    {
        $shipments->selectRaw('1')->from('provider_fulfillments')->whereColumn('provider_fulfillments.id', 'who_ships_decisions.provider_fulfillment_id')
            ->where('provider_fulfillments.status', FulfillmentStatus::Cancelled->value)
            ->where(static fn (QueryBuilder $another) => $another->whereColumn('provider_fulfillments.provider', '!=', 'who_ships_decisions.provider')
                ->orWhereRaw('coalesce(provider_fulfillments.' . ShipmentAccounts::COLUMN . ', 0) != coalesce(who_ships_decisions.account_id, 0)'));
    }

    /** @throws NotDone */
    private function makeOne(int $orderId, string $name, BoxOfAParcel $box = new BoxOfAParcel()): ?ProviderFulfillment
    {
        $row = $this->waitingIn([$orderId])->where('parcel', $name)->first();
        $answer = $row === null ? null : WhoShips::fromArray($row->decision);
        if ($answer?->chosen === null || !self::isOfOneCompany($answer->chosen) || $answer->chosen->booking === HowItIsBooked::Rehearsed) {
            return null;
        }

        $account = $this->accountOf($answer->chosen->account);
        $plan = new ParcelPlan(
            order: Order::findOrFail($orderId),
            account: $account,
            decision: FrozenDecision::of($answer),
            units: array_column($row->goods['lines'] ?? [], 'units', 'line') ?: throw new NotDone(translate('nothing_of_this_order_is_left_to_send')),
            leavesFrom: self::placeOf($row, $account),
            box: $box,
        );
        // The company may be asked for a place or a price here, so nothing is locked yet.
        $seen = $this->parcels->look($plan);
        // A price the company itself told for this very parcel comes before the one of its contract.
        $contract = ($seen['facts']?->price ?? $plan->decision->price) === null ? $this->prices->ofOrder($orderId)->get($name)?->tariff : null;
        $plan = $contract === null ? $plan : $plan->with($plan->decision->pricedBy($contract));

        return DB::transaction(function () use ($orderId, $name, $row, $plan, $seen): ?ProviderFulfillment {
            // The order first and then its decisions: whoever books or decides takes them in the same turn.
            Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $now = $this->waitingIn([$orderId])->where('parcel', $name)->lockForUpdate()->first();
            if ($now === null || $now->decision !== $row->decision || $now->goods !== $row->goods) {
                return null;
            }
            $shipment = $this->parcels->make($plan, $seen);
            $now->forceFill(['provider_fulfillment_id' => $shipment->id])->save();

            return $shipment;
        });
    }

    private static function isOfOneCompany(Candidate $chosen): bool
    {
        return $chosen->preparedBy === null || $chosen->preparedBy->is($chosen->account);
    }

    /** What the company calls the warehouse the goods lie in, where exactly one of its places is that warehouse. */
    private static function placeOf(WhoShipsDecision $row, ProviderConfig $account): string
    {
        $warehouse = $row->goods['place']['warehouse_id'] ?? null;
        $places = $warehouse === null ? collect() : CarrierPlace::query()->ofAccount($account->provider->code(), CarrierDesks::keyOf($account))
            ->where('warehouse_id', $warehouse)->where('is_active', true)->limit(2)->pluck('place_code');

        return $places->count() === 1 ? (string) $places->first() : '';
    }

    /** @throws NotDone */
    private function accountOf(AccountOfACompany $chosen): ProviderConfig
    {
        $carrier = $this->carriers->identity($chosen->provider);
        foreach ($carrier === null ? [] : $this->desks->accountsOf($carrier) as $account) {
            if (StandingOfAccounts::named($account)->is($chosen)) {
                return $account;
            }
        }

        throw new NotDone(translate('this_account_is_not_known_here'));
    }
}
