<?php

namespace App\Services\Marketplace;

use App\Models\OrderItemCommission;
use App\Models\OrderItemCommissionEdit;
use App\Models\VendorLedgerEntry;
use App\Services\Refund\SecondLookAtARefusal;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Appends to a vendor's financial ledger, and reads balances back out of it (Phase 3, Stage B).
 *
 * The balance is never stored as a number somebody updates. It is the sum of the entries, and each
 * entry carries the balance as of itself so a statement can be printed without re-summing history.
 *
 * ## Why the lock
 *
 * `balance_after` is a read-then-write: read the previous balance, add this entry, write the result.
 * Two events landing together would otherwise both read the same previous balance and both write
 * their own — the identical lost-update that cost this project a stock decrement in Phase 2. The
 * previous entry's row is locked for the rest of the transaction, so the second event waits and
 * then reads the balance the first one just wrote.
 *
 * ## Why nothing is ever edited
 *
 * A correction is a new entry. An edited ledger cannot be reconciled against anything, and the one
 * question a ledger exists to answer — "what did this look like at the time?" — stops having an
 * answer the moment a row is rewritten.
 */
class VendorLedger
{
    /** Set on the copy a request held to some markets reads through ({@see readBy()}): what is written never asks it. */
    private ?AccountInTheGrant $reader = null;

    public function __construct(private readonly SellerMoney $money)
    {
    }

    /** The same ledger with only the lines whoever is asking may read behind its figures (k:206), and this one itself for everybody else. */
    public function readBy(AccountInTheGrant $reader): self
    {
        if (!$reader->isNarrowed()) {
            return $this;
        }

        $ledger = clone $this;
        $ledger->reader = $reader;

        return $ledger;
    }

    /**
     * Append one entry and return it. Idempotent on (seller, type, reference): calling it twice for
     * the same order line credits once, which is what makes it safe inside a retried transaction or
     * a webhook delivered more than once.
     *
     * Refuses, and appends nothing, when that event is already on the ledger in another chain than
     * the one resolved for this call (AnEventIsAlreadyOnAnotherChain).
     */
    public function record(
        int|string $sellerId,
        string $entryType,
        float $credit = 0,
        float $debit = 0,
        string $status = VendorLedgerEntry::STATUS_PENDING,
        ?string $referenceType = null,
        int|string|null $referenceId = null,
        ?string $description = null,
        ?string $currency = null,
        string $sellerIs = 'seller',
        ?\DateTimeInterface $availableAt = null,
        ?int $legalEntityId = null,
    ): ?VendorLedgerEntry {
        if (!Schema::hasTable('vendor_ledger_entries') || !$sellerId) {
            return null;
        }

        $currency ??= $this->baseCurrency();
        $credit = $this->money->kept(amount: max(0, $credit), currency: $currency);
        $debit = $this->money->kept(amount: max(0, $debit), currency: $currency);
        $chain = $this->chain(sellerId: $sellerId, sellerIs: $sellerIs, legalEntityId: $legalEntityId, currency: $currency);

        return DB::transaction(function () use (
            $sellerId, $sellerIs, $entryType, $credit, $debit, $status,
            $referenceType, $referenceId, $description, $currency, $availableAt, $chain
        ) {
            // Idempotency first, and asked of the EVENT rather than of the chain this call resolved for it:
            // if this exact event is already on the ledger, return it unchanged rather than appending a
            // second one. Narrowing this lookup to the chain credited one order line twice, because the
            // chain key is resolved from the store's base currency setting, which moves: two deliveries of
            // one line either side of such a change looked in two chains, the second missed, and an event
            // that had already happened was credited again. The reference cannot tell two events apart
            // either way, since every reference_id a writer passes is the key of one row of one table of
            // this database.
            $existing = $this->eventAlreadyRecorded(
                sellerId: $sellerId,
                entryType: $entryType,
                referenceType: $referenceType,
                referenceId: $referenceId,
                sellerIs: $sellerIs,
            );

            if ($existing) {
                // Same event, another chain: the writer cannot choose between crediting it twice and losing
                // this write, so it refuses and leaves the one entry that is there (AnEventIsAlreadyOnAnotherChain).
                if (!$chain->holds($existing)) {
                    throw new AnEventIsAlreadyOnAnotherChain(entry: $existing, chain: $chain);
                }

                return $existing;
            }

            // Lock the last entry OF THIS CHAIN so a concurrent event cannot read the same balance. The
            // lock is narrowed because a chain's balance is its own, NOT because two chains stop waiting
            // for each other: measured on MariaDB 10.11, a writer of another chain waits exactly as it
            // does for the single-chain query that shipped, and only an index that includes the company
            // column frees it. LedgerChain's docblock has the measurements.
            $previous = $chain->narrow(VendorLedgerEntry::query())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $balanceAfter = round(((float) ($previous->balance_after ?? 0)) + $credit - $debit, 4);

            return VendorLedgerEntry::create($chain->entityForWriting() + [
                'seller_id' => $sellerId,
                'seller_is' => $sellerIs,
                'entry_type' => $entryType,
                'credit' => $credit,
                'debit' => $debit,
                'balance_after' => $balanceAfter,
                'status' => $status,
                'available_at' => $availableAt,
                'currency' => $currency,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => $description,
            ]);
        }, attempts: 3);
    }

