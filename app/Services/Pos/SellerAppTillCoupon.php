<?php

namespace App\Services\Pos;

use App\Models\Coupon;
use App\Services\Commerce\CampaignCoupons;
use App\Services\Coupon\CouponDiscount;
use App\Services\Coupon\CouponsOfAGroup;
use App\Services\Markets\DayOfTheMarket;
use App\Services\Storefront\CouponCountry;
use App\Utils\OrderManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * The coupon of a seller-app till: which one a code names, whether this counter may take it, and what it takes off.
 *
 * The app asks twice. `coupon/check-coupon` answers the cashier who types a code, and `pos/place-order` sells the cart afterwards. The rule
 * lived in the first alone; the second believed the body: `coupon_discount_amount` was taken off the sale as posted, and a type and a
 * bearer were read from keys of the posted `cart`. Measured by posting it: one line of 100.00 with a made-up code, 5000 off and
 * `coupon_bearer: inhouse` was sold for -4900, and settling that order added the 5000 to the shop's earning and to the platform's
 * expenses. Both requests ask here now, so the answer the cashier saw and the sale cannot disagree, and what the order records about its
 * coupon is the coupon's own row.
 *
 * WHAT A SALE DOES WITH A CODE THE RULE NO LONGER GRANTS. The app sells without a connection and posts the sale later, with the goods and
 * the cash already exchanged and nothing in the body that says so, and a cashier may change the customer after the code was accepted. So
 * a sale is refused only where the code names no coupon a till of this shop could ever have taken -- made up, another shop's, borne by the
 * platform, of a kind no counter takes, or deleted since. A coupon of this counter that has merely lapsed (its dates, its switch, its use
 * limit, its minimum purchase, its customer) is still granted, at its own row's figures. That loses no sale already made and cannot cost
 * the platform anything: the rule finds only coupons the SHOP bears, and a shop may take any amount off its own sale as an extra discount.
 *
 * {@see TillCouponScope} says the same kind of thing for the two panels, whose counter holds the coupon in the session and judges it once,
 * when it is applied.
 */
