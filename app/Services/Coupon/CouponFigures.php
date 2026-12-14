<?php

namespace App\Services\Coupon;

/**
 * The two questions a coupon's own figures have to answer before it is written, whichever screen writes it.
 *
 * `coupons.discount` holds two different kinds of number, with `coupons.discount_type` saying which ({@see CouponDiscount}), and each kind
 * has one rule it cannot break:
 *
 *  - an AMOUNT may not be larger than the minimum purchase the coupon demands. A coupon that takes 50 off a cart it only accepts from 10
 *    upwards is refused by {@see \App\Utils\OrderManager::getTotalCouponAmount} on every cart worth less than its own discount, so the
 *    panel lists a live coupon the customer is told they cannot use.
 *  - a PERCENTAGE must be under a hundred. At a hundred the lines it applies to are free; above it the discount is larger than the cart
 *    that carries it, and `orders.order_amount` goes where no money column should.
 *
 * Both rules were already written, in `App\Services\CouponService::checkConditions`, and only the vendor panel's two writers asked it.
 * Measured over the six writers of these columns before this class existed:
 *
 * | writer                                                     | amount above the minimum  | percentage at or above 100 |
 * |------------------------------------------------------------|---------------------------|----------------------------|
 * | `Vendor\Coupon\CouponController::add` / `::update`           | refused (via the service) | refused (via the service)  |
 * | `Admin\Promotion\CouponController::add` / `::update`         | refused (its own copy)    | NOT REFUSED                |
 * | `RestAPI\v3\seller\CouponController::store` / `::update`     | NOT REFUSED (pinned)      | NOT REFUSED                |
 *
 * So an administrator and a seller app could both write `discount_type=percentage, discount=150`, and the only surface that refused it was
 * the one whose form does not even offer the coupon type most of them are written as. `Coupon::MONEY_FIGURE_RULES` bounds all six
 * (`nullable|numeric|min:0`, from the round that stopped a word being written here) and names no maximum, which is why a validator could
 * not be the answer: what a figure may hold depends on what the other two fields say it IS.
 *
 * **The two questions are asked separately, because the API asks one of them and not the other.** The percentage ceiling is closed on all
 * six: a share of a hundred per cent or more is not a share, every panel refused it, and the seller app's own form refuses it too (at
 * `> 100`, so a coupon of exactly a hundred passed the app's screen and the route behind it). The amount rule's absence from the seller
 * API is a PINNED FACT and not a fault: round 15 measured it, left it, and recorded that which surface is right is the owner's question
 * (`tests/Feature/Coupon/SellerCouponIsStoredAtFaceValueTest::test_the_app_takes_a_flat_discount_above_the_minimum_purchase_that_the_panel_refuses`,
 * and axis-i's face-value row). It can be left because its cost is a coupon nobody can spend rather than money: the eligibility read
 * refuses `discount > eligible total` for an amount coupon on every cart ({@see \App\Utils\OrderManager::getTotalCouponAmount}). So
 * {@see refusalFor} asks both and is what the four panel writers ask; the API's two ask {@see refusalForAPercentageThatIsNotAShare} alone.
 *
 * **Why the amount question carries no coupon type, where the service's copy carried one.** The service asked it only of
 * `discount_on_purchase`, because that is the only type the VENDOR form offers that carries a discount at all -- its other option is
 * `free_delivery`, which posts no `discount_type` and stores a zero. The admin form offers a third, `first_order`, whose discount and
 * minimum purchase are written by the same service methods (`getAddData`, `getUpdateData`) and judged by the same eligibility read, and the
 * admin's own copy of the rule asked it of every type. This class asks what the admin's copy asked: the figures' own question, of whatever
 * type names them. For every input either panel's form can produce the answer is the answer those screens already gave.
 *
 * **Why a plain comparison is enough.** Every one of the six writers runs `Coupon::MONEY_FIGURE_RULES` first, so what reaches this class is
 * `numeric` or absent. A missing figure stays missing and is compared as the request handed it over, which is what the panels did before
 * this class existed and what keeps a `free_delivery` coupon -- no `discount_type` at all -- passing both questions untouched.
 */
final class CouponFigures
{
    /** An amount discount larger than the minimum purchase the same coupon demands. */
    public const DISCOUNT_ABOVE_THE_MINIMUM = 'The_minimum_purchase_amount_must_be_greater_than_discount_amount';

    /** A percentage discount of a hundred or more, which cannot be a share of anything. */
    public const PERCENTAGE_NOT_UNDER_A_HUNDRED = 'when_discount_type_percentage,discount_amount_will_be_less_than_100';

    /**
     * Why these figures cannot be written as a coupon, as a translation key, or null when they can: both questions, which is what the four
     * panel writers ask.
     *
     * The keys are the two sentences these refusals have always been given in, defined in all seven locales, so a screen that asks this
     * class says what its reader already reads and `translate()` writes no language file.
     */
    public static function refusalFor(
        ?string $discountType,
        float|int|string|null $discount,
        float|int|string|null $minimumPurchase,
    ): ?string {
        return self::refusalForAnAmountAboveTheMinimum($discountType, $discount, $minimumPurchase)
            ?? self::refusalForAPercentageThatIsNotAShare($discountType, $discount);
    }

    /** An amount discount larger than the minimum purchase the same coupon demands, or null. */
    public static function refusalForAnAmountAboveTheMinimum(
        ?string $discountType,
        float|int|string|null $discount,
        float|int|string|null $minimumPurchase,
    ): ?string {
        return $discountType === 'amount' && $discount > $minimumPurchase ? self::DISCOUNT_ABOVE_THE_MINIMUM : null;
    }

    /** A percentage discount of a hundred or more, which is not a share of the lines it applies to, or null. */
    public static function refusalForAPercentageThatIsNotAShare(?string $discountType, float|int|string|null $discount): ?string
    {
        return $discountType === 'percentage' && $discount >= 100 ? self::PERCENTAGE_NOT_UNDER_A_HUNDRED : null;
    }
}
