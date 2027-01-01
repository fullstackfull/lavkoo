<?php

namespace App\Services\Fulfillment\Depots;

use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\CarrierMoneyLine;
use App\Models\OperationalCostEntry;
use App\Models\ProviderFulfillment;
use App\Services\OperationalCosts\CostLedger;
use App\Services\OperationalCosts\Data\CostDraft;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use App\Services\OperationalCosts\Support\OperationalCostsSwitch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Books what the wallet of a shipping company really took for a parcel, each service by itself, as one net figure: what was charged without what was given
 * back. What the company tells only in a statement is booked the same way, and the wallet comes
 * before it. A service a bill was approved for is the bill's, and is not told a second time; the bill takes the place of what was booked here the same way.
 */
class CostsOfACarrier
{
    public const SOURCE = 'carrier_wallet';

    public function __construct(private readonly CostLedger $ledger, private readonly FxConverter $rates, private readonly CarrierDesks $desks)
    {
    }

    /** @return int how many figures were written */
    public function book(int $parcelId): int
    {
        if (!OperationalCostsSwitch::enabled()) {
            return 0;
        }

        return DB::transaction(function () use ($parcelId): int {
            $parcel = ProviderFulfillment::query()->whereKey($parcelId)->lockForUpdate()->first();
            if ($parcel === null) {
                return 0;
            }
            // Without its currency a figure is no amount of money, and with an unknown service it is no cost of anything.
            $services = CarrierMoneyLine::query()->where('provider_fulfillment_id', $parcelId)->whereIn('told_by', [CarrierMoneyLine::WALLET, CarrierMoneyLine::STATEMENT])
                ->whereIn('kind', [CarrierMoneyLine::CHARGE, CarrierMoneyLine::REFUND, CarrierMoneyLine::REVOKED])->whereNotNull('currency')->whereNotNull('component')->orderBy('id')->get()
                ->groupBy(static fn (CarrierMoneyLine $line): string => $line->component . '|' . $line->currency)
                ->map(static fn (Collection $told): Collection => $told->contains('told_by', CarrierMoneyLine::WALLET) ? $told->where('told_by', CarrierMoneyLine::WALLET) : $told);

            return $services->sum(fn (Collection $lines): int => $this->bookService($parcel, $lines));
        });
    }

    /** An approved bill names this service of this parcel: what the wallet had booked for it is taken out with an equal figure against it. */
    public function giveWayToTheBill(int $parcelId, CostComponent $component, ?int $by): void
    {
        $booked = OperationalCostEntry::query()->where('subject_type', 'shipment')->where('subject_id', $parcelId)->where('cost_component', $component->value)
            ->where('source', self::SOURCE)->where('is_effective', true)->get();
        foreach ($booked as $entry) {
            $this->ledger->reverse($entry, $by, 'the_bill_names_this_service');
        }
    }

    /** A statement was taken back: what no line tells of any more is worth nothing in the books, in the same place, so that the statement can be taken again. */
    public function giveBackWhatNoLineTells(int $parcelId): void
    {
        if (!OperationalCostsSwitch::enabled()) {
            return;
        }
        $told = CarrierMoneyLine::query()->where('provider_fulfillment_id', $parcelId)->whereIn('told_by', [CarrierMoneyLine::WALLET, CarrierMoneyLine::STATEMENT])
            ->whereIn('kind', [CarrierMoneyLine::CHARGE, CarrierMoneyLine::REFUND, CarrierMoneyLine::REVOKED])->whereNotNull('component')->get()
            ->map(static fn (CarrierMoneyLine $line): string => $line->component . '|' . $line->currency);
        $booked = OperationalCostEntry::query()->where('subject_type', 'shipment')->where('subject_id', $parcelId)->where('source', self::SOURCE)->where('is_effective', true)->get()
            ->reject(static fn (OperationalCostEntry $entry): bool => $told->contains($entry->component()?->value . '|' . $entry->currency) || Money::ofNullable($entry->amount)?->isZero() !== false);
        foreach ($booked as $entry) {
            $this->ledger->record(new CostDraft(
                subjectType: 'shipment', subjectId: $parcelId, component: $entry->component(), state: CostState::Actual, amount: Money::zero(), currency: $entry->currency, periodDate: now(),
                source: self::SOURCE, identity: 'taken-back:' . $entry->id, serviceRef: 'wallet:' . $entry->currency, orderId: $entry->order_id, providerFulfillmentId: $parcelId, provider: $entry->provider,
                baseAmount: Money::zero(), baseCurrency: $this->rates->baseCurrency(),
            ));
        }
    }

    /** @param Collection<int, CarrierMoneyLine> $lines */
    private function bookService(ProviderFulfillment $parcel, Collection $lines): int
    {
        $first = $lines->first();
        $component = CostComponent::from($first->component);
        $isBilled = OperationalCostEntry::query()->where('subject_type', 'shipment')->where('subject_id', $parcel->id)->where('cost_component', $component->value)
            ->where('source', 'invoice')->where('is_effective', true)->exists();
        if ($isBilled) {
            return 0;
        }
        $sum = static fn (string $kind): Money => Money::sum($lines->where('kind', $kind)->pluck('amount')->all());
        $revoked = $sum(CarrierMoneyLine::REVOKED);
        if ($revoked->compareTo($sum(CarrierMoneyLine::REFUND)) > 0) {
            return 0;
        }
        $net = $sum(CarrierMoneyLine::CHARGE)->plus($revoked)->minus($sum(CarrierMoneyLine::REFUND));
        $inBooks = $this->rates->convert($net, $first->currency, $this->rates->baseCurrency());
        $day = $lines->max('happened_at') ?? now();

        $outcome = $this->ledger->record(new CostDraft(
            subjectType: 'shipment', subjectId: (int) $parcel->id, component: $component, state: CostState::Actual, amount: $net, currency: $first->currency,
            periodDate: $day, source: self::SOURCE,
            identity: 'wallet:' . hash('sha256', $lines->map(static fn (CarrierMoneyLine $line): string => implode(':', [$line->external_key, $line->kind, Money::of($line->amount)->toStorage()]))->implode('|')),
            serviceRef: 'wallet:' . $first->currency, orderId: (int) $parcel->order_id, providerFulfillmentId: (int) $parcel->id, provider: $parcel->provider,
            externalReference: (string) $lines->last()->external_key, calcInputs: array_filter(['lines' => $lines->pluck('external_key')->all(), 'tax_in_charges' => $this->desks->of($parcel->provider, CarrierDesks::accountKeyOf($parcel))->tax_in_charges]), occurredAt: $day,
            fxRate: $inBooks['rate'] ?? null, baseAmount: $inBooks['amount'] ?? null, baseCurrency: $inBooks === null ? null : $this->rates->baseCurrency(), retiresEstimates: true,
        ));

        return $outcome->wroteSomething() ? 1 : 0;
    }
}
