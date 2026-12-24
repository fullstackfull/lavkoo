<?php

namespace App\Services\Storefront;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which market a row written before the storefront columns belongs to, as far as the row itself says, for a batch of rows at a time.
 *
 * The backfill's answer for a row that says nothing is the default storefront. Two kinds of row do say something, and neither may be given
 * that answer:
 *
 *  - an order a MARKETPLACE sold belongs to the market its channel account sells in, which need not be the default one. Where that cannot be
 *    told -- the account names no market of this platform, or is not there -- the order is left as it is and counted, because a wrong market on
 *    a sale is worse than none;
 *  - a PAYMENT belongs to the market it recorded, else to the market of the order it paid for.
 *
 * A row is answered with a market, or with the reason it is left alone; a row that is in neither list says nothing at all.
 */
final class MarketOfAHistoricalRow
{
    public const MARKETPLACE_OF_NO_KNOWN_MARKET = 'a marketplace order whose account names no market of this platform';

    public const UNREADABLE_MARKET = 'a payment that records a market nobody can read';

    public const ORDERS_OF_TWO_MARKETS = 'a payment of orders of two markets';

    public const ORDER_OF_NO_KNOWN_MARKET = 'a payment of an order whose own market is not known';

    private const COLUMN = 'storefront_country';

    /** What is read of each table; a column an installation does not have is simply not asked for. */
    private const READS = [
        'orders' => ['payment_method', 'transaction_ref'],
        'payment_requests' => ['additional_data', 'transaction_id'],
    ];

    public function __construct(private readonly ChannelAccountCountry $accountMarkets)
    {
    }

    /**
     * @param list<int|string> $keys rows of the table that name no market
     *
     * @return array{markets: array<int|string, string>, left: array<int|string, string>} the market of each row that says one, and the reason
     *     for each row that must be left alone
     */
    public function of(string $table, array $keys, string $default): array
    {
        return match ($table) {
            'orders' => $this->ofOrders(orders: $this->rows(table: 'orders', keys: $keys)),
            'payment_requests' => $this->ofPayments(payments: $this->rows(table: 'payment_requests', keys: $keys), default: $default),
            default => ['markets' => [], 'left' => []],
        };
    }

    /** @return Collection<int, object> */
    private function rows(string $table, array $keys): Collection
    {
        $columns = array_values(array_filter(self::READS[$table], static fn (string $column): bool => Schema::hasColumn($table, $column)));

        return DB::table($table)->whereIn('id', $keys)->orderBy('id')->get(['id', ...$columns]);
    }

    /**
     * @param Collection<int, object> $orders
     *
     * @return array{markets: array<int|string, string>, left: array<int|string, string>}
     */
    private function ofOrders(Collection $orders): array
    {
        $answer = ['markets' => [], 'left' => []];
        $accountsOfEach = $this->accountsOf(orders: $orders);
        $marketOf = $this->marketsOfAccounts(accounts: array_values(array_unique(array_merge(...array_values($accountsOfEach), ...[[]]))));

        foreach ($accountsOfEach as $order => $accounts) {
            $markets = array_unique(array_map(static fn (int $account): string => $marketOf[$account] ?? '', $accounts));
            $market = count($markets) === 1 ? (string) reset($markets) : '';

            $market === ''
                ? $answer['left'][$order] = self::MARKETPLACE_OF_NO_KNOWN_MARKET
                : $answer['markets'][$order] = $market;
        }

        return $answer;
    }

    /**
     * The channel accounts behind each order a marketplace sold. By the order the channel's own record names; and by the external number an
     * order keeps, for one whose record has since been emptied with the buyer's details.
     *
     * @param Collection<int, object> $orders
     *
     * @return array<int|string, list<int>> an order nobody's channel sold is not in the list; one sold by an unknown account has none
     */
    private function accountsOf(Collection $orders): array
    {
        $method = (string) config('sales_channels.dispatch.payment_method', 'marketplace_prepaid');
        $accounts = [];

        if (Schema::hasTable('external_order_mappings')) {
            $mappings = DB::table('external_order_mappings')->whereIn('order_id', $orders->pluck('id'))->get(['order_id', 'account_id']);

            foreach ($mappings as $mapping) {
                $accounts[$mapping->order_id] = [(int) $mapping->account_id];
            }
        }

        $unmapped = $orders->filter(static fn (object $order): bool => ($order->payment_method ?? null) === $method && !isset($accounts[$order->id]));
        $byReference = $this->accountsByExternalNumber(references: $unmapped->pluck('transaction_ref')->filter()->unique()->values()->all());

        foreach ($unmapped as $order) {
            $accounts[$order->id] = $byReference[(string) $order->transaction_ref] ?? [];
        }

        return $accounts;
    }

