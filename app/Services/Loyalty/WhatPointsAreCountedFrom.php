<?php

namespace App\Services\Loyalty;

use App\Services\Money\TheStoresExchangeRate;
use App\Utils\Convert;
use Illuminate\Support\Facades\Log;

/**
 * The order's money, in the unit points are counted from -- or NOTHING, where the store holds no factor to convert at.
 *
 * ## The question this answers, and why it was open
 *
 * `Convert::default()` turns an order's money into the base unit a point is counted from, and under the multi-currency model it needs
 * the same two rows of `currencies` every other conversion needs: the currency the operator chose as the default, and the `USD` row.
 * {@see TheStoresExchangeRate} is this platform's one reader of whether those two rows yield an honest factor, and the eight writers of
 * a seller's typed money each ask it and refuse in their own surface's words. The loyalty credit did not ask, and `Convert::default`'s
 * own docblock said so in as many words: where the refusal belonged -- refusing an order-status change for want of a rate, or crediting
 * nothing and recording it -- was left as a decision to make and state rather than to guess.
 *
 * ## FIVE channels credit points on a delivery, and they convert through TWO different helpers
 *
 * Measured while this was being settled, not known before: the three seller-API sites convert with `Convert::default()`, which rounds
 * to two decimals, and the admin and vendor panels convert with `usdToDefaultCurrency()`, which multiplies by `defaultCurrencyRate()`
 * and FLOORS at the default currency's own decimals. That difference is NOT this decision's to settle -- it is the two-decimal clause
 * of `d:146` and financial decision 1 -- so each channel keeps its own arithmetic here, through its own method below. What all five now
 * share is the QUESTION, which none of them asked.
 *
 * The panels' own fallbacks are different again, and worse in one way: `defaultCurrencyRate()` answers 1.0 where the USD rate is zero
 * and `?? 1` where the default row is absent, so the panels never threw -- they credited at a factor the store does not hold, quietly,
 * in all four stores. And `exchangeRate(USD)` looks the row up with the LOWERCASE `const USD = 'usd'` while every other read of it uses
 * `'USD'`, so on a case-sensitive collation (SQLite) the panels find no USD row where MySQL finds one: the same store credits 37 points
 * on one engine and 10 on the other. Nothing here changes either arithmetic; the question is what is added.
 *
 * ## What it did instead, measured and not assumed
 *
 * Driven through `Convert::default(100)` in the four stores `TheStoresExchangeRate` reads as unusable, on 2026-12-21:
 *
 * | the store | what `Convert::default(100)` answered |
 * |---|---|
 * | no `system_default_currency` setting at all | **ErrorException**, "Trying to access array offset on null" |
 * | the setting names a currency row that is not there | **ErrorException**, the same |
 * | no `USD` row | **375.0** -- the default rate applied as though USD stood at 1, silently |
 * | the `USD` row holds a rate of 0 | **DivisionByZeroError**, "Division by zero" |
 *
 * So three of the four were a 500 and the fourth was a figure 3.75 times the one meant. And the 500 arrives LATE: at all three
 * delivery sites the order's status, its stock movement, `payment_status = 'paid'`, the shop's settlement and the courier's credit are
 * all written BEFORE the credit is attempted, so the throw leaves a delivered and settled order whose status history was never written
 * and whose referral bonus never ran, and whose retry the delivery claim then refuses as already delivered.
 *
 * ## The answer, and the one that was refused
 *
 * **The points question is set aside and recorded; the order's own business goes ahead.** A parcel that has arrived is recorded as
 * delivered, the courier is paid and the shop is settled, and the one thing that could not be worked out -- how much money the points
 * are counted from -- is written to the log naming the order, so it can be credited by hand or by a later pass.
 *
 * **REFUSED: refusing the status change for want of a rate.** It is what the eight typed-money writers do, and here it is the wrong
 * shape twice over. It cannot be done where the conversion is -- the books have already moved by then -- so it would have to be a gate
 * above the save, which means a delivery that physically happened cannot be recorded because a row of `currencies` is missing. Stock,
 * settlement, the courier's charge and the buyer's parcel all wait on a loyalty rate. Crediting nothing costs a customer points that a
 * log line names; refusing costs the platform its fulfilment record, and nothing names that.
 *
 * **ALSO REFUSED: crediting at a rate of 1**, which is the shape `Convert::usd()`'s `?? 1` has and the shape the third store above
 * already falls into. It writes a wrong figure into a balance in silence, which is the one outcome no log can repair, because nothing
 * downstream can tell a credit of 375 from a credit of 375.
 *
 * ## What changes, and what cannot
 *
 * Nothing changes for any store that holds a usable rate, which is every store that can convert at all: `isUsable()` answers true for
 * the whole single-currency model without reading a row, and true for a multi-currency store whose two rows are there. The Saudi
 * platform is untouched and a test says so. The new branch is reachable only in the four stores above, where today's answer is a crash
 * or a wrong figure, so it ships dormant by construction and carries no switch -- the same shape, and for the same reason, as the eight
 * writers of {@see \Tests\Feature\Money\TheConvertUsdWritersAskWhetherTheStoreHoldsARateTest}, which were given a refusal and not a
 * setting.
 *
 * ## How it is reversed
 *
 * Delete this class and put `Convert::default($order->order_amount - $order->shipping_cost)` back at the three delivery sites and
 * `Convert::default($subtotal)` back in `CustomerManager::countLoyaltyPointForAmount()`. That restores the four answers in the table
 * above exactly, crash for crash. Nothing else reads this, and no stored figure differs in a store that can convert, so there is no
 * data to migrate either way.
 */
