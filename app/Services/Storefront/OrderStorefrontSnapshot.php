<?php

namespace App\Services\Storefront;

use App\Models\Currency;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * What an order was sold in (GCC-05): the storefront whose products it holds, the currency its amounts are in, and the rate that turns a stored
 * amount into that currency. It is read from the lines the order was saved with, not from the request, so every path that creates an order (the
 * web and API checkout, both POS screens, the seller app's POS) records the same thing, and an order saved by a queue or a console command
 * would too. An amount of a storefront with its own currency is stored as it is, so the rate is one.
 *
 * Nothing is recorded while storefront currencies are off or before the orders migration has run, an order whose lines belong to more than one
 * country gets no storefront, and a record is written once: a later change of the settings never rewrites what an order was sold in. An order
 * with no record is read as an order of the default storefront in the platform's own currency settings, as every order was before.
 *
 * The order's record is then copied onto the money rows that belong to it (D1-06, d:144) by {@see stampMoneyRows()}, so a line, its tax, a
 * payment transaction, an expense of its settlement or a refund carries the currency of its own amount and no reader has to ask the settings a
 * second time.
 */
#[Singleton]
final class OrderStorefrontSnapshot
{
    public const COLUMN = 'storefront_country';

    private const CURRENCY = 'currency_code';

    private const RATE = 'currency_rate';

    /** The tables whose rows hold an amount of one order, and so are counted in that order's own currency. */
    public const MONEY_ROW_TABLES = [
        'order_details',
        'order_transactions',
        'refund_requests',
        'refund_transactions',
        'transactions',
        'order_taxes',
        'order_details_rewards',
        'order_edit_histories',
    ];

    /** What a sale has written by the time its order can say what it was sold in: its lines, the tax of each and each one's share of a coupon. */
    private const TABLES_A_SALE_WRITES = ['order_details', 'order_taxes', 'order_details_rewards'];

    /** The rows that hold money, in a table where not all of them do: a reward is a share of a coupon or a number of points, and points have no currency. */
    private const ROWS_THAT_HOLD_MONEY = ['order_details_rewards' => ['reward_type' => 'coupon']];

    /** How long a "no" is remembered, so a worker started before the migration notices it without a restart. A "yes" lasts for the process. */
    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array<string, array{value: bool, at: int}> */
    private array $columnAnswers = [];

    public function __construct(
        private readonly StorefrontCurrency $storefrontCurrency,
        private readonly OrderLegalEntitySnapshot $legalEntitySnapshot,
    ) {
    }

    public function record(int|string $orderId): void
    {
        $recordsCurrency = $this->storefrontCurrency->isEnabled() && $this->columnReady();

        if ((!$recordsCurrency && !$this->legalEntitySnapshot->recordsOrders()) || !StorefrontCatalog::tracksProductCountry()) {
            return;
        }

        // countryOfLines, not countryOfMoney: this guard is the integration side's and asks the lines' own country.
        // countryOfMoney is this branch's separate public reader and keeps its own callers.
        $country = $this->countryOfLines(orderId: $orderId);

        if ($country === null) {
            return;
        }

        if ($recordsCurrency) {
            $this->recordCurrency(orderId: $orderId, country: $country);
        }

        $this->legalEntitySnapshot->record(orderId: $orderId, country: $country);
    }

    /**
     * The code an order of this country records for its amounts when it is placed now, or null when it records none.
     *
     * For a writer that has to state an amount of the order before the order carries its record: a line is frozen for its carrier while the
     * order is still being written, and an item is priced for a shop before anybody has ordered it.
     */
    public function currencyToBeRecorded(string $country): ?string
    {
        return $this->storefrontCurrency->isEnabled() && $this->columnReady() ? $this->currencyOf($country)?->code : null;
    }

    private function currencyOf(string $country): ?Currency
    {
        $requestCountry = StorefrontCatalog::storefront();

        return $requestCountry === null || $requestCountry === $country ? $this->storefrontCurrency->currencyOfSales($country) : null;
    }

    private function recordCurrency(int|string $orderId, string $country): void
    {
        $currency = $this->currencyOf($country);

        DB::table('orders')->where('id', $orderId)->whereNull(self::COLUMN)->update([
            self::COLUMN => $country,
            self::CURRENCY => $currency?->code,
            self::RATE => $currency === null ? null : 1,
        ]);
    }

    /**
     * Writes the order's own currency onto the money rows it has in one table, so a line, a payment transaction or a refund says what its amount
     * is counted in without anything having to ask the settings again.
     *
     * The order's SAVED record is the only source. Not the request, which belongs to whoever is looking and is gone by the time a refund is
     * approved; not the settings, which may have been changed since; not the session, which a queue worker and a console command do not have.
     * An order placed before the snapshot columns, an order of the default storefront on a platform that converts from a base currency, and an
     * order written by a path that records no storefront all carry no currency, so nothing is written for them and every such row stays exactly
     * as it was. Nothing is written before the migration has run either.
     *
     * It must be called AFTER {@see record()} has stamped the order: the lines of an order are saved before the order can be read for the one
     * country they belong to, so a line asked at the moment it is inserted would find the order still empty and record nothing. Only rows that
     * carry no currency yet are written, so calling it twice, or again after a retried transaction, records the same thing once.
     *
     * @return int how many rows were given their currency
     */
    public function stampMoneyRows(string $table, int|string $orderId): int
    {
        if (!in_array($table, self::MONEY_ROW_TABLES, true)) {
            throw new InvalidArgumentException($table . ' does not hold the money rows of an order.');
        }

        return $this->stamp(tables: [$table], orderId: $orderId);
    }

    /**
     * {@see stampMoneyRows()} for every row a sale, or an edit of one, has just written: its lines, the tax of each and each one's share of a
     * coupon. They are all saved before their order can be read for the one country it was sold in, so they take its currency together.
     */
    public function stampTheRowsOfASale(int|string $orderId): void
    {
        $this->stamp(tables: self::TABLES_A_SALE_WRITES, orderId: $orderId);
    }

    /** The rows of one of these tables that hold money, whichever order they belong to. */
    public static function moneyRowsIn(string $table): Builder
    {
        return DB::table($table)->where(self::ROWS_THAT_HOLD_MONEY[$table] ?? []);
    }

    /** @param list<string> $tables */
    private function stamp(array $tables, int|string $orderId): int
    {
        // Both columns, not just the one that is read back: SQLite appends them in two statements, so a
        // migration that stopped between them would leave a table this could write a code to and not a
        // rate, and a throw here would roll back the checkout that is placing the order.
        $tables = array_filter(
            $tables,
            fn (string $table): bool => $this->columnExists(table: $table, column: self::CURRENCY) && $this->columnExists(table: $table, column: self::RATE),
        );

        if ($tables === []) {
            return 0;
        }

        $order = DB::table('orders')->where('id', $orderId)->first([self::CURRENCY, self::RATE]);
        $code = $order === null ? null : $order->{self::CURRENCY};

        if (!is_string($code) || trim($code) === '') {
            return 0;
        }

        $stamped = 0;

        foreach ($tables as $table) {
            $stamped += DB::table($table)->where(self::ROWS_THAT_HOLD_MONEY[$table] ?? [])->where('order_id', $orderId)->whereNull(self::CURRENCY)->update([
                self::CURRENCY => $code,
                self::RATE => $order->{self::RATE},
            ]);
        }

        return $stamped;
    }

    /**
     * The currency the order's own record says its amounts are counted in, or null when it has none.
     *
     * For a writer whose money row this class does NOT stamp, because the row's currency column is its own shape rather than the
     * `currency_code`/`currency_rate` pair {@see stampMoneyRows} writes: `order_item_commissions.currency` is one column and no rate, and it is
     * written EAGERLY at placement rather than left null to be filled in, so the generic stamper could never reach it. Such a writer asks this
     * and falls back to whatever it recorded before, which is what keeps a single-currency platform exactly as it was.
     *
     * It is the order's SAVED record and not the lines, so it must be called after {@see record()}: an order written by a path that records no
     * storefront, an order of the default storefront on a platform that converts from a base currency, and an order placed before the columns
     * existed all answer null, as they must.
     */
    public function currencyOfRecord(int|string $orderId): ?string
    {
        if (!$this->columnExists(table: 'orders', column: self::CURRENCY)) {
            return null;
        }

        $code = DB::table('orders')->where('id', $orderId)->value(self::CURRENCY);

        return is_string($code) && trim($code) !== '' ? $code : null;
    }

    /**
     * The storefront whose money an order's amounts are counted in, as {@see record()} reads it: the one country the products of its lines
     * belong to, or null when there is none, more than one, or nothing is recorded on this platform at all.
     *
     * A writer that saves an amount of its own alongside the lines — a till saving what was paid and what the coupon took off — asks this so it
     * can store that amount in the same unit as the lines it has just written, which is the unit the order's record then says they are all in.
     */
    public function countryOfMoney(int|string $orderId): ?string
    {
        if (!$this->storefrontCurrency->isEnabled() || !StorefrontCatalog::tracksProductCountry()) {
            return null;
        }

        return $this->countryOfLines(orderId: $orderId);
    }

    /**
     * The country of an order that carries no record: the one its lines belong to. An order whose products are gone says nothing by its lines, and
     * is the default storefront's only when it is older than the first order that has a record: there was no other to buy in. An order of two
     * countries, or a later one nothing speaks for, is nobody's to guess and answers null.
     */
    public function countryOfAnOrderWithNoRecord(int|string $orderId): ?string
    {
        $countries = $this->countriesOfLines(orderId: $orderId);

        if ($countries !== []) {
            return count($countries) === 1 ? $countries[0] : null;
        }

        $isOlderThanTheRecord = !$this->columnReady()
            || !DB::table('orders')->where('id', '<=', $orderId)->whereNotNull(self::COLUMN)->exists();

        return $isOlderThanTheRecord ? StorefrontResolver::fromConfig()->defaultCountry() : null;
    }

    /** The one country the products of the order's lines belong to, or null when there is none or more than one. */
    private function countryOfLines(int|string $orderId): ?string
    {
        $countries = $this->countriesOfLines(orderId: $orderId);

        return count($countries) === 1 ? $countries[0] : null;
    }

    /** @return list<string> */
    private function countriesOfLines(int|string $orderId): array
    {
        return DB::table('order_details')
            ->join('products', 'products.id', '=', 'order_details.product_id')
            ->where('order_details.order_id', $orderId)
            ->distinct()
            ->pluck('products.' . StorefrontCatalog::COLUMN)
            ->map(static fn (mixed $country): string => strtoupper((string) $country))
            ->values()
            ->all();
    }

    /** Whether the orders migration has run, that is whether an order can hold a record at all. The question the rest of the application asks. */
    public function columnReady(): bool
    {
        return $this->columnExists(table: 'orders', column: self::COLUMN);
    }

    /**
     * Whether one column of one table is there. Named apart from columnReady() because both are needed and PHP has only one
     * name per method: the no-argument one above is the question the rest of the application asks, this is the one this class
     * asks of each column it writes.
     */
    private function columnExists(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        $answer = $this->columnAnswers[$key] ?? null;

        if ($answer !== null && ($answer['value'] || time() - $answer['at'] < self::NEGATIVE_ANSWER_SECONDS)) {
            return $answer['value'];
        }

        $ready = Schema::hasTable($table) && Schema::hasColumn($table, $column);
        $this->columnAnswers[$key] = ['value' => $ready, 'at' => time()];

        return $ready;
    }
}
