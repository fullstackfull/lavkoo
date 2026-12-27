<?php

namespace App\Services\Marketplace;

use App\Models\OrderItemCommissionEdit;
use App\Models\RefundRequest;
use App\Models\ReturnShipment;
use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Models\VendorSettlement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The seller's account, line by line.
 *
 * Sellers have been shown four totals — pending, available, reserved, paid — and never the entries
 * behind them. A total nobody can take apart is a number you either believe or do not, and a seller
 * who cannot reconcile a payout against the orders that produced it has no way to raise a
 * disagreement except to complain about the total.
 *
 * Every line here is traceable in both directions: back to the order that earned it, and forward to
 * the payout or settlement that took it out. That is the whole point — the balance is not a figure
 * the marketplace asserts, it is the sum of things that happened.
 *
 * The running balance is read from the entry rather than recomputed. `balance_after` is what the
 * ledger recorded at the moment it wrote the line; recalculating it from a filtered view would
 * produce a different, prettier number that never existed. The one account it is not read from is one
 * that holds two currencies: the recorded number is then riyals and dirhams in one, so each line says
 * what it left of its own currency, added up over the whole account and never over the filter.
 *
 * Every figure is shown to the decimals of the currency it is in (SellerMoney), so the credits of a
 * range less its debits are its net, and the lines behind them add up to both.
 */
class SellerLedgerStatementService
{
    public function __construct(
        private readonly VendorLedger $ledger,
        private readonly SellerMarketTotals $totals,
        private readonly SellerRevenueCurrency $currencies,
        private readonly SellerMoney $money,
        private readonly AccountInTheGrant $reader,
    ) {
    }

    /** The account as whoever is asking may read it. */
    private function ledger(): VendorLedger
    {
        return $this->ledger->readBy($this->reader);
    }

    /** @return array<int, string> */
    public function entryTypes(): array
    {
        return [
            VendorLedgerEntry::TYPE_ORDER_EARNING,
            VendorLedgerEntry::TYPE_COMMISSION_CHARGE,
            VendorLedgerEntry::TYPE_DISCOUNT_SHARE,
            VendorLedgerEntry::TYPE_REFUND,
            VendorLedgerEntry::TYPE_RETURN_ADJUSTMENT,
            VendorLedgerEntry::TYPE_SHIPPING_FEE,
            VendorLedgerEntry::TYPE_PENALTY,
            VendorLedgerEntry::TYPE_BONUS,
            VendorLedgerEntry::TYPE_MANUAL_ADJUSTMENT,
            VendorLedgerEntry::TYPE_PAYOUT,
        ];
    }

    /** @return array<int, string> */
    public function statuses(): array
    {
        return [
            VendorLedgerEntry::STATUS_PENDING,
            VendorLedgerEntry::STATUS_AVAILABLE,
            VendorLedgerEntry::STATUS_RESERVED,
            VendorLedgerEntry::STATUS_PAID,
        ];
    }

    /**
     * One page of the statement, newest first.
     *
     * @param  array<string, mixed>  $filters  entry_type, status, from, to
     */
    public function statement(int|string $sellerId, array $filters = [], int $perPage = 25, int $page = 1): LengthAwarePaginator
    {
        return $this->query($sellerId, $filters)->orderByDesc('id')->paginate(perPage: $perPage, page: $page);
    }

