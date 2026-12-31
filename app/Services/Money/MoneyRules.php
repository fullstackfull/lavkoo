<?php

namespace App\Services\Money;

use App\Services\Customer\HowAStoredFigureReachesTheWallet;
use App\Services\Loyalty\PointsRecordedOnTheLines;
use App\Services\Platform\Policy;
use App\Services\Pos\HowATillCountsASale;
use App\Services\Settlement\AWalletSaleAtAShopsTill;

/**
 * The money rules an owner decides on the page of operating rules, and what decides them until they do.
 *
 * Each of them corrects an amount and each was a line of the server's `.env`, which is no place an owner can reach. What the panel stores is obeyed first. Where it
 * stores nothing, the rule is on if the installation switched it on in its environment, or if this shop ships with it (`config/home.php`).
 *
 * A rule speaks of what is counted from now on. An order that is recorded already is not written again by any of them.
 */
final class MoneyRules
{
    /** A refund, a referral reward and points reach the wallet as the platform stores them, not cut at the decimals the shop shows. */
    public const WHOLE_AMOUNTS_REACH_THE_WALLET = 'money_whole_amounts_reach_the_wallet';

    /** The three tills round a sale once, as the checkout does. */
    public const TILLS_ROUND_AS_THE_CHECKOUT = 'money_tills_round_as_the_checkout';

    /** A percentage coupon is judged by the discount it gives. */
    public const COUPONS_ARE_JUDGED_BY_THEIR_DISCOUNT = 'money_coupons_are_judged_by_their_discount';

    /** The points of an order are those its lines recorded, given and taken back alike. */
    public const POINTS_ARE_TAKEN_BACK_AS_GIVEN = 'money_points_are_taken_back_as_given';

    /** The commission of an order is counted to the smallest coin of the shop's money. */
    public const COMMISSION_IS_COUNTED_TO_THE_COIN = 'money_commission_is_counted_to_the_coin';

    /** What a customer pays from their wallet at a shop's till is owed to that shop. */
    public const A_WALLET_SALE_IS_OWED_TO_THE_SHOP = 'money_a_wallet_sale_is_owed_to_the_shop';

    /** The commission rule of a category holds for the categories beneath it too, and the nearest has the say. */
    public const A_CATEGORY_RULE_REACHES_BENEATH = 'money_a_category_rule_reaches_beneath';

    /** A sale handed over at the till of the seller app is written into the books as one that was marked delivered. */
    public const A_SALE_HANDED_OVER_IS_BOOKED = 'money_a_sale_handed_over_is_booked';

    public static function isOn(string $rule): bool
    {
        return (bool) app(Policy::class)->get($rule);
    }

    /** What stands while the owner has not decided. Asked by {@see Policy}, so the page shows what the shop really does. */
    public static function untilTheOwnerDecides(string $rule): bool
    {
        $isOnInTheEnvironment = match ($rule) {
            self::WHOLE_AMOUNTS_REACH_THE_WALLET => HowAStoredFigureReachesTheWallet::isEveryPathInTheEnvironment(),
            self::TILLS_ROUND_AS_THE_CHECKOUT => config(HowATillCountsASale::SETTING) === HowATillCountsASale::AS_THE_CHECKOUT_DOES,
            self::COUPONS_ARE_JUDGED_BY_THEIR_DISCOUNT => (bool) config('gcc.coupons.percentage_of_the_eligible_total'),
            self::POINTS_ARE_TAKEN_BACK_AS_GIVEN => filter_var(config(PointsRecordedOnTheLines::SETTING), FILTER_VALIDATE_BOOLEAN),
            self::A_WALLET_SALE_IS_OWED_TO_THE_SHOP => config(AWalletSaleAtAShopsTill::SETTING) === true,
            default => false,
        };

        return $isOnInTheEnvironment || in_array($rule, (array) config('home.money_rules'), true);
    }
}
