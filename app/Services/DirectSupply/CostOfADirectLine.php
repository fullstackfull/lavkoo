<?php

namespace App\Services\DirectSupply;

use App\Enums\DirectSupply\DirectOrderState;
use App\Enums\DirectSupply\GoodsSource;
use App\Enums\DirectSupply\SupplyRole;
use App\Enums\OperationalCosts\CostComponent;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrderLine;
use App\Models\OperationalCostEntry;
use App\Models\SupplierBillShare;
use App\Models\SupplySource;
use App\Services\DirectSupply\Support\SupplySwitches;
use App\Services\DirectSupply\Support\WhoseSale;
use App\Services\OperationalCosts\CostLedger;
use App\Services\OperationalCosts\Data\CostDraft;
use App\Services\OperationalCosts\Data\RecordOutcome;
use App\Services\OperationalCosts\InventoryCostLayerService;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleLine;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What the goods of a line cost that a supplier sent straight to the customer.
 *
 * It is never taken from the cost layers of our stock, and there is one figure for the line: an ESTIMATE at what the supplier said until their bill comes, the bill for the units
 * it covers with the estimate for the rest while it covers only some, and ACTUAL once every unit is billed and it is decided what becomes of the tax on it. A return of the customer changes none of it: that is the supplier's
 * credit note to do, and until then a claim stands beside the cost.
 *
 * A sale in days whose books are closed keeps its entry; the difference is written into the open days.
 */
class CostOfADirectLine
{
    /** Where such a cost comes from. The bill itself is the document of the books, so an entry of this source is never told to them a second time. */
    public const SOURCE = 'supplier_bill';

    public function __construct(
        private readonly CostLedger $ledger,
        private readonly InventoryCostLayerService $layers,
        private readonly FxConverter $fx,
        private readonly WhoseSale $whose,
        private readonly ClosedBooks $closedBooks,
    ) {
    }

    /** @return array<string, RecordOutcome|null> what became of each line a supplier sends, by `type:id`; every other line is not in it */
    public function refresh(SaleDocument $sale): array
    {
        if (!SupplySwitches::wasEverOn() || !Schema::hasTable('supply_sources')) {
            return [];
        }
        $sources = SupplySource::query()->where('sale_type', $sale->subjectType)->where('sale_id', $sale->subjectId)->where('source', GoodsSource::SupplierDirect->value)
            ->get()->keyBy(static fn (SupplySource $source): string => $source->line_type . ':' . $source->line_id);
        if ($sources->isEmpty()) {
            return [];
        }

        $outcomes = [];
        foreach ($sale->lines as $line) {
            $source = $sources->get($line->targetType . ':' . $line->targetId);
            if ($source !== null) {
                $this->takeBackWhatOurStockGave(sale: $sale, line: $line);
                $outcomes[$line->targetType . ':' . $line->targetId] = $this->record(sale: $sale, line: $line, source: $source);
            }
        }

        return $outcomes;
    }

    private function record(SaleDocument $sale, SaleLine $line, SupplySource $source): ?RecordOutcome
    {
        $cost = $source->role === SupplyRole::Mediates->value ? $this->handedOn($sale, $line, $source) : $this->bought($sale, $line);
        $closedUntil = $this->closedBooks->until(companyId: $this->whose->of(sale: $sale)['company']);
        if ($closedUntil === null || CarbonImmutable::parse($sale->occurredAt->toDateString())->gt($closedUntil)) {
            return $this->ledger->record($this->draft($sale, $line, $cost, serviceRef: '', day: CarbonImmutable::parse($sale->occurredAt)));
        }

        return $this->intoTheOpenDays($sale, $line, $cost, $closedUntil);
    }

    /** What the closed days already say stays as it is; only the difference to it is written, and on an open day. */
    private function intoTheOpenDays(SaleDocument $sale, SaleLine $line, array $cost, CarbonImmutable $closedUntil): ?RecordOutcome
    {
        $slot = 'after-close:' . $closedUntil->toDateString();
        $entries = OperationalCostEntry::query()->where('subject_type', $line->targetType)->where('subject_id', $line->targetId)
            ->where('cost_component', CostComponent::SupplierCost->value)->where('is_effective', true)->get();
        $closed = $entries->filter(static fn (OperationalCostEntry $entry): bool => $entry->period_date->toDateString() <= $closedUntil->toDateString() && $entry->state !== CostState::Disputed);
        if ($cost['amount'] === null || ($closed->isNotEmpty() && $closed->contains(static fn (OperationalCostEntry $entry): bool => $entry->amount !== null && $entry->currency !== $cost['currency']))) {
            return null;
        }
        $difference = $cost['amount']->minus(Money::sum($closed->pluck('amount')));
        $openDay = CarbonImmutable::now()->max($closedUntil->addDay());
        $isWritten = $entries->contains(static fn (OperationalCostEntry $entry): bool => $entry->period_date->toDateString() > $closedUntil->toDateString());
        // An estimate of the closed days that turned out right is still said to be final, with nothing added to it.
        $settles = $cost['state'] === CostState::Actual && $closed->contains(static fn (OperationalCostEntry $entry): bool => $entry->state === CostState::Estimated);
        if ($difference->isZero() && !$isWritten && !$settles) {
            return null;
        }
        $base = $cost['base'] === null ? null : $cost['base']->minus(Money::sum($closed->pluck('base_amount')));

        return $this->ledger->record($this->draft($sale, $line, ['amount' => $difference, 'base' => $base, 'inputs' => $cost['inputs'] + ['closed_until' => $closedUntil->toDateString()]] + $cost, serviceRef: $slot, day: $openDay));
    }

