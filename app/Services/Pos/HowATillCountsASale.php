<?php

namespace App\Services\Pos;

use App\Services\Customer\WalletOrderDebit;
use App\Utils\OrderManager;

/**
 * What one cart costs at a till, when the tills and the checkout give it three figures (e:257, e:395, half of D18).
 *
 * | one cart | the two panel tills | the seller app's till | the checkout's wallet debit |
 * |---|---|---|---|
 * | comes to 272.849, no rate | 272.84 | 272.849 | **272.85** |
 * | a stored 10.01, a default currency at 3.75 | 10.008 | 10.01 | **10.01** |
 *
 * The panels floor ({@see PosSaleTotal}), and at a rate they floor in the shop's own money and divide the result back into the unit an order
 * is stored in, so a sale that costs a whole number of cents is charged one that is not. The seller app's till does not round. The checkout
 * rounds the stored amount half up, once ({@see WalletOrderDebit}). A customer therefore paid one of three amounts for one cart, by the
 * counter they stood at.
 *
 * **The tills follow the checkout and not the checkout the tills**: it is the only one of the three whose figure is a whole number of the
 * smallest coin in the unit the books are kept in, and it is what a customer who buys the same goods online is charged. Taking the floor as
 * the one rule would give the shop up to a cent less on every sale and still leave a stored 10.01 charged as 10.008.
 *
 *   'as_each_till_does_today'  the default: the table above, to the digit and to the query
 *   'as_the_checkout_does'     one figure for one cart at all three tills, the checkout's ({@see SaleCountedAsTheCheckout}); the order's
 *                              tax, its lines' and its tax rows' are whole minor units that add up to one another, and the papers of a
 *                              counter sale print the order's own amount as their total ({@see OrderManager::getOrderTotalPriceSummary()})
 *
 * It ships on the default because it moves what a Saudi till charges by up to a cent a sale. An unrecognised value is read as the default.
 */
final class HowATillCountsASale
{
    public const SETTING = 'gcc.pos.how_a_till_counts_a_sale';

    public const AS_EACH_TILL_DOES_TODAY = 'as_each_till_does_today';

    public const AS_THE_CHECKOUT_DOES = 'as_the_checkout_does';

    /** @var list<string> */
    private const READINGS = [self::AS_EACH_TILL_DOES_TODAY, self::AS_THE_CHECKOUT_DOES];

    public static function reading(): string
    {
        $chosen = (string) config(self::SETTING, self::AS_EACH_TILL_DOES_TODAY);

        return in_array($chosen, self::READINGS, true) ? $chosen : self::AS_EACH_TILL_DOES_TODAY;
    }

    public static function followsTheCheckout(): bool
    {
        return self::reading() === self::AS_THE_CHECKOUT_DOES;
    }

    /**
     * What a wallet was debited for a sale that is stored at this amount, in the unit the balance is kept in, for whoever gives the sale back.
     *
     * A till that follows the checkout debits the stored figure as it stands. A panel's own till takes the sale into the shop's money, cuts it
     * at the decimals the shop shows and has the wallet's writer divide it back, so 10.01 at 3.75 is 10.008 -- and giving 10.01 back would
     * hand out what was never taken.
     */
    public static function takenFromTheWalletFor(float $stored): float
    {
        return self::followsTheCheckout() ? $stored : (float) currencyConverter(amount: usdToDefaultCurrency(amount: $stored));
    }
}