    /**
     * @param list<string> $references
     *
     * @return array<string, list<int>>
     */
    private function accountsByExternalNumber(array $references): array
    {
        if ($references === [] || !Schema::hasTable('external_order_mappings')) {
            return [];
        }

        return DB::table('external_order_mappings')
            ->whereIn('external_order_id', $references)
            ->get(['external_order_id', 'account_id'])
            ->groupBy('external_order_id')
            ->map(static fn (Collection $rows): array => array_values(array_unique(array_map('intval', $rows->pluck('account_id')->all()))))
            ->all();
    }

    /**
     * The market each account sells in, from the one place that answers it; '' where this platform cannot tell, and no entry for an account
     * that is not there.
     *
     * @param list<int> $accounts
     *
     * @return array<int, string>
     */
    private function marketsOfAccounts(array $accounts): array
    {
        if ($accounts === [] || !Schema::hasTable('sales_channel_accounts')) {
            return [];
        }

        return SalesChannelAccount::query()->withoutGlobalScopes()->whereKey($accounts)->get()->keyBy('id')
            ->map(fn (SalesChannelAccount $account): string => $this->accountMarkets->columnValueFor(account: $account))
            ->all();
    }

    /**
     * @param Collection<int, object> $payments
     *
     * @return array{markets: array<int|string, string>, left: array<int|string, string>}
     */
    private function ofPayments(Collection $payments, string $default): array
    {
        $answer = ['markets' => [], 'left' => []];
        $silent = collect();

        foreach ($payments as $payment) {
            $named = MarketOfAPayment::namedIn($payment->additional_data ?? null);

            if ($named !== null) {
                $answer['markets'][$payment->id] = $named;
            } elseif (MarketOfAPayment::saysSomethingIn($payment->additional_data ?? null)) {
                $answer['left'][$payment->id] = self::UNREADABLE_MARKET;
            } else {
                $silent->push($payment);
            }
        }

        foreach ($this->marketsOfTheOrdersOf(payments: $silent, default: $default) as $payment => $markets) {
            match (true) {
                count($markets) > 1 => $answer['left'][$payment] = self::ORDERS_OF_TWO_MARKETS,
                $markets[0] === '' => $answer['left'][$payment] = self::ORDER_OF_NO_KNOWN_MARKET,
                default => $answer['markets'][$payment] = $markets[0],
            };
        }

        return $answer;
    }

    /**
     * The markets of the orders each payment paid for: the ones that keep its reference, and the one it was started for when an edited order
     * still owed something. An order that names no market yet is asked the question the backfill would ask of it, so a plan says what a run does.
     *
     * @param Collection<int, object> $payments
     *
     * @return array<int|string, list<string>> '' where an order's own market is not known; a payment of no order is not in the list
     */
    private function marketsOfTheOrdersOf(Collection $payments, string $default): array
    {
        if ($payments->isEmpty() || !Schema::hasTable('orders') || !Schema::hasColumn('orders', self::COLUMN)) {
            return [];
        }

        $started = $payments->keyBy('id')->map(static fn (object $payment): ?int => MarketOfAPayment::orderNamedIn($payment->additional_data ?? null));
        $references = $payments->pluck('transaction_id')->filter()->unique()->values()->all();
        $readable = array_values(array_filter(self::READS['orders'], static fn (string $column): bool => Schema::hasColumn('orders', $column)));
        $byReference = in_array('transaction_ref', $readable, true) && $references !== [];

        $orders = DB::table('orders')
            ->whereIn('id', $started->filter()->unique()->values()->all())
            ->when($byReference, static fn ($query) => $query->orWhereIn('transaction_ref', $references))
            ->get(['id', self::COLUMN, ...$readable]);

        $markets = $this->marketsOf(orders: $orders, default: $default);
        $paidUnder = $orders->groupBy(static fn (object $order): string => (string) ($order->transaction_ref ?? ''))->forget('');
        $answer = [];

        foreach ($payments as $payment) {
            $paid = $paidUnder->get((string) ($payment->transaction_id ?? ''), collect())->pluck('id')->push($started[$payment->id])->filter();
            $marketsPaid = $paid->map(static fn (int|string $order): ?string => $markets[$order] ?? null)->whereNotNull()->unique()->values()->all();

            if ($marketsPaid !== []) {
                $answer[$payment->id] = $marketsPaid;
            }
        }

        return $answer;
    }

    /**
     * @param Collection<int, object> $orders
     *
     * @return array<int|string, string>
     */
    private function marketsOf(Collection $orders, string $default): array
    {
        [$named, $silent] = $orders->partition(static fn (object $order): bool => ($order->{self::COLUMN} ?? '') !== '');
        $said = $this->ofOrders(orders: $silent->values());

        return $named->mapWithKeys(static fn (object $order): array => [$order->id => strtoupper((string) $order->{self::COLUMN})])->all()
            + array_map(static fn (): string => '', $said['left'])
            + $said['markets']
            + $silent->mapWithKeys(static fn (object $order): array => [$order->id => $default])->all();
    }
}
