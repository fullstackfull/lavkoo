<?php

namespace App\Services\Referral;

use App\Services\Storefront\StorefrontCurrency;
use Carbon\Carbon;

/**
 * What a referred customer's welcome discount takes off their cart, asked once for the figure they are QUOTED and the figure they are
 * CHARGED.
 *
 * It was asked twice, in two places, with two different answers. `CustomerManager::getReferralDiscountAmount()` answers the customer
 * app's cart screen (`GET api/v1/cart/referral-discount-redeem`); `OrderManager::redeemReferralDiscount()` answers the order writer, once
 * per cart group. Both held the same validity rule and the same two branches, copied -- and then only one of them was corrected:
 * `dd1ea036` made a FLAT referral discount zero while a storefront's own currency is in force, because the figure is stored in the
 * platform's money and applied pro rata to a cart priced in another currency, and it changed the order writer alone. So with
 * `gcc.storefronts.currency.enabled` on, the app quoted the customer a discount of 25 and the order charged them nothing off.
 *
 * The second disagreement is what the two made of a type that is neither word. The app's half read anything but `flat` as a percentage;
 * the order writer's half read anything but `percentage` as a flat amount. `coupons`-style vocabulary drift is not hypothetical here:
 * `products.discount_type` says `percent` and `flat`, `coupons.discount_type` says `percentage` and `amount`, and this column says
 * `percentage` and `flat` (`CustomerUpdateSettingsRequest`). One reading is kept, and it is the QUOTE's: `flat` is an amount and
 * everything else is a percentage, which is also what `ReferByEarnCustomerService::addReferralCustomerData()` writes when the setting
 * carries no type at all. A corrupt row is therefore charged what the customer was shown rather than a pro-rata slice of a figure nobody
 * quoted.
 *
 * Nothing else moves. The arithmetic of both branches is the arithmetic that was already here, the validity rule is the rule both copies
 * held, and a cart of one group -- which is every cart with one seller in it -- answers the identical figure to the identical input, so a
 * Saudi riyal cart is byte for byte where it was.
 */
final class ReferralDiscount
{
    /** What `referral_customers.customer_discount_amount_type` says when the figure is money rather than a share. */
    private const FLAT = 'flat';

    /**
     * The discount this referral row gives on these lines: zero once it has expired, its share of them when it is a percentage, and its
     * own figure -- pro rata across the cart's groups -- when it is an amount of money.
     *
     * `$totalAmount` is the whole cart's product price less its coupon discount and `$groupAmount` this group's share of it; the cart
     * screen asks for the whole cart, so it passes the same figure twice. Nothing is rounded, for the reason
     * {@see \App\Services\Coupon\CouponDiscount} sets out: a share is computed in the unit the cart is priced in, and rounding it to a
     * currency's decimals moves money across the limits that are judged against it.
     *
     * The row is taken as `object` rather than as `ReferralCustomer`, which is what both halves read: untyped, by property, so a stand-in
     * row in a test and the model the two surfaces hand over both answer, and no money path gains a TypeError it did not have.
     *
     * One line is new rather than moved: a cart whose total is zero answers 0 instead of dividing by it. The copied line was
     * `($figure * $groupAmount) / $totalAmount` with no guard, and `$totalAmount` is a sum of prices less a coupon discount, so a cart
     * fully covered by a coupon reached `DivisionByZeroError` inside `generateOrder` -- a crash on the money path, which is the trap this
     * repository has already paid for once.
     */
    public static function of(?object $referralCustomer, float|int|string $totalAmount, float|int|string $groupAmount): float|int
    {
        if (!$referralCustomer || !self::isStillValid(referralCustomer: $referralCustomer)) {
            return 0;
        }

        $figure = $referralCustomer->customer_discount_amount;

        if ($referralCustomer->customer_discount_amount_type !== self::FLAT) {
            return ($groupAmount * $figure) / 100;
        }

        // The decision of `dd1ea036`: a figure typed in the platform's money is not an amount off a cart priced in another currency.
        if (app(StorefrontCurrency::class)->currencyCodeInForce() !== null) {
            return 0;
        }

        return $totalAmount > 0 ? ($figure * $groupAmount) / $totalAmount : 0;
    }

    /**
     * Whether the row's own validity window still covers today.
     *
     * A validity type that is none of the three words answers false, as both copies did: a row that says `year` grants nothing rather
     * than granting for ever.
     */
    private static function isStillValid(object $referralCustomer): bool
    {
        $expirationDate = Carbon::parse($referralCustomer->created_at);
        $validity = $referralCustomer->customer_discount_validity;

        match ($referralCustomer->customer_discount_validity_type) {
            'day' => $expirationDate->addDays($validity),
            'week' => $expirationDate->addWeeks($validity),
            'month' => $expirationDate->addMonths($validity),
            default => $expirationDate = null,
        };

        return $expirationDate !== null && !Carbon::now()->greaterThan($expirationDate);
    }
}