    /**
     * What the filtered range adds up to, alongside the account as a whole.
     *
     * The buckets are the whole account and are deliberately not filtered: a seller narrowing to
     * last week still needs to know what they can withdraw today, and a "available" figure that
     * silently meant "available, of last week's entries" would be worse than none.
     *
     * An account in one currency is answered four keys, and says which currency that is. An account that holds two is answered no single
     * figure of money, because a sum of riyals and dinars is not money (K-04): it gets the real figures of each currency, and
     * `totals_refused_because` says why the one figure is missing. The account decides, not the filter: its balances are the same whichever
     * lines are being looked at, so a range that happens to hold one currency, or nothing, does not turn them back into one number.
     *
     * What currency an entry is in is read as the ledger reads it for the payouts and the panels, and not off its label: an old one may stand over the
     * store's own money, and riyals under two labels are one account of riyals (VendorLedger::currenciesOf()).
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function summary(int|string $sellerId, array $filters = []): array
    {
        $labelled = $this->ledger()->balancesByCurrency($sellerId);
        $currencies = $this->ledger->currenciesOf(labels: array_keys($labelled), sellerId: $sellerId);
        $account = $this->ledger->accountUnder(currencies: $currencies, labelled: $labelled)
            ?: [(string) $this->ledger->baseCurrency() => []];

        $range = $this->rangeByCurrency($sellerId, $filters, $currencies, array_map(strval(...), array_keys($account)));
        $money = $this->totals->money($range);

        if ($money['refused_because'] !== null) {
            return [
                'currency' => null,
                // How many lines there are is not money, and it is the one figure of the range the seller app reads whatever the currencies are.
                'range' => ['entries' => array_sum(array_column($range, 'entries')), 'credits' => null, 'debits' => null, 'net' => null],
                'buckets' => null,
                'withdrawable' => null,
                'range_by_currency' => $money['by_currency'],
                'buckets_by_currency' => $this->bucketsByCurrency($account),
                'totals_refused_because' => $money['refused_because'],
            ];
        }

        $currency = (string) array_key_first($range);
        $balances = $this->shownBalances($account[$currency] ?? [], $currency);

        return [
            'currency' => $currency !== '' ? $currency : null,
            'range' => $range[$currency],
            'buckets' => array_diff_key($balances, ['withdrawable' => null]),
            // The only figure that answers "how much can I ask for right now", and the one that has
            // to net settlements and holds rather than reading a single bucket.
            'withdrawable' => $balances['withdrawable'],
        ];
    }

    /**
     * What the filtered range adds up to in each currency of the account, a zero for one the range holds nothing of.
     *
     * @param  array<string, mixed>  $filters
     * @param  array<string, string>  $currencies  what each label of the account is read as
     * @param  list<string>  $held  the currencies of the account
     * @return array<string, array{entries: int, credits: float, debits: float, net: float}>
     */
    private function rangeByCurrency(int|string $sellerId, array $filters, array $currencies, array $held): array
    {
        $rows = $this->query($sellerId, $filters)
            ->selectRaw('currency, COUNT(*) as entries, SUM(credit) as credits, SUM(debit) as debits')
            ->groupBy('currency')
            ->get();

        $byCurrency = array_fill_keys($held, ['entries' => 0, 'credits' => 0.0, 'debits' => 0.0]);

        foreach ($rows as $row) {
            $code = $currencies[$this->currencies->codeOf($row->currency)];
            $byCurrency[$code] = [
                'entries' => ($byCurrency[$code]['entries'] ?? 0) + (int) $row->entries,
                'credits' => ($byCurrency[$code]['credits'] ?? 0.0) + (float) $row->credits,
                'debits' => ($byCurrency[$code]['debits'] ?? 0.0) + (float) $row->debits,
            ];
        }

        foreach ($byCurrency as $code => $figures) {
            $byCurrency[$code] = [
                'entries' => $figures['entries'],
                'credits' => $this->money->shown(amount: $figures['credits'], currency: (string) $code),
                'debits' => $this->money->shown(amount: $figures['debits'], currency: (string) $code),
                'net' => $this->money->shown(amount: $figures['credits'] - $figures['debits'], currency: (string) $code),
            ];
        }

        return $byCurrency;
    }

    /**
     * The whole account's buckets in each currency it holds, so a seller who is denied one balance is not denied every balance.
     *
     * Read from `VendorLedger::account()`, which is the one place these are computed now: the overview, the payout
     * screen and the daily briefing read the same figures, and a second copy of this arithmetic is how a label and an amount
     * drift apart. It carries each currency's own `withdrawable` as well, which is the figure the combined answer withholds.
     *
     * @param  array<string, array<string, float>>  $account
     * @return list<array<string, mixed>>
     */
    private function bucketsByCurrency(array $account): array
    {
        return array_map(
            fn (string $code): array => ['currency_code' => $code] + $this->shownBalances($account[$code], $code),
            array_map(strval(...), array_keys($account)),
        );
    }

    /**
     * @param  array<string, float>  $balances
     * @return array{pending: float, available: float, reserved: float, paid: float, balance: float, withdrawable: float}
     */
    private function shownBalances(array $balances, string $currency): array
    {
        $shown = [];

        foreach (['pending', 'available', 'reserved', 'paid', 'balance', 'withdrawable'] as $bucket) {
            $shown[$bucket] = $this->money->shown(amount: $balances[$bucket] ?? 0, currency: $currency);
        }

        return $shown;
    }

