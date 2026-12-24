<?php

namespace App\Services\Accounting\Odoo;

use App\Enums\OperationalCosts\CostState;
use App\Models\OdooAccountMapping;
use App\Models\OdooPosting;
use App\Models\OdooReconciliation;
use App\Models\OperationalCostEntry;
use App\Models\SalesChannelAccount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\LegalEntityRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Three figures for one period and one fact, each read from its own place — and the differences left showing.
 *
 * | leg | where its figure comes from |
 * |---|---|
 * | **source** | the channel's or provider's OWN document: `operational_cost_invoice_items` through approved invoices. **Null where the channel publishes nothing at all** — noon has no settlement, payout or fee endpoint anywhere in its reference |
 * | **ledger** | `operational_cost_entries`, settled and effective. **Read, never recomputed:** `OperationalCosts` is the only engine for costs, FIFO, commissions and profitability |
 * | **Odoo** | the journal lines of the entries this module posted, on the accounts this fact is mapped to, as **debits less credits** -- so a reversal subtracts. **Null when Odoo could not be read or nothing is mapped**, which is not the same as Odoo holding nothing |
 *
 * **Nothing here closes a difference.** A row that resolved one by itself would be agreeing with whichever figure this code
 * happened to trust, and the whole reason for three books is that no one of them is automatically right.
 *
 * It also counts what has NOT been posted, because a difference caused by an empty outbox is a different problem from a
 * difference between two figures, and a report that merged them would send somebody looking in the wrong place.
 *
 * **A connection that keeps ONE company's books is reconciled over that company's facts** (G1-12): the ledger entries, the documents and the queued
 * rows of the accounts that name it. Its people read this report, so another company's amounts are neither theirs to see nor theirs to explain. The
 * platform-wide connection names no company and is reconciled over everything, as it always was.
 *
 * **A row is about ONE money**, the one its costs were charged in, and every leg is read in it. The ledger and Odoo also hold a cost converted into
 * the money the platform's books are kept in, and that figure is never set beside a document that says what was charged.
 */
class OdooThreeWayReconciliation
{
    public function __construct(
        private readonly OdooClient $client,
        private readonly OdooAccountMap $map,
        private readonly OdooEntryAttribution $attribution,
    ) {
    }

    /**
     * Builds (or rebuilds) one row.
     *
     * @param string $factKind one of our cost components, which is what both the ledger and the invoice line are keyed by
     */
    public function build(
        SalesChannelAccount $connection,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $factKind,
        string $currency,
        ?string $channel = null,
        int $sellerId = 0,
    ): OdooReconciliation {
        $companyId = (int) $connection->setting('company_id', 0);
        $legalEntityId = $connection->legal_entity_id;
        $accountIds = $legalEntityId === null ? null : $this->attribution->accountsOf($legalEntityId);
        $queued = $this->queuedRows($from, $to, $factKind, $currency, $channel, $sellerId, $legalEntityId, $accountIds);
        $posted = $this->postedRows($queued);

        $identity = [
            'seller_id' => $sellerId,
            // Not nullable, for the reason the migration gives: a unique index does not constrain NULLs, so "every company" and
            // "every channel" are a zero and an empty string that the index can actually compare.
            'odoo_company_id' => $companyId,
            'sales_channel' => (string) ($channel ?? ''),
            'currency' => $currency,
            'fact_kind' => $factKind,
        ] + OdooSchema::companyOfARow('odoo_reconciliations', $legalEntityId);
        $figures = [
            'source_amount' => $this->sourceAmount($from, $to, $factKind, $currency, $accountIds),
            'source_basis' => $this->sourceBasis($from, $to, $factKind, $currency, $accountIds),
            'ledger_amount' => $this->ledgerAmount($from, $to, $factKind, $currency, $channel, $sellerId, $accountIds),
            'entries_counted' => count($posted),
            'entries_not_posted' => $queued->clone()->where('state', '!=', OdooPosting::POSTED)->count(),
        ];

        // Matched with `whereDate` and not with `updateOrCreate`: the two period columns are date casts, so what is stored
        // carries a time part, and a plain `Y-m-d` in a WHERE would never match it -- the second run would insert and collide
        // with the table's own unique key instead of replacing the row. Rebuilding a period must replace it, or the report shows
        // the same period several times over with different figures.
        $row = OdooReconciliation::where($identity)
            ->whereDate('period_start', $from->toDateString())
            ->whereDate('period_end', $to->toDateString())
            ->first();

        $row === null
            ? $row = OdooReconciliation::create($identity + $figures + ['period_start' => $from->toDateString(), 'period_end' => $to->toDateString()])
            : $row->forceFill($figures)->save();

        // The Odoo leg is a read of somebody else's server, and it is allowed to fail. When it does the figure stays NULL and
        // `odoo_read_at` stays as it was, so the screen can say "not read" rather than imply "nothing there".
        $odoo = $this->odooAmount($connection, $posted, $companyId, $factKind, $channel, $currency, $sellerId, $legalEntityId);
        if ($odoo !== null) {
            $row->forceFill(['odoo_amount' => $odoo, 'odoo_read_at' => now()])->save();
        }

        return $row->fresh();
    }

