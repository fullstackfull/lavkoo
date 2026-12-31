<?php

namespace App\Services\Marketplace;

use App\Models\OrderItemCommissionEdit;
use App\Models\VendorLedgerEntry;
use App\Services\Platform\Policy;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Does what the seller sold add up to what the seller was credited?
 *
 * The platform already reconciles itself — `ReconciliationService` checks the ledger's running
 * balance, the commission snapshots and the settlements, across every shop, for whoever runs the
 * marketplace. None of that reaches the seller, who has the same question about their own money and
 * no way to ask it: they can see orders, and they can see a balance, and nothing joins the two.
 *
 * So this walks the same chain one shop at a time and shows each hand-off:
 *
 *   delivered lines → an earning recorded for each → a credit in the ledger for each
 *
 * and names what fell out at every step. A line delivered with no earning recorded is money the
 * seller has earned and not been told about; an earning with no credit is money recorded and not
 * paid into the balance. Both are real states with real causes — settlement not yet run, a job that
 * failed — and both are things a seller is entitled to see rather than discover a month later.
 *
 * Nothing here is estimated. Every figure is a sum over rows that exist, and where a row does not
 * exist the answer is that it does not exist.
 *
 * What is compared is the SALE: what each line earned when it was sold, and what was credited for it then. A refund is a later event with
 * entries of its own, on the statement, and it belongs to neither side.
 *
 * Every figure is in the one currency of the window and shown to its decimals (SellerMoney).
 */
class SellerReconciliationService
{
    /** Enough to open, not so many that the answer becomes a report nobody reads. */
    private const SAMPLE_SIZE = 20;

    /** One per line sold. What an edit added to a sale or took off it is an amount of that line's and not another line. */
    private const IS_AN_EARNING = 'entry_type = ? AND COALESCE(reference_type, \'\') <> ?';

    /** The column an order records its currency in, written by the storefront snapshot. */
    private const ORDER_CURRENCY = SellerRevenueCurrency::CURRENCY_COLUMN;

    public function __construct(
        private readonly SellerMarketScope $markets,
        private readonly AccountInTheGrant $account,
        private readonly SellerRevenueCurrency $currencies,
        private readonly SellerMoney $money,
    ) {
    }

    /** What the figures of a window in one currency are written in. {@see forSeller()} does not say it: its answer is the one the seller's app has always read. */
    public function currencyOfTheWindow(int|string $sellerId, ?string $from = null, ?string $to = null): string
    {
        [$start, $end] = $this->window($from, $to);

        return (string) (array_key_first($this->deliveredByCurrency($sellerId, $start, $end)
            + $this->recordedByCurrency($sellerId, $start, $end)['figures']
            + $this->creditedByCurrency($sellerId, $start, $end)) ?? $this->currencies->codeOf(null));
    }