final readonly class SellerAppTillCoupon
{
    /** A counter has no delivery to make free, and a first order is the website's question. */
    private const KINDS_NO_COUNTER_TAKES = ['free_delivery', 'first_order'];

    /**
     * @param Coupon|null $coupon the row that was granted, or null when there is none to record
     * @param float|int|string|null $discount what it takes off, as {@see CouponDiscount::of()} answers it
     * @param string|null $refusal why a code was refused, in words the cashier reads, or null when nothing was refused
     */
    private function __construct(
        public ?Coupon $coupon = null,
        public float|int|string|null $discount = null,
        public ?string $refusal = null,
    ) {
    }

    /**
     * What a cashier who types a code is answered.
     *
     * @param mixed $customerId the customer being served, 0 or nothing for a walk-in, whose uses nobody counts
     * @param float|int|string $goodsTotal the goods after their own discounts and before tax, in the unit prices are stored in
     * @param string|null $soldIn the store of the goods; the app's check names none of them, and is answered for the coupon's own store
     */
    public static function atTheCounter(mixed $code, int|string $sellerId, mixed $customerId, float|int|string $goodsTotal, ?string $soldIn = null): self
    {
        $coupon = self::validToday(code: $code, customerId: $customerId, soldIn: $soldIn);

        if ($coupon === null
            || !self::isOneThisShopTakes(coupon: $coupon, sellerId: $sellerId)
            || !($coupon->customer_id == '0' || $coupon->customer_id == $customerId)) {
            return new self(refusal: translate('coupon_invalid'));
        }

        if ($goodsTotal < $coupon->min_purchase) {
            return new self(refusal: translate('Does_not_satisfy_minimum_purchase_amount'));
        }

        return self::granted(coupon: $coupon, goodsTotal: $goodsTotal);
    }

    /**
     * The coupon of a sale the till has made: the counter's answer, or the lapsed coupon the counter had already granted.
     *
     * `$discountOnTheScreen` is the amount the app posts, and no figure is taken from it. It says one thing the code cannot: the app keeps
     * the code of a coupon after an edit of the cart has taken the coupon off its screen, so a code beside no discount is a sale nobody was
     * promised a coupon on, and is written without one. A client that posts it so has asked for less, never for more.
     */
    public static function ofASale(
        mixed $code,
        mixed $discountOnTheScreen,
        int|string $sellerId,
        mixed $customerId,
        float|int|string $goodsTotal,
        ?string $soldIn = null,
    ): self {
        if (blank($code) || !((float) $discountOnTheScreen > 0)) {
            return new self();
        }

        $answer = self::atTheCounter(code: $code, sellerId: $sellerId, customerId: $customerId, goodsTotal: $goodsTotal, soldIn: $soldIn);
        if ($answer->refusal === null) {
            return $answer;
        }

        $lapsed = self::theSellersCoupon(code: $code)->first();
        if ($lapsed === null || !self::isOneThisShopTakes(coupon: $lapsed, sellerId: $sellerId)) {
            return $answer;
        }

        Log::warning('Seller POS sale carries a coupon the counter would refuse today; the shop bears it', [
            'coupon_id' => $lapsed->id,
            'seller_id' => $sellerId,
            'refusal' => $answer->refusal,
        ]);

        return self::granted(coupon: $lapsed, goodsTotal: $goodsTotal);
    }

    private static function granted(Coupon $coupon, float|int|string $goodsTotal): self
    {
        return new self(coupon: $coupon, discount: CouponDiscount::of(
            eligibleTotal: $goodsTotal,
            discountType: $coupon->discount_type,
            figure: $coupon->discount,
            maximumDiscount: $coupon->max_discount,
        ));
    }

    /** The coupon of this code that is switched on, within its dates and, for a customer who is known, not used up. */
    private static function validToday(mixed $code, mixed $customerId, ?string $soldIn): ?Coupon
    {
        $today = Carbon::parse(DayOfTheMarket::todayIn($soldIn));
        $coupons = self::theSellersCoupon(code: $code)
            ->where('status', '=', 1)
            ->where('expire_date', '>=', $today)
            ->where('start_date', '<=', $today);

        $coupon = $coupons->first();
        if ($coupon === null || !CampaignCoupons::mayRedeem(couponId: $coupon->id, soldIn: $soldIn)) {
            return null;
        }
        if ($customerId == 0) {
            return $coupon;
        }

        // The one usage count (I1-14): this customer's OWN orders, one use per checkout rather than one per order row, and the redemption
        // ledger's own figure where that is in use. The query it replaced counted by `customer_id` alone -- a guest id comes from
        // `guest_users`' own counter and starts at 1 as the customers' does, so a stranger's guest order spent this customer's allowance
        // -- and counted order ROWS, so one multi-vendor checkout spent three of them. Its `customer_type = 'customer'` looked like the
        // guest filter and was not one: every writer of that column (OrderManager, OrderService, ChannelOrderMaterializer, the seller's
        // own POS) writes that same word for a guest order too.
        $uses = OrderManager::countCouponUses(
            customerId: $customerId,
            couponCode: $code,
            soldIn: $soldIn ?? CouponCountry::storeOf(couponId: $coupon->id),
        );

        return $coupon->limit > $uses && CouponsOfAGroup::mayBeUsedBy(coupon: $coupon, customerId: $customerId) ? $coupon : null;
    }

    /** @return Builder<Coupon> the coupons of this code whose cost the shop bears, which is every coupon a seller-app counter may look at */
    private static function theSellersCoupon(mixed $code): Builder
    {
        return Coupon::where(['code' => $code, 'coupon_bearer' => 'seller']);
    }

    private static function isOneThisShopTakes(Coupon $coupon, int|string $sellerId): bool
    {
        return !in_array($coupon->coupon_type, self::KINDS_NO_COUNTER_TAKES, true)
            && ($coupon->seller_id == '0' || $coupon->seller_id == $sellerId);
    }
}