    /**
     * What the channel or provider itself said, from its own document.
     *
     * Only approved invoices count: an invoice nobody has approved is a claim somebody is still checking, and putting it in the
     * source column would make it look confirmed.
     *
     * @param list<int>|null $accountIds the accounts of the company the report is for, or null for everybody's
     */
    private function sourceAmount(CarbonImmutable $from, CarbonImmutable $to, string $factKind, string $currency, ?array $accountIds): ?string
    {
        $lines = $this->sourceLines($from, $to, $factKind, $currency, $accountIds);

        // No line at all is NOT a zero: it means the channel said nothing about this fact for this period.
        return $lines->clone()->exists() ? number_format((float) $lines->sum('operational_cost_invoice_items.amount'), 6, '.', '') : null;
    }

    /** @param list<int>|null $accountIds */
    private function sourceLines(CarbonImmutable $from, CarbonImmutable $to, string $factKind, string $currency, ?array $accountIds): QueryBuilder
    {
        return DB::table('operational_cost_invoice_items')
            ->join('operational_cost_invoices', 'operational_cost_invoices.id', '=', 'operational_cost_invoice_items.invoice_id')
            ->whereNotNull('operational_cost_invoices.approved_at')
            ->where('operational_cost_invoice_items.cost_component', $factKind)
            ->where('operational_cost_invoice_items.currency', $currency)
            ->when($accountIds !== null, static fn (QueryBuilder $query): QueryBuilder => $query->whereIn('operational_cost_invoices.account_id', (array) $accountIds))
            ->where(fn ($query) => $query
                ->whereBetween('operational_cost_invoice_items.service_date', [$from->toDateString(), $to->toDateString()])
                ->orWhereBetween('operational_cost_invoice_items.period_start', [$from->toDateString(), $to->toDateString()]));
    }

    /**
     * Which document the source figure came from, or null where the channel publishes none.
     *
     * @param list<int>|null $accountIds
     */
    private function sourceBasis(CarbonImmutable $from, CarbonImmutable $to, string $factKind, string $currency, ?array $accountIds): ?string
    {
        return $this->sourceLines($from, $to, $factKind, $currency, $accountIds)->exists() ? 'approved_invoice_items' : null;
    }

    /**
     * Our own books, in the money the costs were charged in: `base_amount` is that figure in the platform's money, and it is not the report's.
     *
     * @param list<int>|null $accountIds
     */
    private function ledgerAmount(CarbonImmutable $from, CarbonImmutable $to, string $factKind, string $currency, ?string $channel, int $sellerId, ?array $accountIds): ?string
    {
        $query = $this->ledgerQuery($from, $to, $factKind, $currency, $channel, $sellerId, $accountIds);
        if (!$query->clone()->exists()) {
            return null;
        }

        return number_format((float) $query->sum('amount'), 6, '.', '');
    }

    /** @param list<int>|null $accountIds */
    private function ledgerQuery(CarbonImmutable $from, CarbonImmutable $to, string $factKind, string $currency, ?string $channel, int $sellerId, ?array $accountIds): Builder
    {
        return OperationalCostEntry::query()
            ->where('seller_id', $sellerId)
            ->where('cost_component', $factKind)
            ->where('currency', $currency)
            ->whereBetween('period_date', [$from->toDateString(), $to->toDateString()])
            ->where('is_effective', true)
            // Only what is settled, for the same reason the builder posts only what is settled: an estimate in a reconciliation
            // column would make a figure nobody has confirmed look like one of three agreeing books.
            ->whereIn('state', [CostState::Actual->value, CostState::Reconciled->value])
            ->when($channel !== null, fn ($query) => $query->where('sales_channel', $channel))
            ->when($accountIds !== null, static fn (Builder $query): Builder => $query->whereIn('account_id', (array) $accountIds));
    }

    /**
     * The queue rows of the window's facts. A row freezes the company it was queued for, so a company's report reads only the rows that name it: an
     * entry posted before its account moved is in the OTHER company's Odoo, and its id there is some other entry here.
     *
     * @param list<int>|null $accountIds
     */
    private function queuedRows(
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $factKind,
        string $currency,
        ?string $channel,
        int $sellerId,
        ?int $legalEntityId,
        ?array $accountIds,
    ): Builder {
        return OdooPosting::query()
            ->where('source_type', OdooPostingKey::SOURCE_COST_ENTRY)
            ->whereIn('source_id', $this->ledgerQuery($from, $to, $factKind, $currency, $channel, $sellerId, $accountIds)->pluck('id')->all())
            ->when(
                $legalEntityId !== null && $this->attribution->queueRecordsIt(),
                static fn (Builder $query): Builder => $query->where(LegalEntityRegistry::COLUMN, $legalEntityId),
            );
    }

