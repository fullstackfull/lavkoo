<?php

namespace App\Services\Payments\Settlements;

use App\Models\PaymentSettlementItem;
use App\Services\Payments\Settlements\Data\ProviderLine;
use App\Services\Payments\Settlements\Enums\ItemKind;
use App\Services\Payments\Settlements\Enums\LineKind;
use Illuminate\Support\Collection;

/**
 * Finds the payment a line speaks of: by what the provider calls it, or by what we called it when we asked. An amount or a day never finds one, and two
 * references that lead to two payments find none.
 */
final class PaymentsOfAStatement
{
    private const AT_A_TIME = 400;

    /**
     * @param list<ProviderLine> $lines
     * @param list<int> $accounts the merchant accounts the statement is of
     * @return array<string, array{item: PaymentSettlementItem, by: string}> by the key of the line, without those that belong to none
     */
    public function find(array $lines, array $accounts): array
    {
        $byProvider = $this->items(accounts: $accounts, column: 'provider_reference', references: array_map(static fn (ProviderLine $line): ?string => $line->providerReference, $lines));
        $ours = array_map(static fn (ProviderLine $line): ?string => $line->ourReference, $lines);
        $byAttempt = $this->items(accounts: $accounts, column: 'attempt_key', references: $ours);
        $byPayment = $this->items(accounts: $accounts, column: 'payment_key', references: $ours);
        $found = [];

        foreach ($lines as $line) {
            $theirs = $byProvider->get((string) $line->providerReference, collect());
            $own = $byAttempt->get((string) $line->ourReference, collect())->merge($byPayment->get((string) $line->ourReference, collect()))->unique('id');
            $item = match (true) {
                $theirs->isEmpty() => $this->meant(line: $line, among: $own),
                $own->isEmpty() || $theirs->pluck('attempt_key')->intersect($own->pluck('attempt_key'))->isNotEmpty() => $this->meant(line: $line, among: $theirs),
                default => null,
            };
            if ($item !== null) {
                $found[$line->key] = ['item' => $item, 'by' => $theirs->isEmpty() ? 'our_reference' : 'provider_reference'];
            }
        }

        return $found;
    }

    /** A line of a refund that names only the payment is of its refund where there is one of them, and of none where there are two or nobody here gave anything back. */
    private function meant(ProviderLine $line, Collection $among): ?PaymentSettlementItem
    {
        $kind = match ($line->kind) {
            LineKind::Refund, LineKind::RefundFee => ItemKind::GivenBack,
            LineKind::Dispute, LineKind::DisputeWon, LineKind::DisputeFee => ItemKind::Disputed,
            default => ItemKind::Collected,
        };
        $of = $among->where('kind', $kind);
        if ($of->isEmpty() && $kind !== ItemKind::Collected) {
            $of = PaymentSettlementItem::query()->whereIn('parent_id', $among->where('kind', ItemKind::Collected)->pluck('id'))->where('kind', $kind->value)->get();
        }
        // A plain fee, a hold or a correction may name a refund by its own reference.
        if ($of->isEmpty() && !$line->kind->isPrincipal()) {
            $of = $among;
        }

        return $of->count() === 1 ? $of->first() : null;
    }

    /** @param list<int> $accounts @param list<string|null> $references @return Collection<string, Collection<int, PaymentSettlementItem>> */
    private function items(array $accounts, string $column, array $references): Collection
    {
        return collect($references)->filter()->unique()->chunk(self::AT_A_TIME)
            ->flatMap(static fn (Collection $some) => PaymentSettlementItem::query()->whereIn('merchant_account_id', $accounts)->whereIn($column, $some->values()->all())->get())
            ->groupBy(static fn (PaymentSettlementItem $item): string => (string) $item->{$column});
    }
}
