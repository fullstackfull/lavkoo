<?php

namespace App\Services\DirectSupply;

use App\Enums\OperationalCosts\CostClass;
use App\Enums\OperationalCosts\CostState;
use App\Models\DirectOrder;
use App\Models\OperationalCostEntry;
use App\Models\Profile\ProfileCommissionLine;
use App\Services\DirectSupply\Data\LineMargin;
use App\Services\OperationalCosts\Profit\CostBucket;
use App\Services\OperationalCosts\Profit\ProfitabilityService;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Sales\SaleLine;
use App\Services\OperationalCosts\Support\FxConverter;
use App\Services\OperationalCosts\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What each line of a sale left over: what the customer paid for it, less its goods, its own fees, its part of what the whole sale cost, and what a creator earns by it. Every cost is
 * in it once.
 *
 * What a cost of the whole sale comes to is what ProfitabilityService says, with its own rule about estimates and what replaced them; here it is only divided, by what each
 * line sold for. The way of a parcel is divided over the lines that were in it: what a supplier's parcel cost is never charged to the goods of our own warehouse.
 */
class MarginOfLines
{
    /** What a creator earns by the sale. It is not in the ledger of costs, so it is added here, and only here. */
    public const CREATOR = 'creator_commission';

    public function __construct(
        private readonly ProfitabilityService $profits,
        private readonly FxConverter $fx,
    ) {
    }

    /** @return array<string, LineMargin> by `type:id` of the line */
    public function of(SaleDocument $sale): array
    {
        if ($sale->lines === []) {
            return [];
        }
        $lines = collect($sale->lines)->keyBy(static fn (SaleLine $line): string => $line->targetType . ':' . $line->targetId);
        $weights = $lines->map(static fn (SaleLine $line): Money => $sale->isCancelled() ? Money::zero() : $line->netRevenue()->max(Money::zero()));
        $costs = $lines->map(static fn (): array => [])->all();
        $entries = $this->profits->entriesForDocuments([$sale])[$sale->cacheKey()] ?? collect();
        $owned = $this->ownedEntries($entries, $sale, $lines);

        // An estimate of days that were closed stays an estimate in the books; the entry of the open days beside it says whether it is settled now.
        $settledLater = $entries->filter(static fn (OperationalCostEntry $entry): bool => $entry->state->isSettled() && isset($entry->calc_inputs['closed_until']))
            ->map(static fn (OperationalCostEntry $entry): string => $entry->subject_type . ':' . $entry->subject_id . ':' . $entry->cost_component)->all();
        $counted = [];
        foreach ($owned as [$entry, $keys]) {
            $amount = $entry->state === CostState::Missing || $entry->state === CostState::Disputed ? null : $this->inBase($entry->base_currency === $this->fx->baseCurrency() ? $entry->base_amount : null, $entry->amount, $entry->currency);
            $this->divide($costs, $weights->only($keys), $entry->cost_component, $amount, match (true) {
                $amount === null => LineMargin::UNKNOWN,
                $entry->state->isSettled(), in_array($entry->subject_type . ':' . $entry->subject_id . ':' . $entry->cost_component, $settledLater, true) => LineMargin::FINAL,
                default => LineMargin::ESTIMATED,
            });
            $counted[$entry->cost_component] = ($counted[$entry->cost_component] ?? Money::zero())->plus($amount ?? 0);
        }
        $this->shareOfTheWholeSale($costs, $weights, $sale, $entries, $owned, $counted);
        $this->goodsNobodyCosted($costs, $lines, $sale);
        $this->creators($costs, $weights, $lines, $sale);

        $extra = $sale->isCancelled() ? Money::zero() : $sale->shippingCharged->minus($sale->orderDiscounts);
        $extras = $extra->allocate($weights->all());

        return $lines->map(fn (SaleLine $line, string $key): LineMargin => new LineMargin(
            line: $line,
            currency: $this->fx->baseCurrency(),
            revenue: $this->fx->convert(($sale->isCancelled() ? Money::zero() : $line->netRevenue())->plus($extras[$key]), $sale->currency === '' ? $this->fx->baseCurrency() : $sale->currency, $this->fx->baseCurrency())['amount'] ?? null,
            costs: $costs[$key],
        ))->all();
    }

    /**
     * The entries that belong to some of the lines and not to the sale as a whole.
     *
     * @param Collection<int, OperationalCostEntry> $entries
     * @param Collection<string, SaleLine> $lines
     * @return list<array{0: OperationalCostEntry, 1: list<string>}>
     */
    private function ownedEntries(Collection $entries, SaleDocument $sale, Collection $lines): array
    {
        $orders = Schema::hasTable('direct_orders')
            ? DirectOrder::query()->where('sale_type', $sale->subjectType)->where('sale_id', $sale->subjectId)->with('lines')->get()
            : collect();
        $sentBySuppliers = $orders->flatMap(fn (DirectOrder $order): array => $this->keysOf($order))->unique();
        $ofParcel = $orders->whereNotNull('provider_fulfillment_id')->mapWithKeys(fn (DirectOrder $order): array => [$order->provider_fulfillment_id => $this->keysOf($order)]);
        $ourOwn = $lines->keys()->diff($sentBySuppliers)->values()->all();

        $owned = [];
        foreach ($entries as $entry) {
            $key = $entry->subject_type . ':' . $entry->subject_id;
            $keys = match (true) {
                $lines->has($key) => [$key],
                $entry->subject_type === 'shipment' && $ofParcel->has($entry->subject_id) => $ofParcel[$entry->subject_id],
                $entry->subject_type === 'shipment' && $orders->isNotEmpty() && $ourOwn !== [] => $ourOwn,
                default => [],
            };
            if ($keys !== []) {
                $owned[] = [$entry, $keys];
            }
        }

        return $owned;
    }

