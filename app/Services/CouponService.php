<?php

namespace App\Services;

use App\Models\Coupon;
use App\Services\Coupon\CouponFigures;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Storefront\CouponCountry;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Validation\Rule;

class CouponService
{
    /**
     * The types whose form asks WHOSE coupon it is. `customer_id` is `required_if:coupon_type,discount_on_purchase,free_delivery` in
     * {@see \App\Http\Requests\Vendor\CouponRequest} and in the seller API, so for any other type the field is not asked for and
     * not posted.
     */
    public const TYPES_THAT_NAME_A_CUSTOMER = ['discount_on_purchase', 'free_delivery'];

    /** Every type there is: what the two forms of the administration offer. */
    public const TYPES = ['discount_on_purchase', 'free_delivery', 'first_order'];

    /** The types a shop may make: what its two forms offer. A first order is the platform's to reward, being one in the whole store. */
    public const TYPES_A_SHOP_MAY_MAKE = ['discount_on_purchase', 'free_delivery'];

    /**
     * Whose coupon it is, or the platform's answer for "anyone".
     *
     * A `first_order` coupon's form asks for no customer, and this used to write the unposted field through: NULL where the admin panel's
     * own two writers put 0 for the same type (getAddData, getUpdateData). The column is cast to `integer` and its migration comment reads
     * `0 = all customer`, so 0 is the platform's existing answer and NULL is a third state nothing reads for.
     *
     * THE OWNER'S ANSWER, recorded 2026-12-21 under his delegation of list C: every write path puts 0 where no customer is named --
     * `docs/gcc/DECISIONS.md`, "Owner-register decision §3.19". That is why this is the one place that answers the question, called by the
     * vendor panel through `getCouponData()` and by both seller API halves directly, rather than a ternary repeated at each. EXISTING
     * NULL rows are not answered by writing 0 here: `coupons:open-to-everybody` lists them, and an operator decides.
     */
    public static function customerOfACouponOfType(object|array $request): mixed
    {
        return in_array($request['coupon_type'], self::TYPES_THAT_NAME_A_CUSTOMER, true) ? $request['customer_id'] : 0;
    }

    /**
     * Whether a shop's coupon names a customer that shop may be shown ({@see CustomersASellerMayServe}), asked by the same four writers.
     *
     * A coupon for everybody names nobody. The customer a coupon names already may stay on it: the shop is told nothing by saving it again.
     */
    public static function namesACustomerOfTheShop(object|array $request, ?int $sellerId, ?Coupon $coupon = null): bool
    {
        $customerId = self::customerOfACouponOfType(request: $request);

        return (is_scalar($customerId) && (int) $customerId === 0)
            || ($coupon !== null && $coupon['customer_id'] == $customerId)
            || app(CustomersASellerMayServe::class)->mayServe(customerId: $customerId, sellerId: $sellerId);
    }

    public static function whoPaysInWords(object|array $coupon): string
    {
        $shopPercent = (float) ($coupon['shop_share_percent'] ?? 0);

        return match ($coupon['coupon_bearer']) {
            DiscountTerms::BEARER_OF[DiscountTerms::PLATFORM] => translate('admin'),
            DiscountTerms::BEARER_OF[DiscountTerms::SHOP] => translate('vendor'),
            DiscountTerms::BEARER_OF[DiscountTerms::SHARED] => translate('vendor') . " {$shopPercent}% + " . translate('admin') . ' ' . round(100 - $shopPercent, 2) . '%',
            default => '',
        };
    }

    /**
     * The per cent of a shared coupon that the shop is asked to pay, and none on any other. Nothing at all while it cannot be kept.
     *
     * @return array{shop_share_percent?: float|null}
     */
    private static function shareOfTheShop(object|array $request): array
    {
        return !DiscountAgreements::areKept() ? [] : [
            'shop_share_percent' => $request['coupon_bearer'] === DiscountTerms::BEARER_OF[DiscountTerms::SHARED] ? round((float) $request['shop_share_percent'], 2) : null,
        ];
    }

    /**
     * What the forms of the administration may answer to who pays for a coupon.
     *
     * @return array<string, mixed>
     */
    public static function whoPaysRules(): array
    {
        $bearers = array_values(DiscountTerms::BEARER_OF);
        $shared = DiscountTerms::BEARER_OF[DiscountTerms::SHARED];

        return [
            'coupon_bearer' => [
                'required_if:coupon_type,discount_on_purchase,free_delivery', 'nullable', Rule::in(DiscountAgreements::areKept() ? $bearers : array_diff($bearers, [$shared])),
            ],
            'shop_share_percent' => ["required_if:coupon_bearer,{$shared}", 'nullable', 'numeric', 'min:1', 'max:99'],
        ];
    }

