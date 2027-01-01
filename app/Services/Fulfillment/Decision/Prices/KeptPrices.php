<?php

namespace App\Services\Fulfillment\Decision\Prices;

use App\Models\OperationalCostEntry;
use App\Models\WhoShipsDecision;
use App\Models\WhoShipsPrice;
use App\Services\Fulfillment\Decision\Data\Candidate;
use App\Services\Fulfillment\Decision\Data\KeptPrice;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\Reason;
use App\Services\Fulfillment\Decision\KeptDecisions;
use App\Services\Fulfillment\Decision\WhoMayCarry;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Settings\TablesOfTheShop;
use Illuminate\Support\Collection;

/**
 * The price of the contract as it stood when a parcel was decided, beside its decision and not in it: who may read where a parcel goes may not for that read
 * what the shop pays. Only for the staff of the platform; nothing of it goes to a seller or a customer.
 */
final readonly class KeptPrices
{
    private const SHIPMENT = 'shipment';

    public function __construct(private WhoMayCarry $who, private TablesOfTheShop $tables)
    {
    }

    /** Written again with every look at the decision, until the parcel is booked. */
    public function keep(WhoShipsDecision $decision, ParcelAsked $parcel, ?Candidate $chosen): void
    {
        if (!$this->tables->has('who_ships_prices') || KeptDecisions::isBooked($decision)) {
            return;
        }
        $found = $chosen === null ? null : $this->who->lookUpPrice($chosen, $parcel);
        WhoShipsPrice::query()->updateOrCreate(['decision_id' => $decision->id], [
            'order_id' => $decision->order_id, 'customer_pays' => $parcel->customerPays, 'currency' => $parcel->currency,
            'tariff' => $found?->price?->toArray(), 'why_unknown' => $found?->why?->toArray(),
        ]);
    }

    /** What was kept of parcels that are in the order no more. */
    public function forgetThoseWithoutADecision(int $orderId): void
    {
        if ($this->tables->has('who_ships_prices')) {
            WhoShipsPrice::query()->where('order_id', $orderId)->whereNotIn('decision_id', WhoShipsDecision::query()->where('order_id', $orderId)->select('id'))->delete();
        }
    }

    /** @return Collection<string, MoneyOfAParcel> of every parcel of an order, by the name of the parcel */
    public function ofOrder(int $orderId): Collection
    {
        if (!$this->tables->has('who_ships_prices') || !$this->tables->has('who_ships_decisions')) {
            return new Collection();
        }
        $decisions = WhoShipsDecision::query()->where('order_id', $orderId)->orderBy('id')->get();
        $prices = WhoShipsPrice::query()->where('order_id', $orderId)->get()->keyBy('decision_id');
        $shipments = $decisions->pluck('provider_fulfillment_id')->filter();
        $billed = $shipments->isNotEmpty() && $this->tables->has('operational_cost_entries')
            ? OperationalCostEntry::query()->where('subject_type', self::SHIPMENT)->whereIn('subject_id', $shipments)->where('is_effective', true)->get()->groupBy('subject_id')
            : new Collection();

        return $decisions->mapWithKeys(function (WhoShipsDecision $decision) use ($prices, $billed): array {
            $kept = $prices->get($decision->id);
            [$real, $isWhole] = self::billed($billed->get($decision->provider_fulfillment_id, new Collection()));

            return [$decision->parcel => new MoneyOfAParcel(
                customerPays: $kept?->customer_pays, currency: $kept?->currency, tariff: KeptPrice::fromArray($kept?->tariff),
                whyNoTariff: $kept?->why_unknown === null ? null : Reason::fromArray($kept->why_unknown), real: $real, isRealWhole: $isWhole,
            )];
        });
    }

    /** Only what the company itself told counts: an estimate of ours is the contract once more. @return array{0: array<string, string>, 1: bool} */
    private static function billed(Collection $entries): array
    {
        $settled = $entries->filter(static fn (OperationalCostEntry $entry): bool => $entry->state->isSettled() && $entry->amount !== null);

        return [
            $settled->groupBy('currency')->map(static fn (Collection $of): string => (string) Money::sum($of->pluck('amount')))->all(),
            $settled->isNotEmpty() && $settled->count() === $entries->count(),
        ];
    }
}
