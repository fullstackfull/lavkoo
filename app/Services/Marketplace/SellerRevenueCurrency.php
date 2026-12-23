<?php

namespace App\Services\Marketplace;

use Illuminate\Support\Facades\Schema;

/**
 * Which currency a seller's revenue figure is in, and whether it may be one number at all (E-18).
 *
 * The owner's instruction is one sentence: do not add riyals, dirhams and dinars into one Revenue value with no currency named. Four
 * seller-facing figures still did -- the vendor dashboard's revenue card, Seller Home's sales and average-order KPIs, its trend line and
 * top-products list, and the daily briefing's revenue -- each a single `SUM(...)` over every order of a window whatever currency the order
 * was taken in, printed under the store's own currency. {@see SellerMarketTotals} is the rule those figures were missing; this is the one
 * place that decides whether it applies, so the four readers cannot drift apart on the answer.
 *
 * **The currency lives on the ORDER, not on the line.** `orders.currency_code` is what the storefront snapshot writes (GCC-05), which is
 * also where {@see \App\Services\Reports\SellerReportService} and {@see SellerReconciliationService} read it, so a line and the order it
 * belongs to can never be counted in two different currencies by two readers of the same rows.
 *
 * **An order that names no currency is the store's own money**, exactly as the ledger reads an entry that names none: the orders of before
 * the snapshot do not become a currency of their own, and so cannot by themselves withhold a figure that was always right.
 *
 * It converts nothing. There is no exchange rate here, because turning two currencies into one figure is a financial decision the owner has
 * not made (docs/gcc/OPEN-FINANCIAL-DECISIONS.md).
 */
final class SellerRevenueCurrency
{
    /** The column an order records its currency in, written by the storefront snapshot. */
    public const CURRENCY_COLUMN = 'currency_code';

    public function __construct(
        private readonly SellerMarketTotals $totals,
        private readonly VendorLedger $ledger,
        private readonly SellerMarketScope $markets,
    ) {
    }

    /**
     * Whether the figures say which currency they are in.
     *
     * The configuration is read BEFORE the schema, so that with the switch off this asks the database nothing at all and the four readers
     * issue exactly the statements they issued before: SellerRevenueDormancyPinTest measures that, statement by statement. It is inert on an
     * installation whose orders cannot record a currency, because then there is one currency by definition.
     *
     * A request held to some markets is told whatever the setting says: a shop that names its markets sells in more than one currency.
     */
    public function isEnabled(): bool
    {
        return ((bool) config('gcc.seller.revenue_by_currency', false) || $this->markets->boundGrant() !== null) && Schema::hasColumn('orders', self::CURRENCY_COLUMN);
    }

    /** The currency a row names, or the store's own when it names none. */
    public function codeOf(mixed $named): string
    {
        $code = is_string($named) ? trim($named) : '';

        return $code !== '' ? $code : (string) $this->ledger->baseCurrency();
    }

    /**
     * The same for many rows at once, by what each of them names, so that the store's own currency is asked for once and not once per row.
     *
     * @param  iterable<mixed>  $named
     * @return array<string, string>  what a row names, an empty string for nothing => the currency it is in
     */
    public function codesOf(iterable $named): array
    {
        $codes = [];

        foreach ($named as $label) {
            $codes[(string) $label] ??= $this->codeOf($label);
        }

        return $codes;
    }

    /**
     * One money figure per currency, the combined figure when and only when there is one currency, and the reason there is none otherwise.
     *
     * A window with no sales is the store's own money and nothing in it, not a window with no currency: every surface printed a zero there
     * before and goes on printing one, with the store's code beside it.
     *
     * @param  array<string, float>  $byCurrency  currency code => revenue
     * @return array{revenue: float|null, currency_code: string|null, revenue_by_currency: list<array<string, mixed>>, revenue_refused_because: string|null}
     */
    public function revenue(array $byCurrency): array
    {
        $byCurrency = $byCurrency === [] ? [$this->codeOf(null) => 0.0] : $byCurrency;
        $money = $this->totals->money(array_map(static fn (float $revenue): array => ['revenue' => $revenue], $byCurrency));

        return [
            'revenue' => $money['refused_because'] === null ? (float) $money['combined']['revenue'] : null,
            'currency_code' => $money['refused_because'] === null ? (string) array_key_first($byCurrency) : null,
            'revenue_by_currency' => $money['by_currency'],
            'revenue_refused_because' => $money['refused_because'],
        ];
    }
}