    /** @return array{amount: ?Money, base: ?Money, currency: string, state: CostState, why: ?string, inputs: array<string, mixed>} */
    private function bought(SaleDocument $sale, SaleLine $line): array
    {
        $asked = DirectOrderLine::query()->where('line_type', $line->targetType)->where('line_id', $line->targetId)->with('directOrder')->orderBy('id')->get();
        $isOff = $sale->isCancelled() || $line->quantity < 1;
        $open = Money::zero();
        $estimate = Money::zero();
        $isUnknown = false;
        $currency = $asked->last()?->currency ?? ($sale->currency !== '' ? $sale->currency : $this->fx->baseCurrency());
        $shares = $this->shares($asked);
        foreach ($asked as $one) {
            $isNotAsked = DirectOrderState::from($one->directOrder->state)->isBeforeTheRequest();
            $units = $isOff && $isNotAsked ? Money::zero() : Money::of($one->quantity)->minus($one->quantity_called_off);
            $billed = Money::sum($shares->where('direct_order_line_id', $one->id)->filter(static fn (SupplierBillShare $share): bool => Money::of($share->quantity)->isPositive())->pluck('quantity'));
            $left = $units->minus($billed)->max(Money::zero());
            $open = $open->plus($left);
            if ($left->isPositive()) {
                $isUnknown = $isUnknown || $one->unit_cost === null;
                $estimate = $estimate->plus(Money::of($one->unit_cost ?? 0)->times($left));
            }
        }
        $inputs = ['units_not_billed' => $open->toStorage(), 'estimate' => $estimate->toStorage(), 'bills' => $shares->pluck('id')->all(), 'billed' => Money::sum($shares->pluck('amount'))->toStorage()];
        if ($isUnknown || ($asked->isEmpty() && !$isOff)) {
            return $this->unknown($currency, $asked->isEmpty() ? 'supplier_not_asked_yet' : 'supplier_cost_unknown', $inputs);
        }

        $isUndecided = $this->hasATaxNobodyDecided($shares);
        $state = $open->isPositive() || $isUndecided ? CostState::Estimated : CostState::Actual;
        $currencies = $shares->pluck('currency')->when($open->isPositive(), static fn (Collection $all): Collection => $all->push($currency))->unique();
        $estimateInBase = $this->fx->convert($estimate, $currency, $this->fx->baseCurrency())['amount'] ?? null;
        $isBaseKnown = $shares->every(static fn (SupplierBillShare $share): bool => $share->costInBase() !== null) && ($open->isZero() || $estimateInBase !== null);
        $base = $isBaseKnown ? Money::sum($shares->map(static fn (SupplierBillShare $share): Money => $share->costInBase()))->plus($open->isZero() ? 0 : $estimateInBase) : null;
        if ($currencies->count() > 1) {
            return $base === null
                ? $this->unknown($currency, 'rate_unknown', $inputs)
                : ['amount' => $base, 'base' => $base, 'currency' => $this->fx->baseCurrency(), 'state' => $state, 'why' => null, 'inputs' => $inputs + ['tax_undecided' => $isUndecided]];
        }

        return [
            'amount' => Money::sum($shares->map(static fn (SupplierBillShare $share): Money => $share->cost()))->plus($estimate), 'base' => $base, 'currency' => (string) ($currencies->first() ?? $currency), 'state' => $state, 'why' => null,
            'inputs' => $inputs + ['tax_undecided' => $isUndecided],
        ];
    }

