<?php

namespace App\Services\Marketplace;

use App\Models\OrderItemCommission;
use App\Models\VendorLedgerEntry;
use App\Models\VendorSettlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Financial reconciliation (Phase 3, Stage E).
 *
 * A read-only integrity check over the financial core built in Stage B — the vendor ledger, the
 * commission snapshots, and the settlements. It asserts the invariants those pieces are supposed to
 * hold and reports anything that drifts. It writes nothing; a green report is the expected result and
 * a valuable one — it is the monitor that would catch a future bug the moment it corrupts a balance.
 *
 * Each check returns its scope, how many things it examined, and a list of discrepancies (empty when
 * everything reconciles). Every comparison is derived in PHP from portable aggregate queries, so it
 * runs identically on MariaDB and the SQLite test database.
 *
 * Two amounts are compared, and shown, in the currency they are in: to a cent of slack where the books keep parts of a coin, and to the coin where they
 * keep whole ones (SellerMoney), because a cent of a dinar is ten fils that somebody was or was not paid.
 */
class ReconciliationService
{
    public function __construct(
        private readonly SellerRevenueCurrency $currencies,
        private readonly SellerMoney $money,
    ) {
    }

    /**
     * Run every check.
     *
     * @return array<int, array{key: string, label: string, scope: string, checked: int, discrepancies: array}>
     */
    public function run(): array
    {
        return [
            $this->ledgerRunningBalanceIntegrity(),
            $this->commissionSnapshotVsLedger(),
            $this->settlementIntegrity(),
            $this->pendingEarningsCanMature(),
            $this->legacyWithdrawsBridged(),
        ];
    }

    /**
     * Consolidation monitor: every APPROVED legacy withdraw (money that left through seller_wallets)
     * should be mirrored into the vendor ledger as a `legacy_withdraw` debit, so the ledger is the
     * single record of all payouts and its withdrawable() cannot be double-drawn. New approvals are
     * bridged automatically; a non-zero count here is the historical backlog from before the bridge —
     * legacy payouts that predate consolidation and are not yet reflected in the ledger.
     */
    public function legacyWithdrawsBridged(): array
    {
        $discrepancies = [];
        $checked = 0;

        if (Schema::hasTable('withdraw_requests') && Schema::hasTable('vendor_ledger_entries')) {
            $checked = 1;
            $unbridged = DB::table('withdraw_requests')
                ->where('approved', 1)
                ->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('vendor_ledger_entries')
                        ->whereColumn('vendor_ledger_entries.reference_id', 'withdraw_requests.id')
                        ->where('vendor_ledger_entries.reference_type', 'legacy_withdraw');
                })
                ->count();

