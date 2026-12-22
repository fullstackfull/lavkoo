<?php

namespace App\Services\Admin\Reports;

/**
 * How a report prints a labelled total that covers orders sold in more than one currency: on its summary DOCUMENT, where the question was
 * first met and is described below, and in the cards and the payment panel above the table of its SCREEN, which added the same rows.
 *
 * The screen of this report has already answered this for its own rows: every money cell of
 * `admin-views.transaction.order-list` reads `orderMoney(order: $transaction, ...)`, so a Kuwaiti order's line shows dinars and a
 * Saudi one shows riyals, each in the money it was actually sold in (D1-06). The two summary DOCUMENTS did not follow: they add every
 * row's figure into one scalar per column and the view then prints that scalar as though it were dollars, in whatever currency the
 * panel's default happens to be.
 *
 * So the page contradicts itself. Its table is right and its own totals are a figure in no currency at all -- riyals, dinars and
 * dirhams added together and then multiplied by one more rate. A reader cannot act on it, cannot reconcile it against the table it
 * sits under, and cannot tell by looking that anything is wrong, because the number carries a symbol.
 *
 *   'as_today'             the default: one scalar per column, as the documents have always printed, in the panel's own currency
 *   'a_block_per_currency' the decision: one block of the same labelled totals per currency the period's orders were sold in, each
 *                          block printed in that currency through the same helper the screen's rows use
 *
 * **The refused option is "one number, converted".** It is refusable on arithmetic, not on taste: there is no rate that makes it
 * true. An order's `currency_rate` is 1 by construction -- {@see \App\Services\Storefront\StorefrontCurrency} honours a recorded
 * currency only at that rate, because what any other rate means for a stored amount is itself an open decision -- so the platform
 * holds no rate between two markets' money to convert WITH. A single converted figure would have to invent one. A mixed total is not
 * a smaller truth than six; it is a different and false one.
 *
 * **It ships on the default**, under the owner's rule of 2026-12-20 that new behaviour goes behind a switch shipped off and that
 * Saudi behaviour stays as it is. On a Saudi-only platform there is one currency and therefore one block, so the figures do not move
 * -- but the symbol beside them would, wherever the panel's default currency is not the one its orders were sold in, and that is a
 * change to a Saudi document which this rule reserves to the owner.
 *
 * Reversing it is this one setting: nothing is written, no column is added, no stored figure is touched. The documents go back to a
 * single scalar the moment the value does.
 */
final class HowATotalOverManyCurrenciesIsPrinted
{
    /** Today: every row's figure in one scalar per column, printed in the panel's own currency. */
    public const AS_TODAY = 'as_today';

    /** The decision: the same labelled totals once per currency the period's orders were sold in. */
    public const A_BLOCK_PER_CURRENCY = 'a_block_per_currency';

    /** The reading in force. An unrecognised value is the default, so a typo never reshapes a money document. */
    public function reading(): string
    {
        return config('gcc.reports.how_a_total_over_many_currencies_is_printed') === self::A_BLOCK_PER_CURRENCY
            ? self::A_BLOCK_PER_CURRENCY
            : self::AS_TODAY;
    }

    /** Whether a document prints one block of totals per currency rather than one scalar per column. */
    public function aBlockPerCurrency(): bool
    {
        return $this->reading() === self::A_BLOCK_PER_CURRENCY;
    }
}