    /**
     * The four buckets the phase specification asks to be kept apart, rather than one number.
     *
     * @return array{pending: float, available: float, reserved: float, paid: float, balance: float}
     */
    public function balances(int|string $sellerId, string $sellerIs = 'seller', ?LedgerChain $chain = null): array
    {
        $empty = ['pending' => 0.0, 'available' => 0.0, 'reserved' => 0.0, 'paid' => 0.0, 'balance' => 0.0];

        if (!Schema::hasTable('vendor_ledger_entries')) {
            return $empty;
        }

        $rows = $this->entriesOf(sellerId: $sellerId, sellerIs: $sellerIs, chain: $chain)
            ->selectRaw('status, SUM(credit) as credits, SUM(debit) as debits')
            ->groupBy('status')
            ->get();

        $balances = $empty;
        foreach ($rows as $row) {
            $net = round((float) $row->credits - (float) $row->debits, 4);
            if (array_key_exists($row->status, $balances)) {
                $balances[$row->status] = $net;
            }
            $balances['balance'] = round($balances['balance'] + $net, 4);
        }

        return $balances;
    }

    /**
     * The same four buckets and the withdrawable amount, kept apart by the currency each entry is in (K-04.2).
     *
     * `balances()` sums every entry whatever currency it names, which is a sum of riyals and dirhams the moment a seller sells in
     * two markets. Four screens printed that sum as one number — the shop overview, the payout screen, the daily briefing and the
     * seller's own reconciliation — and the briefing printed it **under the currency code `SAR`**, which is worse than leaving it
     * unlabelled. This is the one place the per-currency figures come from, so the statement, those four screens and anything
     * added later cannot disagree about what a shop holds.
     *
     * An entry naming no currency is read as the store's base currency, as `SettlementCurrency` reads one, so the entries of
     * before do not become a currency of their own. The keys are sorted, so two readers of the same account see the same order.
     *
     * @return array<string, array{pending: float, available: float, reserved: float, paid: float, balance: float, withdrawable: float}>
     */
    public function balancesByCurrency(int|string $sellerId, string $sellerIs = 'seller'): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return [];
        }

        $empty = ['pending' => 0.0, 'available' => 0.0, 'reserved' => 0.0, 'paid' => 0.0, 'balance' => 0.0];
        $base = (string) $this->baseCurrency();
        $buckets = [];

        $rows = $this->entriesOf(sellerId: $sellerId, sellerIs: $sellerIs, chain: null)
            ->selectRaw('currency, status, SUM(credit) as credits, SUM(debit) as debits')
            ->groupBy('currency', 'status')
            ->get();

        foreach ($rows as $row) {
            $code = is_string($row->currency) && trim($row->currency) !== '' ? trim($row->currency) : $base;
            $buckets[$code] ??= $empty;
            $net = round((float) $row->credits - (float) $row->debits, 4);

            if (array_key_exists($row->status, $buckets[$code])) {
                $buckets[$code][$row->status] = round($buckets[$code][$row->status] + $net, 4);
            }

            $buckets[$code]['balance'] = round($buckets[$code]['balance'] + $net, 4);
        }

        $claimed = $this->settlementClaimedNetByCurrency($sellerId, $sellerIs);
        ksort($buckets);

        foreach ($buckets as $code => $figures) {
            // The same formula `withdrawable()` applies, asked of one currency: balance less what is still in the return window
            // and less what a settlement has already claimed.
            $buckets[$code]['withdrawable'] = round($figures['balance'] - $figures['pending'] - ($claimed[$code] ?? 0.0), 4);
        }

        return $buckets;
    }

    /**
     * What a seller's account holds in each currency its money is in: `balancesByCurrency()`, with every label read by `currenciesOf()`.
     *
     * A payout is drawn on this, and every screen that shows a seller or an administrator what the account holds reads it, so that no two of them can say
     * different things of one account.
     *
     * @return array<string, array{pending: float, available: float, reserved: float, paid: float, balance: float, withdrawable: float}>
     */
    public function account(int|string $sellerId, string $sellerIs = 'seller'): array
    {
        $labelled = $this->balancesByCurrency(sellerId: $sellerId, sellerIs: $sellerIs);

        return $this->accountUnder(
            currencies: $this->currenciesOf(labels: array_keys($labelled), sellerId: $sellerId, sellerIs: $sellerIs),
            labelled: $labelled,
        );
    }

    /**
     * The same from the two halves it is made of, for a reader that needs to know what each label was read as.
     *
     * @param  array<string, string>  $currencies  currenciesOf()
     * @param  array<string, array<string, float>>  $labelled  balancesByCurrency()
     * @return array<string, array<string, float>>
     */
    public function accountUnder(array $currencies, array $labelled): array
    {
        $account = [];

        foreach ($labelled as $label => $buckets) {
            foreach ($buckets as $bucket => $amount) {
                $held = $account[$currencies[$label]][$bucket] ?? 0.0;
                $account[$currencies[$label]][$bucket] = round($held + $amount, 4);
            }
        }

        ksort($account);

        return $account;
    }

    /**
     * The rows a person reads beside "you can ask for", from which it follows: what is available, less what is reserved for a payout, less what a
     * settlement being prepared has claimed.
     *
     * The bucket `available` never goes down again after a payout, because the entry that takes the money out stands under `paid` or `reserved`; read to
     * a seller as it is, it counts money that has already left. What a paid settlement claimed lies under `paid`, not among what is available.
     *
     * @param  array<string, float>  $held  one currency of {@see account()}
     * @return array{available: float, settling: float}
     */
    public static function rowsOf(array $held): array
    {
        $claimed = $held['balance'] - $held['pending'] - $held['withdrawable'];
        $reserved = max(0.0, -$held['reserved']);
        $settling = round(max(0.0, min($claimed, $held['available'] - $held['withdrawable'] - $reserved)), 4);

        return ['available' => round($held['withdrawable'] + $reserved + $settling, 4), 'settling' => $settling];
    }

    /**
     * The currency the money under each label of a seller's entries is in: the one it names, or the store's own when it names none.
     *
     * A label is believed when the seller has a commission in that currency, because one is recorded beside every sale. The ledger once stamped
     * its entries with the currency the customer was browsing in, over an amount in the store's own (baseCurrency()), and such entries may still
     * stand: riyals paid out as the dollars on their label would be nearly four times what is owed.
     *
     * The store's own label is the other way about on a payout. Every payout used to be written in the store's own money whatever it was drawn on, so a
     * shop that sells only in dinars and once asked to be paid holds an entry in riyals and never held a riyal. Where nothing but payouts stands under the
     * store's own money and the seller sells in one other currency, those payouts are read in that one. A withdrawal settled by hand was converted into the
     * store's own money when it was written, so it is in what its label says.
     *
     * @param  iterable<string|null>  $labels  every label the seller's entries carry
     * @return array<string, string>  the label, an empty string for none => the code
     */
    public function currenciesOf(iterable $labels, int|string $sellerId, string $sellerIs = 'seller'): array
    {
        $codes = [];

        foreach ($labels as $label) {
            // Asked for once, and not at all where there is no label to read.
            $own ??= (string) $this->baseCurrency();
            $named = $this->currencyCode(label: $label);
            $isAnotherCurrency = !in_array($named, ['', $this->currencyCode(label: $own)], true)
                && $this->hasSoldIn(currency: $named, sellerId: $sellerId, sellerIs: $sellerIs);
            $codes[(string) $label] = $isAnotherCurrency ? $named : $own;
        }

        $soldIn = array_values(array_unique(array_filter($codes, static fn (string $code): bool => $code !== ($own ?? ''))));

        if (count($soldIn) !== 1 || !in_array($own, $codes, true) || !$this->holdsOnlyPayoutsIn($own, $codes, $sellerId, $sellerIs)) {
            return $codes;
        }

        return array_fill_keys(array_keys($codes), $soldIn[0]);
    }

    /** @param  array<string, string>  $codes  the label => the code it is read as */
    private function holdsOnlyPayoutsIn(string $currency, array $codes, int|string $sellerId, string $sellerIs): bool
    {
        return VendorLedgerEntry::query()
            ->forSeller($sellerId, $sellerIs)
            ->where(static fn (Builder $entry): Builder => $entry
                ->whereNull('reference_type')
                ->orWhereNotIn('reference_type', PayoutService::REFERENCES_OF_A_PAYOUT))
            ->distinct()
            ->pluck('currency')
            ->doesntContain(static fn (?string $label): bool => ($codes[trim((string) $label)] ?? $currency) === $currency);
    }

    private function hasSoldIn(string $currency, int|string $sellerId, string $sellerIs): bool
    {
        return Schema::hasTable('order_item_commissions')
            && OrderItemCommission::where(['seller_id' => $sellerId, 'seller_is' => $sellerIs, 'currency' => $currency])->exists();
    }

    /**
     * What a settlement has already claimed, per currency, so one currency's settled earning cannot lower another's withdrawable.
     *
     * @return array<string, float>
     */
    private function settlementClaimedNetByCurrency(int|string $sellerId, string $sellerIs = 'seller'): array
    {
        if (!Schema::hasTable('vendor_ledger_entries') || !Schema::hasColumn('vendor_ledger_entries', 'settlement_id')) {
            return [];
        }

        $base = (string) $this->baseCurrency();
        $claimed = [];

        $rows = $this->entriesOf(sellerId: $sellerId, sellerIs: $sellerIs, chain: null)
            ->whereNotNull('settlement_id')
            ->selectRaw('currency, SUM(credit) as credits, SUM(debit) as debits')
            ->groupBy('currency')
            ->get();

        foreach ($rows as $row) {
            $code = is_string($row->currency) && trim($row->currency) !== '' ? trim($row->currency) : $base;
            $claimed[$code] = round(($claimed[$code] ?? 0.0) + (float) $row->credits - (float) $row->debits, 4);
        }

        return $claimed;
    }

    /**
     * The amount a seller can actually request a payout for, right now.
     *
     * It is the running balance minus anything still `pending`. That one formula handles every case
     * the `available` bucket gets wrong on its own:
     *
     *   - a `reserved` payout hold is a debit, so it already lowers the balance;
     *   - a `paid` payout is a debit, so it already lowers the balance;
     *   - but the *earning* credit keeps `available` status forever, so the `available` bucket
     *     overstates once any of it has been reserved or paid.
     *
     * Balance − pending nets the holds and the payouts while excluding money still in the return
     * window. Worked through: earn 400, reserve 300 -> balance 100, pending 0 -> withdrawable 100;
     * then pay it -> balance 100, pending 0 -> still 100 (the reserved-to-paid move changes nothing).
     *
     * Without this, a second payout request would see the full earning again and double-spend it.
     */
    public function withdrawable(int|string $sellerId, string $sellerIs = 'seller', ?LedgerChain $chain = null): float
    {
        $balances = $this->balances(sellerId: $sellerId, sellerIs: $sellerIs, chain: $chain);

        // Also exclude money already claimed by a settlement. SettlementEngine pays earnings through the
        // settlement channel by stamping `settlement_id` on them (and, on markPaid, relabelling them
        // `paid` WITHOUT an offsetting debit), so those credits still sit inside `balance`. Counting them
        // here would let the same earning be withdrawn a second time through a payout request — the two
        // payout channels drawing on one pool. Netting out the settlement-claimed amount keeps them
        // mutually exclusive on the same money.
        return round(
            $balances['balance'] - $balances['pending'] - $this->settlementClaimedNet(sellerId: $sellerId, sellerIs: $sellerIs, chain: $chain),
            4,
        );
    }

    /**
     * The net amount (credits − debits) of this seller's ledger entries that a settlement has claimed
     * (`settlement_id` set). Guarded on the column existing so ledger-only unit tests are unaffected.
     */
    private function settlementClaimedNet(int|string $sellerId, string $sellerIs = 'seller', ?LedgerChain $chain = null): float
    {
        if (!Schema::hasTable('vendor_ledger_entries') || !Schema::hasColumn('vendor_ledger_entries', 'settlement_id')) {
            return 0.0;
        }

        $row = $this->entriesOf(sellerId: $sellerId, sellerIs: $sellerIs, chain: $chain)
            ->whereNotNull('settlement_id')
            ->selectRaw('SUM(credit) as credits, SUM(debit) as debits')
            ->first();

        return round((float) ($row->credits ?? 0) - (float) ($row->debits ?? 0), 4);
    }

    /**
     * Move entries from pending to available once their window has passed.
     *
     * Status is the only field an entry may ever change, and only along this one path: an earning
     * maturing out of the return window is not a correction, it is the event the entry was created
     * anticipating. The amounts are untouched.
     */
    public function releaseMatured(?\DateTimeInterface $asOf = null): int
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return 0;
        }

        $asOf = $asOf ?? now();

        $query = VendorLedgerEntry::query()
            ->where('status', VendorLedgerEntry::STATUS_PENDING)
            ->whereNotNull('available_at')
            ->where('available_at', '<=', $asOf);

        // Only mature an order earning once its order actually completed. Earnings are credited at
        // placement, so a cancelled, failed or returned order still carries its credit; without this
        // gate it would turn into payable money the moment its window passed. An order-linked earning
        // matures only when the order is `delivered`; anything not linked to an order (a manual
        // adjustment) matures on time as before. Guarded on the tables existing so unit tests that
        // exercise the ledger in isolation are unaffected.
        if (Schema::hasTable('order_details') && Schema::hasTable('orders')) {
            $query->where(function ($q) {
                $q->where('reference_type', '!=', 'order_details')
                    ->orWhereIn('reference_id', function ($sub) {
                        $sub->select('order_details.id')
                            ->from('order_details')
                            ->join('orders', 'orders.id', '=', 'order_details.order_id')
                            ->where('orders.order_status', 'delivered');
                    });
            });
        }
        $this->holdTheEntriesOfAnEditWithTheirSale($query);
        if ($waiting = SecondLookAtARefusal::linesThatWait()) {
            $query->where(static fn (Builder $entries): Builder => $entries->whereNull('reference_type')->orWhere('reference_type', '!=', 'order_details')->orWhereNotIn('reference_id', $waiting));
        }

        return $query->update(['status' => VendorLedgerEntry::STATUS_AVAILABLE, 'updated_at' => now()]);
    }

    /**
     * What an edit added to a sale, or took off it, matures with that sale and never before it: only once the order is delivered, and not at all where the edit
     * dropped the line, whose own earning then stays pending beside it. The two add up to nothing, and either of them alone would be paid out.
     */
    private function holdTheEntriesOfAnEditWithTheirSale(Builder $query): void
    {
        if (!Schema::hasTable('order_item_commission_edits') || !Schema::hasTable('order_details') || !Schema::hasTable('orders')) {
            return;
        }

        $query->where(function (Builder $entries): void {
            $entries->whereNull('reference_type')
                ->orWhere('reference_type', '!=', OrderItemCommissionEdit::LEDGER_REFERENCE)
                ->orWhereIn('reference_id', OrderItemCommissionEdit::query()
                    ->join('order_details', 'order_details.id', '=', 'order_item_commission_edits.order_details_id')
                    ->join('orders', 'orders.id', '=', 'order_details.order_id')
                    ->where('orders.order_status', 'delivered')
                    ->select('order_item_commission_edits.id'));
        });
    }

    /**
     * The chain an entry of this seller, selling company and currency belongs to (E-17).
     *
     * Public because a caller that wants one chain's position rather than the seller's whole ledger
     * has to name the same chain the writer used, and this is where a currency label becomes the code
     * the chain is keyed by.
     */
    public function chain(
        int|string $sellerId,
        string $sellerIs = 'seller',
        ?int $legalEntityId = null,
        ?string $currency = null,
    ): LedgerChain {
        $base = $this->currencyCode(label: $this->baseCurrency());
        $code = $this->currencyCode(label: $currency);
        $code = $code !== '' ? $code : $base;

        return LedgerChain::of(
            sellerId: $sellerId,
            currency: $code,
            currencyIsTheBaseOne: $code === $base,
            sellerIs: $sellerIs,
            legalEntityId: $legalEntityId,
            defaultCompanyId: $this->companyOfTheDefaultStore(),
        );
    }

    /** The chain an entry already on the ledger belongs to. */
    public function chainOf(VendorLedgerEntry $entry): LedgerChain
    {
        $company = $entry->getAttribute(LedgerChain::ENTITY_COLUMN);

        return $this->chain(
            sellerId: $entry->seller_id,
            sellerIs: $entry->seller_is ?? 'seller',
            legalEntityId: $company === null ? null : (int) $company,
            currency: $entry->currency,
        );
    }

    /**
     * Every chain a seller holds money in, by its key, in an order that does not move between two readings.
     *
     * @return array<string, LedgerChain>
     */
    public function chainsOfSeller(int|string $sellerId, string $sellerIs = 'seller'): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return [];
        }

        $chains = [];
        $labels = VendorLedgerEntry::query()
            ->forSeller($sellerId, $sellerIs)
            ->distinct()
            ->get(['seller_id', 'seller_is', 'currency', ...($this->recordsCompanies() ? [LedgerChain::ENTITY_COLUMN] : [])]);

        foreach ($labels as $entry) {
            $chain = $this->chainOf($entry);
            $chains[$chain->key()] ??= $chain;
        }

        ksort($chains);

        return $chains;
    }

    /**
     * The currencies a seller's entries name and are not in: the ledger once stamped an entry with the currency the customer was browsing in, over an
     * amount in the store's own (currenciesOf()). While one stands, no chain of that seller says what it holds.
     *
     * @return list<string>
     */
    public function currenciesNamedInError(int|string $sellerId, string $sellerIs = 'seller'): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return [];
        }

        $labels = VendorLedgerEntry::query()->forSeller($sellerId, $sellerIs)->distinct()->pluck('currency');
        $own = $this->currencyCode(label: $this->baseCurrency());
        $wrong = [];

        foreach ($this->currenciesOf(labels: $labels, sellerId: $sellerId, sellerIs: $sellerIs) as $label => $code) {
            $named = $this->currencyCode(label: (string) $label) ?: $own;

            if ($named !== $this->currencyCode(label: $code)) {
                $wrong[] = $named;
            }
        }

        return array_values(array_unique($wrong));
    }

    /**
     * Makes whoever else would pay this seller at the same moment wait until this transaction ends.
     *
     * What may be paid out is read and then written against, and the two channels that pay a seller, a payout and a settlement, read the same money.
     * It is the FIRST thing such a transaction does: a balance read before the wait is the balance of before the other one was paid. That covers a question
     * about the schema too. MySQL 8 keeps its catalogue in InnoDB, so `Schema::hasTable()` is a read, and the balance is then read as of that moment.
     */
    public function holdWhileThisSellerIsPaid(int|string $sellerId, string $sellerIs = 'seller'): void
    {
        if ($sellerIs === 'seller' && DB::table('sellers')->where('id', $sellerId)->lockForUpdate()->value('id') !== null) {
            return;
        }

        VendorLedgerEntry::query()->forSeller($sellerId, $sellerIs)->orderBy('id')->lockForUpdate()->first(['id']);
    }

    /** Asked only once chains are told apart by company, because nothing else reads it. */
    private function companyOfTheDefaultStore(): ?int
    {
        if (!LedgerChain::areKeptApart() || !$this->recordsCompanies()) {
            return null;
        }

        $company = app(LegalEntityRegistry::class)->forCountry(StorefrontResolver::fromConfig()->defaultCountry());

        return $company === null ? null : (int) $company->id;
    }

    /**
     * The entry this event is already on, in whatever chain, or null where the ledger has never seen it.
     *
     * The event is the seller, the entry type and the reference, which is the tuple that makes recording
     * one order line twice credit it once. Public because a writer reversing an event has to label its
     * reversal with the currency of the entry it reverses, or the two land in different chains and a line
     * refunded in full leaves money payable (RefundReversalService).
     */
    public function eventAlreadyRecorded(
        int|string $sellerId,
        string $entryType,
        ?string $referenceType,
        int|string|null $referenceId,
        string $sellerIs = 'seller',
    ): ?VendorLedgerEntry {
        return VendorLedgerEntry::query()
            ->forSeller($sellerId, $sellerIs)
            ->where('entry_type', $entryType)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->first();
    }

    /**
     * The entries a reader is asking about: one chain's, when it named one, or the seller's whole
     * ledger, which is what every reader asked for before chains were told apart and still is for a
     * screen that shows a seller their whole position.
     */
    private function entriesOf(int|string $sellerId, string $sellerIs, ?LedgerChain $chain): Builder
    {
        $entries = $chain === null
            ? VendorLedgerEntry::query()->forSeller($sellerId, $sellerIs)
            : $chain->narrow(VendorLedgerEntry::query());

        return $this->reader === null ? $entries : $this->reader->ofTheLedger(lines: $entries, sellerId: $sellerId);
    }

    /**
     * A currency label as the chain key spells it: upper case and trimmed, empty when the label names nothing.
     *
     * Public because this is the one spelling of a currency code on the seller ledger, and SettlementCurrency asks for it rather than keeping a second one of its own: a
     * settlement that normalised `sar ` differently from the chain would be drawn across two chains and report a balance belonging to only one of them.
     */
    public function currencyCode(?string $label): string
    {
        return mb_strtoupper(trim((string) $label));
    }

    /**
     * The store's base currency, which is the one ledger amounts are in.
     *
     * Public because anything reporting a ledger figure has to label it with the same code the
     * entry was stamped with; a second reading of the setting elsewhere is how the label and the
     * amount drift apart.
     */
    public function baseCurrency(): ?string
    {
        try {
            // The store's base/default currency, NOT the viewer's display currency. Ledger amounts are
            // stored in base currency (nothing is converted at add-to-cart), so stamping the entry with
            // session('currency_code') mislabelled every entry for a customer browsing in another
            // currency — and SettlementEngine/payout take their currency from the entry, so a payout
            // could carry the wrong code. The amount was always correct; only the label was wrong.
            $id = getWebConfig(name: 'system_default_currency');

            return $id ? \App\Models\Currency::find($id)?->code : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The one currency a seller's entries are all in, or null when there is no one answer: the ledger holds none of theirs, holds two, or names none in a
     * store that has no currency of its own.
     *
     * A payout draws on the account and has no order to say what its money is, so it asks here. It was written in the store's own currency whatever the
     * account held: a shop that sells only in Kuwait took its dinars out in riyals, and its statement, which adds no two currencies, lost its totals.
     */
    public function currencyOfSeller(int|string $sellerId, string $sellerIs = 'seller'): ?string
    {
        $currencies = array_keys($this->account(sellerId: $sellerId, sellerIs: $sellerIs));

        return count($currencies) === 1 && $currencies[0] !== '' ? (string) $currencies[0] : null;
    }

    /**
     * Whether an entry carries the company that earned it.
     *
     * The same question LedgerChain asks before it writes the column, asked through LedgerChain so there is one answer: the
     * registry is on, the table is there, and the column is there. Dormant until the migration runs.
     */
    public function recordsCompanies(): bool
    {
        return LedgerChain::entityIsRecorded();
    }

    /**
     * The one company a seller's entries all name, or null when they name none, more than one, or the column is dormant.
     *
     * Two companies in one seller's ledger is not a company for that seller: it is a seller whose entries disagree, and the
     * caller is told nothing rather than told the first of them.
     */
    public function companyOfSeller(int|string $sellerId, string $sellerIs = 'seller'): ?int
    {
        if (!$sellerId || !$this->recordsCompanies()) {
            return null;
        }

        if (LedgerChain::areKeptApart()) {
            $companies = array_unique(array_map(static fn (LedgerChain $chain): ?int => $chain->company(), array_values($this->chainsOfSeller(sellerId: $sellerId, sellerIs: $sellerIs))));

            return count($companies) === 1 ? reset($companies) : null;
        }

        // Every value the seller's entries carry, NULLS INCLUDED. Money earned before the column existed is not that company's
        // money, so a ledger that is part one company and part none names neither: a debit drawn on the whole of it would
        // otherwise be charged to a company that only earned some of it.
        $companies = VendorLedgerEntry::query()
            ->forSeller($sellerId, $sellerIs)
            ->distinct()
            ->limit(2)
            ->pluck(LedgerChain::ENTITY_COLUMN);

        if ($companies->count() !== 1) {
            return null;
        }

        $only = $companies->first();

        return $only === null ? null : (int) $only;
    }

    /** The company one entry names, or null when it names none or the column is dormant. */
    public function companyOfEntry(int|string|null $entryId): ?int
    {
        if (!$entryId || !$this->recordsCompanies()) {
            return null;
        }

        $company = VendorLedgerEntry::query()->whereKey($entryId)->value(LedgerChain::ENTITY_COLUMN);

        return $company === null ? null : (int) $company;
    }
}