            if ($unbridged > 0) {
                $discrepancies[] = [
                    'ref' => 'approved legacy withdrawals not mirrored in the ledger',
                    'expected' => 0,
                    'actual' => $unbridged,
                    'delta' => $unbridged,
                ];
            }
        }

        return [
            'key' => 'legacy_withdraws_bridged',
            'label' => 'Legacy withdrawals are mirrored into the ledger',
            'scope' => 'global count',
            'checked' => $checked,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * Every pending order earning must carry an `available_at`, or `releaseMatured()` can never move it
     * to available and the seller can never be settled or paid. This is the monitor for the maturation
     * defect the audit found: a pending `order_earning` with a null `available_at` is stuck money, and a
     * non-zero count here is the alarm that earnings are being booked without a maturation date again.
     */
    public function pendingEarningsCanMature(): array
    {
        $discrepancies = [];
        $checked = 0;

        if (Schema::hasTable('vendor_ledger_entries')) {
            $checked = 1;
            $stuck = VendorLedgerEntry::where('entry_type', VendorLedgerEntry::TYPE_ORDER_EARNING)
                ->where('status', VendorLedgerEntry::STATUS_PENDING)
                ->whereNull('available_at')
                ->count();

            if ($stuck > 0) {
                $discrepancies[] = [
                    'ref' => 'order earnings with no maturation date',
                    'expected' => 0,
                    'actual' => $stuck,
                    'delta' => $stuck,
                ];
            }
        }

        return [
            'key' => 'earnings_can_mature',
            'label' => 'Pending order earnings carry a maturation date',
            'scope' => 'global count',
            'checked' => $checked,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * Every seller's last running balance must equal the net of all their entries. This is the core
     * invariant of the running-balance ledger: if `balance_after` was ever maintained wrongly, the
     * cumulative figure and the independent sum diverge here.
     *
     * A balance runs over the whole ledger of a seller until chains are kept apart (E-17), and over one company and one currency from then on, so it is
     * compared with the entries it ran over and with no others.
     */
    public function ledgerRunningBalanceIntegrity(): array
    {
        $discrepancies = [];
        $checked = 0;

        if (Schema::hasTable('vendor_ledger_entries')) {
            foreach ($this->runningBalances() as $entries) {
                $checked++;
                $codes = $entries->pluck('currency')->unique();
                $difference = $this->difference(
                    expected: (float) $entries->sum('credits') - (float) $entries->sum('debits'),
                    actual: (float) VendorLedgerEntry::where('id', $entries->max('last_id'))->value('balance_after'),
                    currency: $codes->count() === 1 ? $codes->first() : null,
                );

                if ($difference !== null) {
                    $discrepancies[] = [
                        'ref' => "seller {$entries->first()->seller_id} ({$entries->first()->seller_is})"
                            . (LedgerChain::areKeptApart() ? ', ' . LedgerChain::describeTheChainOf($entries->first()) : ''),
                    ] + $difference;
                }
            }
        }

        return [
            'key' => 'ledger_running_balance',
            'label' => 'Ledger running balance matches the sum of entries',
            'scope' => 'per seller',
            'checked' => $checked,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * The entries behind each running balance, added up once per currency label: a seller's whole ledger, or one chain of it where chains are
     * kept apart.
     *
     * @return Collection<string, Collection<int, VendorLedgerEntry>> each carrying `credits`, `debits`, `last_id` and the code its label is read as
     */
    private function runningBalances(): Collection
    {
        $keptApart = LedgerChain::areKeptApart();
        $columns = array_merge(
            ['seller_id', 'seller_is', 'currency'],
            $keptApart && LedgerChain::entityIsRecorded() ? [LedgerChain::ENTITY_COLUMN] : [],
        );
        $sums = VendorLedgerEntry::query()
            ->select($columns)
            ->selectRaw('SUM(credit) as credits, SUM(debit) as debits, MAX(id) as last_id')
            ->groupBy($columns)
            ->get();
        $codes = $this->currencies->codesOf($sums->pluck('currency'));

        return $sums
            ->each(fn (VendorLedgerEntry $entries) => $entries->setAttribute('currency', mb_strtoupper($codes[(string) $entries->currency])))
            ->groupBy(fn (VendorLedgerEntry $entries): string => implode('/', array_merge(
                [$entries->seller_id, $entries->seller_is],
                $keptApart ? [$entries->getAttribute(LedgerChain::ENTITY_COLUMN), $entries->currency] : [],
            )));
    }

    /**
     * Every commission snapshot has a matching ledger `commission_charge`. At order time each line
     * writes both, so the totals must agree; a divergence means a charge was recorded without its
     * snapshot or vice versa. Each currency is compared with itself, because a sum of riyals and dinars
     * is no commission anybody charged and hides one that is short of its own: a dinar charged as a riyal is
     * out of both.
     */
    public function commissionSnapshotVsLedger(): array
    {
        $discrepancies = [];
        $checked = 0;

        if (Schema::hasTable('order_item_commissions') && Schema::hasTable('vendor_ledger_entries')) {
            $checked = 1;
            $recorded = $this->sumsPerSeller(query: OrderItemCommission::query(), amount: 'commission_amount');
            $charged = $this->sumsPerSeller(
                query: VendorLedgerEntry::where('entry_type', VendorLedgerEntry::TYPE_COMMISSION_CHARGE),
                // Net: an edit that makes a sale smaller gives commission back as a credit of the same type.
                amount: 'debit - credit',
            );
            $snapshots = $this->totalsByCurrency(perSeller: $recorded, soldIn: $recorded);
            $charges = $this->totalsByCurrency(perSeller: $charged, soldIn: $recorded);
            $codes = array_keys($snapshots + $charges);

            foreach ($codes as $code) {
                $difference = $this->difference(expected: $snapshots[$code] ?? 0.0, actual: $charges[$code] ?? 0.0, currency: $code);

                if ($difference !== null) {
                    $discrepancies[] = ['ref' => 'all commission' . (count($codes) > 1 ? ' ' . $code : '')] + $difference;
                }
            }
        }

        return [
            'key' => 'commission_snapshot_vs_ledger',
            'label' => 'Commission snapshots equal the ledger commission charges',
            'scope' => 'global total',
            'checked' => $checked,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * Each settlement's claimed entries must sum to its stored net, and their count must match. A
     * settlement is meant to be an immutable roll-up of the entries it claimed via settlement_id, so
     * the roll-up and the entries can never disagree.
     */
    public function settlementIntegrity(): array
    {
        $discrepancies = [];
        $checked = 0;

        if (Schema::hasTable('vendor_settlements') && Schema::hasTable('vendor_ledger_entries')) {
            $storesOwn = $this->currencies->codeOf(null);

            foreach (VendorSettlement::query()->cursor() as $settlement) {
                $checked++;
                $rows = VendorLedgerEntry::where('settlement_id', $settlement->id)
                    ->selectRaw('SUM(credit) as credits, SUM(debit) as debits, COUNT(*) as n')->first();

                $difference = $this->difference(
                    expected: (float) $settlement->net_amount,
                    actual: (float) ($rows->credits ?? 0) - (float) ($rows->debits ?? 0),
                    currency: $settlement->currency ?: $storesOwn,
                );
                $count = (int) ($rows->n ?? 0);

                if ($difference !== null) {
                    $discrepancies[] = ['ref' => "settlement {$settlement->reference}"] + $difference;
                } elseif ($settlement->entry_count !== null && (int) $settlement->entry_count !== $count) {
                    $discrepancies[] = [
                        'ref' => "settlement {$settlement->reference} (entry count)",
                        'expected' => (int) $settlement->entry_count,
                        'actual' => $count,
                        'delta' => $count - (int) $settlement->entry_count,
                    ];
                }
            }
        }

        return [
            'key' => 'settlement_integrity',
            'label' => 'Settlements match the entries they claimed',
            'scope' => 'per settlement',
            'checked' => $checked,
            'discrepancies' => $discrepancies,
        ];
    }

    /**
     * The two amounts and what is between them, or null where they are the same money.
     *
     * @return array{expected: float, actual: float, delta: float}|null
     */
    private function difference(float $expected, float $actual, ?string $currency): ?array
    {
        $expected = $this->money->shown(amount: $expected, currency: $currency);
        $actual = $this->money->shown(amount: $actual, currency: $currency);

        return abs($actual - $expected) > $this->money->slackOf($currency)
            ? ['expected' => $expected, 'actual' => $actual, 'delta' => $this->money->shown(amount: $actual - $expected, currency: $currency)]
            : null;
    }

    /** @return array<string, array<string, float>> one column added up for each seller, within each currency its rows name */
    private function sumsPerSeller(Builder $query, string $amount): array
    {
        $rows = $query->selectRaw("seller_is, seller_id, currency, SUM({$amount}) as total")->groupBy('seller_is', 'seller_id', 'currency')->get();
        $codes = $this->currencies->codesOf($rows->pluck('currency'));
        $sums = [];

        foreach ($rows as $row) {
            $seller = $row->seller_is . '/' . $row->seller_id;
            $code = $codes[(string) $row->currency];
            $sums[$seller][$code] = ($sums[$seller][$code] ?? 0.0) + (float) $row->total;
        }

        return $sums;
    }

    /**
     * The same added up over every seller. A currency the seller has no commission in is an old label over the store's own money, as the ledger reads
     * one (VendorLedger::currenciesOf()).
     *
     * @param  array<string, array<string, float>>  $perSeller
     * @param  array<string, array<string, float>>  $soldIn
     * @return array<string, float>
     */
    private function totalsByCurrency(array $perSeller, array $soldIn): array
    {
        $storesOwn = $this->currencies->codeOf(null);
        $totals = [];

        foreach ($perSeller as $seller => $sums) {
            foreach ($sums as $named => $sum) {
                $code = isset($soldIn[$seller][$named]) ? $named : $storesOwn;
                $totals[$code] = ($totals[$code] ?? 0.0) + $sum;
            }
        }

        return $totals;
    }

    /** True when every check reconciles. */
    public function isClean(array $results): bool
    {
        foreach ($results as $r) {
            if (!empty($r['discrepancies'])) {
                return false;
            }
        }

        return true;
    }
}