    /**
     * Turn a page of entries into rows a seller can follow in both directions.
     *
     * @param  Collection<int, VendorLedgerEntry>|array<int, VendorLedgerEntry>  $entries
     * @return array<int, array<string, mixed>>
     */
    public function rows(iterable $entries): array
    {
        $entries = collect($entries);

        $orderIds = $this->orderIdsFor($entries);
        $editedOrderIds = $this->editedOrderIdsFor($entries);
        $payouts = $this->payoutsFor($entries);
        $settlements = $this->settlementsFor($entries);
        $currencies = $this->currenciesOf($entries);
        $ownBalances = $this->balancesOfTheirOwnCurrency($entries);

        return $entries->map(fn (VendorLedgerEntry $entry) => [
            'id' => $entry->id,
            'entry_type' => $entry->entry_type,
            'credit' => $this->money->shown(amount: $entry->credit, currency: $currencies[$entry->id]),
            'debit' => $this->money->shown(amount: $entry->debit, currency: $currencies[$entry->id]),
            // Read, never recomputed: this is what the balance was when the line was written. In an account of two currencies it is what the line
            // left of its own, because the recorded one adds them.
            'balance_after' => $this->money->shown(amount: $ownBalances[$entry->id] ?? $entry->balance_after, currency: $currencies[$entry->id]),
            'status' => $entry->status,
            'available_at' => $entry->available_at,
            'description' => $entry->description === null ? null : LedgerEntryWords::of($entry->description),
            'reference_type' => $entry->reference_type,
            'reference_id' => $entry->reference_id,
            // Backwards: the order that earned it.
            'order_id' => match ($entry->reference_type) {
                'order_details' => $orderIds[(int) $entry->reference_id] ?? null,
                OrderItemCommissionEdit::LEDGER_REFERENCE => $editedOrderIds[(int) $entry->reference_id] ?? null,
                default => null,
            },
            // Forwards: the payout or settlement that took it out.
            'payout_reference' => $payouts[$entry->id] ?? null,
            'settlement_reference' => $entry->settlement_id ? ($settlements[(int) $entry->settlement_id] ?? null) : null,
            'created_at' => $entry->created_at,
        ] + ($ownBalances === [] ? [] : ['currency_code' => $currencies[$entry->id]]))->values()->all();
    }

    /**
     * The lines that the refund behind a return wrote.
     *
     * The commission credit is the one sellers never see: a refund used to leave the marketplace's
     * cut of a sale it gave back still charged. Showing it is how a seller can tell it happened.
     *
     * A refund writes both of its lines against the refund request, and the order line is what the sale's own earning and commission are written
     * against. Read by the order line, a return showed the commission that had been charged and neither thing the refund did. A return opened by
     * hand names no refund request, so it shows the lines of those asked for on its order line.
     *
     * @return array<int, array<string, mixed>>
     */
    public function linesOfTheRefundBehind(ReturnShipment $return): array
    {
        if (!Schema::hasTable('vendor_ledger_entries') || !$return->order_details_id) {
            return [];
        }

        $refunds = $return->refund_request_id !== null
            ? collect([$return->refund_request_id])
            : RefundRequest::where('order_details_id', $return->order_details_id)->pluck('id');
        $entries = VendorLedgerEntry::query()
            ->forSeller($return->seller_id)
            ->where('reference_type', 'refund_order_details')
            ->whereIn('reference_id', $refunds->map(strval(...)))
            ->whereIn('entry_type', [VendorLedgerEntry::TYPE_REFUND, VendorLedgerEntry::TYPE_RETURN_ADJUSTMENT, VendorLedgerEntry::TYPE_DISCOUNT_SHARE])
            ->orderBy('id')
            ->get();
        $currencies = $this->currenciesOf($entries);

        return $entries->map(fn (VendorLedgerEntry $entry): array => [
            'entry_type' => $entry->entry_type,
            'credit' => $this->money->shown(amount: $entry->credit, currency: $currencies[$entry->id]),
            'debit' => $this->money->shown(amount: $entry->debit, currency: $currencies[$entry->id]),
            'currency' => $currencies[$entry->id],
            'status' => $entry->status,
            'description' => $entry->description === null ? null : LedgerEntryWords::of($entry->description),
            'created_at' => $entry->created_at,
        ])->values()->all();
    }

    /**
     * The currency each entry of a seller is in, by its id. Read from every label of the account and not only those of these entries, because what an old
     * payout is in is told by the money it was drawn on.
     *
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, string>
     */
    public function currenciesOf(Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        [$sellerId, $sellerIs] = [$entries->first()->seller_id, $entries->first()->seller_is];
        $codes = $this->ledger->currenciesOf(
            labels: VendorLedgerEntry::query()->forSeller($sellerId, $sellerIs)->distinct()->pluck('currency'),
            sellerId: $sellerId,
            sellerIs: $sellerIs,
        );

        return $entries->mapWithKeys(static fn (VendorLedgerEntry $entry): array => [$entry->id => $codes[(string) $entry->currency]])->all();
    }