    /**
     * @return array{
     *     from: string, to: string,
     *     delivered: array{lines: int, orders: int, gross: float},
     *     recorded: array{lines: int, commission: float, net: float, source: string},
     *     credited: array{entries: int, amount: float},
     *     gaps: array{lines_without_earning: array, earnings_without_credit: array},
     *     reconciles: bool
     * }
     */
    public function forSeller(int|string $sellerId, ?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->window($from, $to);

        $deliveredByCurrency = $this->deliveredByCurrency($sellerId, $start, $end);
        $recordedByCurrency = $this->recordedByCurrency($sellerId, $start, $end);
        $creditedByCurrency = $this->creditedByCurrency($sellerId, $start, $end);
        $currencies = array_keys($deliveredByCurrency + $recordedByCurrency['figures'] + $creditedByCurrency);
        $currency = (string) ($currencies[0] ?? $this->currencies->codeOf(null));

        $delivered = $this->delivered($sellerId, $start, $end, $currency);
        $recorded = $this->recorded($recordedByCurrency, $currency);
        $credited = $this->credited($sellerId, $start, $end, $currency);

        $linesWithoutEarning = $this->linesWithoutEarning($sellerId, $start, $end, $currency);
        $earningsWithoutCredit = $this->earningsWithoutCredit($sellerId, $start, $end, $currency);

        $window = [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
        ];

        if (count($currencies) > 1) {
            return $window + [
                'delivered' => ['lines' => $delivered['lines'], 'orders' => $delivered['orders'], 'gross' => null],
                'recorded' => ['lines' => $recorded['lines'], 'commission' => null, 'net' => null, 'source' => $recorded['source']],
                'credited' => ['entries' => $credited['entries'], 'amount' => null],
                'gaps' => [
                    'lines_without_earning' => ['count' => $linesWithoutEarning['count'], 'amount' => null, 'sample' => $linesWithoutEarning['sample']],
                    'earnings_without_credit' => ['count' => $earningsWithoutCredit['count'], 'amount' => null, 'sample' => $earningsWithoutCredit['sample']],
                ],
                'delivered_by_currency' => $this->asGroups($deliveredByCurrency),
                'recorded_by_currency' => $this->asGroups($recordedByCurrency['figures']),
                'credited_by_currency' => $this->asGroups($creditedByCurrency),
                'reconciles' => null,
                'totals_refused_because' => SellerMarketTotals::CURRENCIES_DIFFER,
            ];
        }

        return $window + [
            'delivered' => $delivered,
            'recorded' => $recorded,
            'credited' => $credited,
            'gaps' => [
                'lines_without_earning' => $linesWithoutEarning,
                'earnings_without_credit' => $earningsWithoutCredit,
            ],
            // Only true when nothing fell out of either hand-off. Deliberately not "the totals are
            // close enough": a shop can have a matching total and still be missing one line's
            // earning and carrying an extra credit that cancels it out.
            'reconciles' => $linesWithoutEarning['count'] === 0
                && $earningsWithoutCredit['count'] === 0
                && abs($recorded['net'] - $credited['amount']) < $this->money->slackOf($currency),
        ];
    }

    /**
     * What was delivered in each currency the orders of the window were taken in.
     *
     * The three sides are read by currency first, because `reconciles` compares two of them and a comparison needs one currency (K-04.2): a
     * shop selling in Riyadh and Dubai was once told whether a riyal-plus-dirham sales figure matched a riyal-plus-dirham credit figure,
     * which is a verdict about money that is not money. Where the window holds more than one currency the figures and the verdict are
     * withheld, the reason travels in the answer, and each side is given per currency. A shop in one currency, which is every shop today,
     * is answered what it was answered before.
     *
     * @return array<string, array{lines: int, orders: int, gross: float}>
     */
    private function deliveredByCurrency(int|string $sellerId, Carbon $start, Carbon $end): array
    {
        if (!Schema::hasTable('order_details') || !Schema::hasColumn('orders', self::ORDER_CURRENCY)) {
            return [];
        }

        $rows = $this->deliveredLines($sellerId, $start, $end)
            ->groupBy('orders.' . self::ORDER_CURRENCY)
            ->selectRaw('orders.' . self::ORDER_CURRENCY . ' as code, COUNT(*) as line_count, '
                . 'COUNT(DISTINCT order_details.order_id) as orders, '
                . 'COALESCE(SUM(order_details.price * order_details.qty - order_details.discount), 0) as gross')
            ->get();

        $byCurrency = [];

        foreach ($rows as $row) {
            $code = $this->currencies->codeOf($row->code);
            $byCurrency[$code] = [
                'lines' => (int) ($byCurrency[$code]['lines'] ?? 0) + (int) $row->line_count,
                'orders' => (int) ($byCurrency[$code]['orders'] ?? 0) + (int) $row->orders,
                'gross' => $this->money->shown(amount: ($byCurrency[$code]['gross'] ?? 0) + (float) $row->gross, currency: $code),
            ];
        }

        ksort($byCurrency);

        return $byCurrency;
    }