final class WhatPointsAreCountedFrom
{
    /**
     * The money an order's points are counted from AS THE THREE SELLER-API SITES CONVERT IT, or null where the store holds no factor.
     *
     * @param  string  $surface the caller, for the log line: it is the only thing that says WHICH order path went uncredited
     */
    public static function theOrdersMoney(int|string|null $orderId, float|int|string|null $beforeConversion, string $surface): ?float
    {
        return self::theStoreCanConvert(orderId: $orderId, beforeConversion: $beforeConversion, surface: $surface)
            ? (float) Convert::default($beforeConversion)
            : null;
    }

    /**
     * The same figure AS THE ADMIN AND VENDOR PANELS CONVERT IT -- `usdToDefaultCurrency()`, which floors at the default currency's own
     * decimals rather than rounding to two -- or null where the store holds no factor.
     *
     * Two methods and not one because the two conversions genuinely differ and this class is the place that says so. Collapsing them
     * would change what a panel credits in every store that converts perfectly well, which is a money rule and not this decision.
     */
    public static function theOrdersMoneyAsAPanelConvertsIt(int|string|null $orderId, float|int|string|null $beforeConversion, string $surface): ?float
    {
        return self::theStoreCanConvert(orderId: $orderId, beforeConversion: $beforeConversion, surface: $surface)
            ? (float) usdToDefaultCurrency(amount: $beforeConversion)
            : null;
    }

    /**
     * The same money with nothing rounded on the way, which is what {@see LoyaltyEarning::pointsOfTheOrder()} counts from: the points are cut
     * to whole ones once, at the end, and not the money before them.
     */
    public static function theOrdersExactMoney(int|string|null $orderId, float|int|string|null $beforeConversion, string $surface): ?float
    {
        return self::theStoreCanConvert(orderId: $orderId, beforeConversion: $beforeConversion, surface: $surface)
            ? (float) $beforeConversion * TheStoresExchangeRate::ofOneStoredUnit()
            : null;
    }

    /** The question itself, asked once and recorded once. */
    private static function theStoreCanConvert(int|string|null $orderId, float|int|string|null $beforeConversion, string $surface): bool
    {
        if (TheStoresExchangeRate::isUsable()) {
            return true;
        }

        Log::warning('loyalty.the_store_holds_no_rate_to_count_points_from', [
            'order' => (string) $orderId,
            'amount_before_conversion' => (string) $beforeConversion,
            'surface' => $surface,
        ]);

        return false;
    }
}