    /** @return list<string> */
    private function keysOf(DirectOrder $order): array
    {
        return $order->lines->map(static fn ($line): string => $line->line_type . ':' . $line->line_id)->all();
    }

    /**
     * @param array<string, array<string, array{amount: ?Money, state: string}>> $costs
     * @param Collection<string, Money> $weights
     * @param Collection<int, OperationalCostEntry> $entries
     * @param list<array{0: OperationalCostEntry, 1: list<string>}> $owned
     * @param array<string, Money> $counted
     */
    private function shareOfTheWholeSale(array &$costs, Collection $weights, SaleDocument $sale, Collection $entries, array $owned, array $counted): void
    {
        $ownedIds = array_map(static fn (array $row): int => (int) $row[0]->id, $owned);
        $shared = $entries->reject(static fn (OperationalCostEntry $entry): bool => in_array((int) $entry->id, $ownedIds, true))->groupBy('cost_component');
        foreach ($this->profits->forDocument($sale)->buckets as $component => $bucket) {
            /** @var CostBucket $bucket */
            if (!$shared->has($component) || $bucket->costClass === CostClass::ProductCost->value) {
                continue;
            }
            $states = $shared[$component]->pluck('state');
            $isUnknown = $states->contains(CostState::Disputed) || ($states->contains(CostState::Missing) && $bucket->supersededEstimates === 0);
            $this->divide($costs, $weights, $component, $isUnknown ? null : $bucket->estimated->minus($counted[$component] ?? 0), match (true) {
                $isUnknown => LineMargin::UNKNOWN,
                $states->contains(CostState::Estimated) && $bucket->pendingActual > 0 => LineMargin::ESTIMATED,
                default => LineMargin::FINAL,
            });
        }
    }

    /**
     * @param array<string, array<string, array{amount: ?Money, state: string}>> $costs
     * @param Collection<string, SaleLine> $lines
     */
    private function goodsNobodyCosted(array &$costs, Collection $lines, SaleDocument $sale): void
    {
        foreach ($lines as $key => $line) {
            if ($line->quantity > 0 && !$sale->isCancelled() && !isset($costs[$key]['cogs']) && !isset($costs[$key]['supplier_cost'])) {
                $costs[$key]['cogs'] = ['amount' => null, 'state' => LineMargin::UNKNOWN];
            }
        }
    }

    /**
     * @param array<string, array<string, array{amount: ?Money, state: string}>> $costs
     * @param Collection<string, Money> $weights
     * @param Collection<string, SaleLine> $lines
     */
    private function creators(array &$costs, Collection $weights, Collection $lines, SaleDocument $sale): void
    {
        if ($sale->orderId === null || !Schema::hasTable('profile_commission_lines')) {
            return;
        }
        $earned = ProfileCommissionLine::query()->real()->where('order_id', $sale->orderId)->where('paid_by', 'platform')
            ->whereNotIn('status', [ProfileCommissionLine::REVERSED, ProfileCommissionLine::REFUSED, ProfileCommissionLine::NOTHING])->orderBy('id')->get();
        foreach ($earned as $commission) {
            $key = 'order_line:' . $commission->order_details_id;
            // An order of a channel keeps its own lines; the article says which of them the commission is for.
            $keys = $lines->has($key) ? [$key] : $lines->filter(static fn (SaleLine $line): bool => $line->productId !== null && $line->productId === $commission->product_id)->keys()->take(1)->all();
            $amount = $this->inBase(null, (string) $commission->left(), $commission->currency);
            $this->divide($costs, $keys === [] ? $weights : $weights->only($keys), self::CREATOR, $amount, match (true) {
                $amount === null => LineMargin::UNKNOWN,
                in_array($commission->status, ProfileCommissionLine::EXPECTED, true) => LineMargin::ESTIMATED,
                default => LineMargin::FINAL,
            });
        }
    }

    /**
     * @param array<string, array<string, array{amount: ?Money, state: string}>> $costs
     * @param Collection<string, Money> $weights
     */
    private function divide(array &$costs, Collection $weights, string $component, ?Money $amount, string $state): void
    {
        $parts = $amount === null ? [] : $amount->allocate($weights->all());
        foreach ($weights->keys() as $key) {
            $kept = $costs[$key][$component] ?? null;
            $isUnknown = $amount === null || $kept !== null && $kept['amount'] === null;
            $costs[$key][$component] = [
                'amount' => $isUnknown ? null : $parts[$key]->plus($kept['amount'] ?? 0),
                'state' => match (true) {
                    $isUnknown => LineMargin::UNKNOWN,
                    $state === LineMargin::ESTIMATED || ($kept['state'] ?? '') === LineMargin::ESTIMATED => LineMargin::ESTIMATED,
                    default => LineMargin::FINAL,
                },
            ];
        }
    }

    private function inBase(?string $baseAmount, ?string $amount, string $currency): ?Money
    {
        return match (true) {
            $baseAmount !== null => Money::of($baseAmount),
            $amount === null => null,
            default => $this->fx->convert(Money::of($amount), $currency, $this->fx->baseCurrency())['amount'] ?? null,
        };
    }
}