    /**
     * @return array
     * This array return column name and there value when add coupon
     */
    public function getCouponData($request, $addedBy): array
    {
        return [
            'added_by' => $addedBy,
            'coupon_type' => $request['coupon_type'],
            'title' => $request['title'],
            'code' => $request['code'],
            'start_date' => $request['start_date'],
            'expire_date' => $request['expire_date'],
            'coupon_bearer' => $addedBy == 'seller' ? 'seller' : $request['coupon_bearer'],
            'seller_id' => $addedBy == 'seller' ? auth('seller')->id() : null,
            'customer_id' => self::customerOfACouponOfType(request: $request),
            'limit' => $request['limit'],
            'min_purchase' => currencyConverter(amount: $request['min_purchase']),
            'discount_type' => $request['coupon_type'] == 'discount_on_purchase' ? $request['discount_type'] : 'amount',
            'discount' => $request['coupon_type'] == 'discount_on_purchase' ? ($request['discount_type'] == 'amount' ? currencyConverter(amount: $request['discount']) : $request['discount']) : 0,
            'max_discount' => $request['coupon_type'] == 'discount_on_purchase' && $request['discount_type'] == 'percentage' ? currencyConverter(amount: $request['max_discount'] != null ? $request['max_discount'] : $request['discount']) : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * `'status' => 1` used to be the sixth key here and was dead: CouponRepository::add() goes through `create()`, which filters by
     * `Coupon::$fillable`, and `status` is not in it. It read as stamping a new coupon live and did not, so a new coupon's status came
     * from the column's own default either way. Removed rather than made to land: making it land would change what a new coupon's status
     * IS on an installation whose default is not 1, and no migration in this repository creates the `coupons` table, so that default
     * cannot be read here.
     */
    public function getAddData(object $request): array
    {
        $data = [
            'coupon_type' => $request['coupon_type'],
            'title' => $request['title'],
            'code' => $request['code'],
            'start_date' => $request['start_date'],
            'expire_date' => $request['expire_date'],
            'min_purchase' => currencyConverter(amount: $request['min_purchase']),
        ];

        if ($request['coupon_type'] == 'discount_on_purchase' || $request['coupon_type'] == 'free_delivery') {
            $data += [
                'coupon_bearer' => $request['coupon_bearer'],
                ...self::shareOfTheShop(request: $request),
                'seller_id' => $request['seller_id'] == 'inhouse' ? NULL : $request['seller_id'],
                'customer_id' => $request['customer_id'],
                'limit' => $request['limit'],
            ];
        }

        if ($request['coupon_type'] == 'discount_on_purchase' || $request['coupon_type'] == 'first_order') {
            $data += [
                'discount_type' => $request['discount_type'],
                'customer_id' => 0,
                'discount' => $request['discount_type'] == 'amount' ? currencyConverter(amount: $request['discount']) : $request['discount'],
                'max_discount' => currencyConverter(amount: $request['max_discount'] != null ? $request['max_discount'] : $request['discount']),
            ];
        }

        return $data + CouponCountry::attributesOfNewCoupon(requestedCountry: $request['storefront_country']);
    }

    /**
     * Whether a coupon is live is not one of the things an edit says.
     *
     * This method used to carry `'status' => 1`, and unlike its twin in getAddData() that key LANDED: CouponRepository::update() is a
     * query-builder update, which `$fillable` does not filter. Neither edit form carries a status field and the update reads the row by
     * id with no status clause, so an administrator who opened a paused coupon and pressed Update silently published it again -- while a
     * vendor doing the same left it paused, because getCouponData() has no status key at all. Publishing has its own action on all four
     * surfaces (`updateStatus`), which is where it belongs.
     */
    public function getUpdateData(object $request): array
    {
        $data = [
            'coupon_type' => $request['coupon_type'],
            'title' => $request['title'],
            'code' => $request['code'],
            'start_date' => $request['start_date'],
            'expire_date' => $request['expire_date'],
            'min_purchase' => currencyConverter(amount: $request['min_purchase']),
        ];
        if ($request['coupon_type'] == 'discount_on_purchase' || $request['coupon_type'] == 'free_delivery') {
            $data += [
                'coupon_bearer' => $request['coupon_bearer'],
                ...self::shareOfTheShop(request: $request),
                'seller_id' => $request['seller_id'] == 'inhouse' ? NULL : $request['seller_id'],
                'customer_id' => $request['customer_id'],
                'limit' => $request['limit'],
            ];
        }

        if ($request['coupon_type'] == 'discount_on_purchase') {
            $data += [
                'discount_type' => $request['discount_type'],
                'seller_id' => $request['seller_id'] == 'inhouse' ? NULL : $request['seller_id'],
                'customer_id' => $request['customer_id'],
                'limit' => $request['limit'],
            ];
        }

        if ($request['coupon_type'] == 'discount_on_purchase' || $request['coupon_type'] == 'first_order') {
            $data += [
                'discount_type' => $request['discount_type'],
                'customer_id' => 0,
                'discount' => $request['discount_type'] == 'amount' ? currencyConverter($request['discount']) : $request['discount'],
                'max_discount' => currencyConverter($request['max_discount'] != null ? $request['max_discount'] : $request['discount']),
            ];
        }

        if ($request['coupon_type'] == 'free_delivery') {
            $data['discount_type'] = 'percentage';
            $data['discount'] = 0;
            $data['max_discount'] = 0;
        } elseif ($request['coupon_type'] == 'first_order') {
            $data['coupon_bearer'] = 'inhouse';
            $data = array_merge($data, self::shareOfTheShop(request: ['coupon_bearer' => 'inhouse']));
            $data['seller_id'] = NULL;
            $data['customer_id'] = 0;
            $data['limit'] = 0;
        }

        return $data;
    }

    /**
     * Whether the vendor panel may write these figures, saying so in the shape that panel reads: a toast and a redirect back.
     *
     * The two rules themselves are {@see CouponFigures}, asked by all six writers of these columns. Four of them -- both admin panel
     * actions and both seller API actions -- never asked the percentage one, and the API never asked either.
     */
    public function checkConditions(object $request): bool
    {
        $refusal = CouponFigures::refusalFor(
            discountType: $request['discount_type'],
            discount: $request['discount'],
            minimumPurchase: $request['min_purchase'],
        );

        if ($refusal !== null) {
            Toastr::error(translate($refusal));
            return false;
        }

        return true;
    }

}