    /**
     * What reached the balance in each currency the ledger recorded it in.
     *
     * @return array<string, array{entries: int, amount: float}>
     */
    private function creditedByCurrency(int|string $sellerId, Carbon $start, Carbon $end): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return [];
        }

        $rows = $this->ledgerLines($sellerId)
            ->whereIn('entry_type', [VendorLedgerEntry::TYPE_ORDER_EARNING, VendorLedgerEntry::TYPE_COMMISSION_CHARGE])
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('currency')
            ->selectRaw(
                'currency as code, COALESCE(SUM(credit - debit), 0) as amount, '
                . 'COALESCE(SUM(CASE WHEN ' . self::IS_AN_EARNING . ' THEN 1 ELSE 0 END), 0) as entries',
                [VendorLedgerEntry::TYPE_ORDER_EARNING, OrderItemCommissionEdit::LEDGER_REFERENCE],
            )
            ->get();

        $byCurrency = [];

        foreach ($rows as $row) {
            $code = $this->currencies->codeOf($row->code);
            $byCurrency[$code] = [
                'entries' => (int) ($byCurrency[$code]['entries'] ?? 0) + (int) $row->entries,
                'amount' => $this->money->shown(amount: ($byCurrency[$code]['amount'] ?? 0) + (float) $row->amount, currency: $code),
            ];
        }

        ksort($byCurrency);

        return $byCurrency;
    }

    /**
     * @param  array<string, array<string, float|int>>  $byCurrency
     * @return list<array<string, mixed>>
     */
    private function asGroups(array $byCurrency): array
    {
        return array_map(
            static fn (string $code, array $figures): array => ['currency_code' => $code] + $figures,
            array_keys($byCurrency),
            array_values($byCurrency),
        );
    }

    /**
     * The delivered lines of this seller, held to the markets the request was granted (K-09).
     *
     * `gross: 111111` was once composed entirely of two markets the token had been refused, because this walked the orders by
     * seller alone while `orders/list` refused them. The bound is the order list's own, asked as a subquery.
     */
    private function deliveredLines(int|string $sellerId, Carbon $start, Carbon $end): QueryBuilder
    {
        return $this->narrowToGrantedOrders(DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->where(['orders.seller_is' => 'seller', 'orders.seller_id' => $sellerId])
            ->where('order_details.delivery_status', 'delivered')
            ->whereBetween('order_details.created_at', [$start, $end]), 'orders.id');
    }

    /** What the ledger holds of this seller, held to the same markets, so that the two sides of the comparison are about the same sales. */
    private function ledgerLines(int|string $sellerId): QueryBuilder
    {
        return $this->account->ofTheLedger(
            lines: DB::table('vendor_ledger_entries')->where(['seller_is' => 'seller', 'seller_id' => $sellerId]),
            sellerId: $sellerId,
        );
    }

    /** Keeps the rows whose order the request was granted, and every row when it is not narrowed. */
    private function narrowToGrantedOrders(QueryBuilder $query, string $column): QueryBuilder
    {
        $granted = $this->markets->grantedOrderIds();

        return $granted === null ? $query : $query->whereIn($column, $granted);
    }

    /** @return array{lines: int, orders: int, gross: float} */
    private function delivered(int|string $sellerId, Carbon $start, Carbon $end, string $currency): array
    {
        if (!Schema::hasTable('order_details')) {
            return ['lines' => 0, 'orders' => 0, 'gross' => 0.0];
        }

        $row = $this->deliveredLines($sellerId, $start, $end)
            ->selectRaw('COUNT(*) as line_count, COUNT(DISTINCT order_details.order_id) as orders, '
                . 'COALESCE(SUM(order_details.price * order_details.qty - order_details.discount), 0) as gross')
            ->first();

        return [
            'lines' => (int) ($row->line_count ?? 0),
            'orders' => (int) ($row->orders ?? 0),
            'gross' => $this->money->shown(amount: $row->gross ?? 0, currency: $currency),
        ];
    }

    /**
     * What was actually recorded as earned, from whichever record exists, in each currency it was recorded in.
     *
     * The per-line commission snapshot is preferred because it names the rule that was applied. The
     * older per-order transaction is the fallback, and the answer says which was used — a figure
     * whose provenance is unstated is a figure nobody can check.
     *
     * @return array{source: string, figures: array<string, array{lines: int, commission: float, net: float}>}
     */
    private function recordedByCurrency(int|string $sellerId, Carbon $start, Carbon $end): array
    {
        $records = [
            SellerOrderBreakdownService::SOURCE_COMMISSION_LEDGER => ['order_item_commissions', 'commission_amount', 'seller_net_amount'],
            SellerOrderBreakdownService::SOURCE_ORDER_TRANSACTION => ['order_transactions', 'admin_commission', 'seller_amount'],
        ];

        foreach ($records as $source => [$table, $commissionColumn, $netColumn]) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $rows = $this->recordedAgainstAnOrder($table, $sellerId, $start, $end)
                ->groupByRaw($this->currencyOfTheOrder())
                ->selectRaw($this->currencyOfTheOrder() . ' as code, COUNT(*) as line_count, '
                    . "COALESCE(SUM({$table}.{$commissionColumn}), 0) as commission, COALESCE(SUM({$table}.{$netColumn}), 0) as net")
                ->get();

            if ($source === SellerOrderBreakdownService::SOURCE_COMMISSION_LEDGER) {
                $rows = $rows->concat($this->whatEditsMovedAcrossTheWindow($sellerId, $start, $end));
            }

            if ($rows->isNotEmpty()) {
                return ['source' => $source, 'figures' => $this->figuresByCurrency($rows)];
            }
        }

        return ['source' => SellerOrderBreakdownService::SOURCE_NOT_RECORDED, 'figures' => []];
    }

    /**
     * What stands between the commission recorded for the lines of the window and what the ledger wrote in it, where an order was edited.
     *
     * The commission of a line says what the line is worth now, and the ledger wrote the sale on one day and its edit on another. A window that holds one of the
     * two days and not the other would find money missing that is not: so an edit is taken off the lines recorded in the window, and added in the window it
     * was made in, where both fall in one window that is nothing.
     *
     * @return Collection<int, object> rows as the recorded lines are, counting no line
     */
    private function whatEditsMovedAcrossTheWindow(int|string $sellerId, Carbon $start, Carbon $end): Collection
    {
        if (!Schema::hasTable('order_item_commission_edits')) {
            return collect();
        }

        $table = 'order_item_commission_edits';
        $edits = fn (): QueryBuilder => $this->narrowToGrantedOrders(DB::table($table)
            ->leftJoin('orders', 'orders.id', '=', $table . '.order_id')
            ->where([$table . '.seller_is' => 'seller', $table . '.seller_id' => $sellerId]), $table . '.order_id')
            ->groupByRaw($this->currencyOfTheOrder());
        $moved = fn (string $sign): string => $this->currencyOfTheOrder() . ' as code, 0 as line_count, '
            . "{$sign}COALESCE(SUM({$table}.commission_after - {$table}.commission_before), 0) as commission, "
            . "{$sign}COALESCE(SUM({$table}.commissionable_after - {$table}.commissionable_before "
            . "- {$table}.commission_after + {$table}.commission_before), 0) as net";

        $madeInTheWindow = $edits()->whereBetween($table . '.created_at', [$start, $end])->selectRaw($moved(''))->get();
        $ofItsLines = $edits()
            ->whereIn($table . '.order_details_id', DB::table('order_item_commissions')->whereBetween('created_at', [$start, $end])->select('order_details_id'))
            ->selectRaw($moved('-'))
            ->get();

        return $madeInTheWindow->concat($ofItsLines);
    }

    /** What was recorded for this seller in the window, each row beside its order, held to the orders the request was granted. */
    private function recordedAgainstAnOrder(string $table, int|string $sellerId, Carbon $start, Carbon $end): QueryBuilder
    {
        return $this->narrowToGrantedOrders(DB::table($table)
            ->leftJoin('orders', 'orders.id', '=', $table . '.order_id')
            ->where([$table . '.seller_is' => 'seller', $table . '.seller_id' => $sellerId])
            ->whereBetween($table . '.created_at', [$start, $end]), $table . '.order_id');
    }

    /**
     * Where the currency of a line, a commission or a transaction is read: on its ORDER, so that the sides of one answer cannot name two for the same
     * sale. An SQL NULL where orders record none, which is read as the store's own money.
     */
    private function currencyOfTheOrder(): string
    {
        return Schema::hasColumn('orders', self::ORDER_CURRENCY) ? 'orders.' . self::ORDER_CURRENCY : 'NULL';
    }

    /**
     * `net` is what the sale left the seller, with nothing taken off it for a refund. `reversed_amount` was subtracted here once, and that column
     * holds the commission the marketplace gave back, not what the seller did: a refunded order was then compared as its net less a commission
     * against a credit that is the whole net, and every seller with one refund was told that their money does not add up.
     *
     * @param  Collection<int, object>  $rows  one per currency as the table spells it: code, line_count, commission, net
     * @return array<string, array{lines: int, commission: float, net: float}>
     */
    private function figuresByCurrency(Collection $rows): array
    {
        return $rows->groupBy(fn (object $row): string => $this->currencies->codeOf($row->code))
            ->map(fn (Collection $ofOneCurrency, string $code): array => [
                'lines' => (int) $ofOneCurrency->sum('line_count'),
                'commission' => $this->money->shown(amount: $ofOneCurrency->sum('commission'), currency: $code),
                'net' => $this->money->shown(amount: $ofOneCurrency->sum('net'), currency: $code),
            ])
            ->sortKeys()
            ->all();
    }

    /**
     * What was recorded, as one figure of the window's one currency.
     *
     * @param  array{source: string, figures: array<string, array{lines: int, commission: float, net: float}>}  $byCurrency
     * @return array{lines: int, commission: float, net: float, source: string}
     */
    private function recorded(array $byCurrency, string $currency): array
    {
        return [
            'lines' => array_sum(array_column($byCurrency['figures'], 'lines')),
            'commission' => $byCurrency['figures'][$currency]['commission'] ?? 0.0,
            'net' => $byCurrency['figures'][$currency]['net'] ?? 0.0,
            'source' => $byCurrency['source'],
        ];
    }

    /** @return array{entries: int, amount: float} */
    private function credited(int|string $sellerId, Carbon $start, Carbon $end, string $currency): array
    {
        if (!Schema::hasTable('vendor_ledger_entries')) {
            return ['entries' => 0, 'amount' => 0.0];
        }

        // Two entries make one earning: the credit is the commissionable amount and the commission
        // is a separate debit booked against the same line. Summing only the credit compares gross
        // against `recorded['net']`, which differs by the whole commission on every order — so no
        // shop could ever reconcile, and the screen showed two totals for the same sales.
        $row = $this->ledgerLines($sellerId)
            ->whereIn('entry_type', [VendorLedgerEntry::TYPE_ORDER_EARNING, VendorLedgerEntry::TYPE_COMMISSION_CHARGE])
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw(
                'COALESCE(SUM(credit - debit), 0) as amount, '
                . 'COALESCE(SUM(CASE WHEN ' . self::IS_AN_EARNING . ' THEN 1 ELSE 0 END), 0) as entries',
                [VendorLedgerEntry::TYPE_ORDER_EARNING, OrderItemCommissionEdit::LEDGER_REFERENCE],
            )
            ->first();

        return [
            // Earnings, not entries: the commission debits are the other half of the same fact.
            'entries' => (int) ($row->entries ?? 0),
            'amount' => $this->money->shown(amount: $row->amount ?? 0, currency: $currency),
        ];
    }

    /**
     * Delivered lines the marketplace has not recorded an earning for.
     *
     * @return array{count: int, amount: float, sample: array<int, array>}
     */
    private function linesWithoutEarning(int|string $sellerId, Carbon $start, Carbon $end, string $currency): array
    {
        if (!Schema::hasTable('order_details') || !Schema::hasTable('order_item_commissions')) {
            return ['count' => 0, 'amount' => 0.0, 'sample' => []];
        }

        $query = $this->narrowToGrantedOrders(DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->leftJoin('order_item_commissions', 'order_item_commissions.order_details_id', '=', 'order_details.id')
            ->where(['orders.seller_is' => 'seller', 'orders.seller_id' => $sellerId])
            ->where('order_details.delivery_status', 'delivered')
            ->whereBetween('order_details.created_at', [$start, $end])
            ->whereNull('order_item_commissions.id'), 'orders.id');

        $totals = (clone $query)
            ->selectRaw('COUNT(*) as line_count, COALESCE(SUM(order_details.price * order_details.qty - order_details.discount), 0) as amount')
            ->first();

        $sample = (clone $query)
            ->orderByDesc('order_details.id')
            ->limit(self::SAMPLE_SIZE)
            ->get([
                'order_details.id as order_detail_id',
                'order_details.order_id',
                'order_details.qty',
                'order_details.price',
                'order_details.created_at',
                DB::raw($this->currencyOfTheOrder() . ' as code'),
            ]);
        $codes = $this->currencies->codesOf($sample->pluck('code'));

        return [
            'count' => (int) ($totals->line_count ?? 0),
            'amount' => $this->money->shown(amount: $totals->amount ?? 0, currency: $currency),
            // Cast rather than passed through: the driver hands back decimals as strings, and a
            // client that has to guess which numbers arrived as text will eventually guess wrong.
            'sample' => $sample->map(fn (object $row): array => [
                'order_detail_id' => (int) $row->order_detail_id,
                'order_id' => (int) $row->order_id,
                'qty' => (int) $row->qty,
                'price' => $this->money->shown(amount: $row->price, currency: $codes[(string) $row->code]),
                'created_at' => $row->created_at,
            ])->all(),
        ];
    }

    /**
     * Earnings recorded for which no credit reached the balance.
     *
     * Matched on the ledger's own reference to the order, which is how the ledger records where an
     * earning came from. An order with a commission snapshot and no ledger entry pointing at it is
     * money the seller has been told they earned and not been given.
     *
     * @return array{count: int, amount: float, sample: array<int, array>}
     */
    private function earningsWithoutCredit(int|string $sellerId, Carbon $start, Carbon $end, string $currency): array
    {
        if (!Schema::hasTable('order_item_commissions') || !Schema::hasTable('vendor_ledger_entries')) {
            return ['count' => 0, 'amount' => 0.0, 'sample' => []];
        }

        // The ledger records one earning per order *line*, keyed on `order_details.id` — see
        // OrderManager, which passes `referenceType: 'order_details'`. Looking for `'order'` and an
        // order id found nothing, so the exclusion below never applied and every correctly credited
        // order was reported to the seller as money they had not been paid. The id spaces differ as
        // well as the type string, so the reference ids are mapped back through `order_details`.
        $creditedLineIds = DB::table('vendor_ledger_entries')
            ->where(['seller_is' => 'seller', 'seller_id' => $sellerId])
            ->where('entry_type', VendorLedgerEntry::TYPE_ORDER_EARNING)
            ->where('reference_type', 'order_details')
            ->pluck('reference_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $creditedOrders = collect();

        if ($creditedLineIds->isNotEmpty() && Schema::hasTable('order_details')) {
            $creditedOrders = DB::table('order_details')
                ->whereIn('id', $creditedLineIds->all())
                ->distinct()
                ->pluck('order_id')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->values();
        }

        $rows = $this->recordedAgainstAnOrder('order_item_commissions', $sellerId, $start, $end)
            ->when($creditedOrders->isNotEmpty(), fn ($q) => $q->whereNotIn('order_item_commissions.order_id', $creditedOrders->all()))
            ->groupBy('order_item_commissions.order_id')
            ->selectRaw('order_item_commissions.order_id, COALESCE(SUM(order_item_commissions.seller_net_amount), 0) as amount, '
                . 'MAX(order_item_commissions.created_at) as recorded_at, MAX(' . $this->currencyOfTheOrder() . ') as code')
            ->orderByDesc('order_item_commissions.order_id')
            ->get();
        $sample = $rows->take(self::SAMPLE_SIZE);
        $codes = $this->currencies->codesOf($sample->pluck('code'));

        return [
            'count' => $rows->count(),
            'amount' => $this->money->shown(amount: $rows->sum('amount'), currency: $currency),
            'sample' => $sample->map(fn (object $row): array => [
                'order_id' => (int) $row->order_id,
                'amount' => $this->money->shown(amount: $row->amount, currency: $codes[(string) $row->code]),
                'recorded_at' => $row->recorded_at,
            ])->all(),
        ];
    }

    /**
     * The window, defaulting to the last thirty days.
     *
     * A malformed date widens the window rather than matching nothing: an unreadable filter that
     * silently returns an empty reconciliation would read as "everything balances".
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function window(?string $from, ?string $to): array
    {
        $start = $this->parse($from) ?? now()->subDays(app(Policy::class)->int('reconciliation_lookback_days'));
        $end = $this->parse($to) ?? now();

        return $start->lessThanOrEqualTo($end)
            ? [$start->startOfDay(), $end->endOfDay()]
            : [$end->startOfDay(), $start->endOfDay()];
    }

    private function parse(?string $value): ?Carbon
    {
        if (!$value) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