    /**
     * Goods the shop only mediates cost it nothing. What the customer paid for them is handed on to the supplier less the commission, so that part of the takings is not ours; it stays an estimate
     * until the supplier's own statement says it, and no document of a purchase is ever made of it.
     *
     * @return array{amount: ?Money, base: ?Money, currency: string, state: CostState, why: ?string, inputs: array<string, mixed>}
     */
    private function handedOn(SaleDocument $sale, SaleLine $line, SupplySource $source): array
    {
        $isOff = $sale->isCancelled() || $line->quantity < 1;
        $takings = $isOff ? Money::zero() : $line->netRevenue();
        $handedOn = $takings->minus($takings->percent((string) $source->commission_percent)->round());

        return [
            'amount' => $handedOn, 'base' => $this->fx->convert($handedOn, $sale->currency, $this->fx->baseCurrency())['amount'] ?? null, 'currency' => $sale->currency,
            'state' => $isOff ? CostState::Actual : CostState::Estimated, 'why' => null,
            'inputs' => ['role' => SupplyRole::Mediates->value, 'takings' => $takings->toStorage(), 'commission_percent' => (string) $source->commission_percent],
        ];
    }

    /** @param Collection<int, DirectOrderLine> $asked @return Collection<int, SupplierBillShare> */
    private function shares(Collection $asked): Collection
    {
        return $asked->isEmpty() ? collect() : SupplierBillShare::query()->whereIn('direct_order_line_id', $asked->modelKeys())->where('kind', SupplierBills::GOODS)->where('counts', true)->with('bill')->orderBy('id')->get();
    }

    /** @param Collection<int, SupplierBillShare> $shares */
    private function hasATaxNobodyDecided(Collection $shares): bool
    {
        return $shares->contains(static fn (SupplierBillShare $share): bool => $share->bill?->tax_state === SupplierBills::TAX_UNDECIDED && $share->tax_amount !== null && !Money::of($share->tax_amount)->isZero());
    }

    /** @param array<string, mixed> $inputs */
    private function unknown(string $currency, string $why, array $inputs): array
    {
        return ['amount' => null, 'base' => null, 'currency' => $currency, 'state' => CostState::Missing, 'why' => $why, 'inputs' => $inputs];
    }

    /** A line that was costed from our stock before it was given to the supplier gives its units back, and the cost they had stops counting. */
    private function takeBackWhatOurStockGave(SaleDocument $sale, SaleLine $line): void
    {
        $fromStock = OperationalCostEntry::query()->where('subject_type', $line->targetType)->where('subject_id', $line->targetId)->where('cost_component', CostComponent::Cogs->value)
            ->where('is_effective', true)->first();
        if ($fromStock === null || ($fromStock->amount !== null && Money::of($fromStock->amount)->isZero())) {
            return;
        }
        $this->layers->reverse($line->targetType, $line->targetId);
        $this->ledger->record($this->draft(
            $sale, $line, ['amount' => Money::zero(), 'base' => Money::zero(), 'currency' => $this->fx->baseCurrency(), 'state' => CostState::Actual, 'why' => null, 'inputs' => ['sent_by_a_supplier' => true]],
            serviceRef: '', day: CarbonImmutable::parse($sale->occurredAt), component: CostComponent::Cogs,
        ));
    }

    /** @param array{amount: ?Money, base: ?Money, currency: string, state: CostState, why: ?string, inputs: array<string, mixed>} $cost */
    private function draft(SaleDocument $sale, SaleLine $line, array $cost, string $serviceRef, CarbonImmutable $day, CostComponent $component = CostComponent::SupplierCost): CostDraft
    {
        $isUnknown = $cost['amount'] === null;
        $rate = $isUnknown || $cost['base'] === null || $cost['amount']->isZero() ? null : $cost['base']->dividedBy($cost['amount'], 10);

        return new CostDraft(
            subjectType: $line->targetType,
            subjectId: $line->targetId,
            component: $component,
            state: $cost['state'],
            amount: $cost['amount'],
            currency: $cost['currency'],
            periodDate: $day,
            source: self::SOURCE,
            identity: 'direct:' . hash('sha256', json_encode([$cost['amount']?->toStorage(), $cost['base']?->toStorage(), $cost['currency'], $cost['why'], $cost['inputs']])),
            serviceRef: $serviceRef,
            sellerId: $sale->sellerId,
            salesChannel: $sale->salesChannel,
            accountId: $sale->accountId,
            orderId: $sale->orderId,
            externalOrderMappingId: $sale->mappingId,
            provider: $line->provider,
            productId: $line->productId,
            variantKey: $line->variantKey,
            sku: $line->sku,
            calcInputs: $cost['inputs'],
            missingReason: $cost['why'],
            occurredAt: $sale->occurredAt,
            quantity: Money::of($line->quantity),
            unitAmount: $isUnknown || $line->quantity < 1 ? null : $cost['amount']->dividedBy($line->quantity),
            fxRate: $rate,
            baseAmount: $isUnknown ? null : $cost['base'],
            baseCurrency: $isUnknown || $cost['base'] === null ? null : $this->fx->baseCurrency(),
        );
    }
}