    /**
     * The rows this module posted for the window, with the Odoo ids Odoo itself reported.
     *
     * @return Collection<int, OdooPosting>
     */
    private function postedRows(Builder $queued): Collection
    {
        return $queued->clone()
            ->where('state', OdooPosting::POSTED)
            ->whereNotNull('odoo_move_id')
            ->get(['source_id', 'odoo_move_id']);
    }

    /**
     * The entries that stand in Odoo in the platform's money, with what was charged beside it on each line: {@see OdooDraftBuilder} posts the converted
     * figure of a cost and carries the original one as the line's foreign amount.
     *
     * @param Collection<int, OdooPosting> $posted
     *
     * @return list<int> their ids in Odoo
     */
    private function postedConverted(Collection $posted, string $currency): array
    {
        $converted = OperationalCostEntry::query()
            ->whereIn('id', $posted->pluck('source_id'))
            ->whereNotNull('amount')
            ->whereNotNull('base_currency')
            ->whereNotIn('base_currency', ['', $currency])
            ->pluck('id')
            ->all();

        return $posted->whereIn('source_id', $converted)->pluck('odoo_move_id')->all();
    }

    /**
     * What Odoo holds for those entries, **on the accounts this fact is mapped to, as debits less credits**.
     *
     * Both halves of that sentence are the fix for one bug, and it is worth naming because the old version looked right:
     *
     *  - it summed the `debit` column of EVERY line of the entries. The two lines of a cost entry are a debit on the expense
     *    account and a credit on its counterpart, so one debit came through and the figure was right by accident. A REVERSAL
     *    has the same two lines the other way round -- a credit on the expense account, a debit on the counterpart -- so its
     *    debit came through too, and a reversed cost ADDED its amount to the Odoo column instead of taking it off. The ledger
     *    column dropped (the ledger carries the reversal as a negative) and the two books disagreed by twice the amount, which
     *    is exactly the kind of difference a reconciliation exists to catch and this one was creating.
     *  - summing `debit - credit` over every line of a balanced entry is always zero, so the lines have to be narrowed to the
     *    accounts the fact is mapped to. That is the expense side, the side the ledger figure is about.
     *
     * Null when Odoo could not be read, when it answered something unreadable, or when nothing is mapped -- because then there
     * is no account to add up and a zero would claim Odoo holds nothing. `odoo_read_at` is left as it was, so the screen says
     * "not read" rather than implying "nothing there".
     *
     * **A converted cost is read by the original figure its line carries**, which Odoo signs as it does the other two columns. A line that carries it in
     * some other money is one somebody changed there: it has no figure to compare, and so neither has the leg.
     *
     * @param Collection<int, OdooPosting> $posted
     */
    private function odooAmount(
        SalesChannelAccount $connection,
        Collection $posted,
        int $companyId,
        string $factKind,
        ?string $channel,
        string $currency,
        int $sellerId,
        ?int $legalEntityId,
    ): ?string {
        if ($posted->isEmpty()) {
            // Nothing was posted, so there is nothing of ours in Odoo to add up. That IS a figure: zero of our entries.
            return '0.000000';
        }

        $accounts = $this->map->accountsFor($companyId, OdooAccountMapping::KIND_COST_COMPONENT, $factKind, $channel, $currency, $sellerId, $legalEntityId);
        if ($accounts === []) {
            return null;
        }

        // The two fields are asked for only where an entry was posted with them, because an instance may have neither.
        $converted = $this->postedConverted($posted, $currency);
        $answer = $this->client->searchRead(
            $connection,
            'account.move.line',
            [['move_id', 'in', $posted->pluck('odoo_move_id')->all()], ['account_id', 'in', $accounts]],
            ['debit', 'credit', 'move_id', 'account_id', ...($converted === [] ? [] : ['currency_id', 'amount_currency'])],
            limit: 2000,
        );
        if (!$answer->ok()) {
            return null;
        }

        $total = Money::zero();
        foreach ($answer->records() as $line) {
            if (in_array($this->idIn($line['move_id'] ?? null), $converted, true)) {
                if ($this->labelIn($line['currency_id'] ?? null) !== $currency) {
                    return null;
                }
                $total = $total->plus(Money::of((string) ($line['amount_currency'] ?? 0)));

                continue;
            }

            // `debit` and `credit` are Odoo's two non-negative columns; the signed figure is their difference, which is what
            // makes a reversal subtract. Added as exact decimals rather than floats: these are somebody's books.
            $total = $total->plus(Money::of((string) ($line['debit'] ?? 0)))->minus(Money::of((string) ($line['credit'] ?? 0)));
        }

        // The exact decimal string the column takes, not a float put back through `number_format`: a figure that travelled
        // through a float to be formatted would have been approximated on the way.
        return $total->toStorage();
    }

    /** Odoo answers a many-to-one as `[id, label]`. */
    private function idIn(mixed $manyToOne): int
    {
        return (int) (is_array($manyToOne) ? ($manyToOne[0] ?? 0) : $manyToOne);
    }

    private function labelIn(mixed $manyToOne): string
    {
        return is_array($manyToOne) ? mb_strtoupper(trim((string) ($manyToOne[1] ?? ''))) : '';
    }
}