    /**
     * What each entry left of its own currency, by its id, in an account that holds more than one; nothing for any other account, whose entries
     * already say it. Added up from every entry of the seller, whatever the page or the filter leaves out.
     *
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, float>
     */
    public function balancesOfTheirOwnCurrency(Collection $entries): array
    {
        if ($entries->isEmpty()) {
            return [];
        }

        [$sellerId, $sellerIs] = [$entries->first()->seller_id, $entries->first()->seller_is];
        $account = $this->reader->ofTheLedger(lines: VendorLedgerEntry::query()->forSeller($sellerId, $sellerIs), sellerId: $sellerId);
        $openings = (clone $account)
            ->selectRaw('currency, SUM(CASE WHEN id < ? THEN credit - debit ELSE 0 END) as opening', [$entries->min('id')])
            ->groupBy('currency')
            ->get();
        $currencies = $this->ledger->currenciesOf(labels: $openings->pluck('currency'), sellerId: $sellerId, sellerIs: $sellerIs);
        $running = [];

        foreach ($openings as $row) {
            $code = $currencies[(string) $row->currency];
            $running[$code] = ($running[$code] ?? 0.0) + (float) $row->opening;
        }

        // A line was written with what the whole account held. Whoever reads some of its lines is told what those come to, in whatever currency.
        if (count($running) < 2 && !$this->reader->isNarrowed()) {
            return [];
        }

        $lines = $account->whereBetween('id', [$entries->min('id'), $entries->max('id')])->orderBy('id')->get(['id', 'currency', 'credit', 'debit']);
        $balances = [];

        foreach ($lines as $line) {
            $balances[$line->id] = $running[$currencies[(string) $line->currency]] += (float) $line->credit - (float) $line->debit;
        }

        return $balances;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(int|string $sellerId, array $filters)
    {
        return $this->reader->ofTheLedger(lines: VendorLedgerEntry::query()->forSeller($sellerId), sellerId: $sellerId)
            ->when(
                in_array($filters['entry_type'] ?? null, $this->entryTypes(), true),
                fn ($query) => $query->where('entry_type', $filters['entry_type']),
            )
            ->when(
                in_array($filters['status'] ?? null, $this->statuses(), true),
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when(!empty($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(!empty($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']));
    }

    /**
     * Order ids for the order-line references on this page, in one query.
     *
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, int>
     */
    private function orderIdsFor(Collection $entries): array
    {
        if (!Schema::hasTable('order_details')) {
            return [];
        }

        $lineIds = $entries
            ->where('reference_type', 'order_details')
            ->pluck('reference_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        if ($lineIds === []) {
            return [];
        }

        return DB::table('order_details')->whereIn('id', $lineIds)->pluck('order_id', 'id')
            ->map(fn ($orderId) => (int) $orderId)->all();
    }

    /**
     * The order each entry of an edit belongs to, asked only of a page that has one.
     *
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, int>
     */
    private function editedOrderIdsFor(Collection $entries): array
    {
        $edits = $entries->where('reference_type', OrderItemCommissionEdit::LEDGER_REFERENCE)->pluck('reference_id');

        return $edits->isEmpty() || !Schema::hasTable('order_item_commission_edits')
            ? []
            : OrderItemCommissionEdit::whereIn('id', $edits)->pluck('order_id', 'id')->all();
    }

    /**
     * The payout each entry was reserved or paid into, keyed by entry id.
     *
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, string>
     */
    private function payoutsFor(Collection $entries): array
    {
        if (!Schema::hasTable('vendor_payout_requests')) {
            return [];
        }

        $entryIds = $entries->pluck('id')->all();

        if ($entryIds === []) {
            return [];
        }

        $references = [];

        VendorPayoutRequest::whereIn('reserve_entry_id', $entryIds)
            ->orWhereIn('payout_entry_id', $entryIds)
            ->get(['reference', 'reserve_entry_id', 'payout_entry_id'])
            ->each(function (VendorPayoutRequest $payout) use (&$references) {
                foreach ([$payout->reserve_entry_id, $payout->payout_entry_id] as $entryId) {
                    if ($entryId) {
                        $references[(int) $entryId] = $payout->reference;
                    }
                }
            });

        return $references;
    }

    /**
     * @param  Collection<int, VendorLedgerEntry>  $entries
     * @return array<int, string>
     */
    private function settlementsFor(Collection $entries): array
    {
        if (!Schema::hasTable('vendor_settlements')) {
            return [];
        }

        $ids = $entries->pluck('settlement_id')->filter()->map(fn ($id) => (int) $id)->unique()->all();

        if ($ids === []) {
            return [];
        }

        return VendorSettlement::whereIn('id', $ids)->pluck('reference', 'id')->all();
    }
}
