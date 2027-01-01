<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Services\Checkout\TriesAtCheckout;
use App\Services\Analytics\Analytics;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Shop;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponEligibleItems;
use App\Services\Markets\DayOfTheMarket;
use App\Utils\CartManager;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CouponController extends Controller
{
    public function list(Request $request): array
    {
        $customer_id = $request->user() ? $request->user()->id : '0';

        $coupons = Coupon::with('seller.shop')
            ->forStorefront()
            ->offeredTo(customerId: $request->user()?->id)
            // This list counts nothing. It used to declare `withCount(['order' => ...])` here, and the `select()` below -- which comes
            // after it -- replaced the column list and dropped the subquery, so `order_count` never reached the answer; measured on the
            // answer's own keys by StorefrontCouponCustomerViewTest. Adding it back is adding a key to a published answer, so it is a
            // deliberate change with its shape pinned, not a line restored. Where the count IS read is applicable_list() below.
            ->where(['status' => 1])
            ->whereIn('customer_id', [$customer_id, '0'])
            ->whereDate('start_date', '<=', DayOfTheMarket::today())
            ->whereDate('expire_date', '>=', DayOfTheMarket::today())
            ->select('coupons.*', DB::raw('DATE(expire_date) as plain_expire_date'))
            ->inRandomOrder()
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        return [
            'total_size' => $coupons->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'coupons' => $coupons->items()
        ];
    }

    public function applicable_list(Request $request): JsonResponse
    {
        $customerId = $request->user()?->id ?? '0';
        $basket = CartManager::getCartListQueryAPI(request: $request, type: 'checked');
        if ($basket->isEmpty()) {
            return response()->json([]);
        }

        $coupons = Coupon::active()
            ->forStorefront()
            ->offeredTo(customerId: $request->user()?->id)
            ->with('seller.shop')
            ->select('coupons.*', DB::raw('DATE(expire_date) as plain_expire_date'))
            ->whereIn('customer_id', [$customerId, '0'])
            ->whereDate('start_date', '<=', DayOfTheMarket::today())
            ->whereDate('expire_date', '>=', DayOfTheMarket::today())
            ->get()
            ->filter(fn (Coupon $coupon): bool => $this->isForSomethingIn(basket: $basket, coupon: $coupon));

        // The count the apply route makes: a coupon is used once by a checkout, however many sellers it was split between.
        $uses = OrderManager::couponUsesOfEach(customerId: $customerId, couponCodes: $coupons->pluck('code'));
        $coupons->each(static fn (Coupon $coupon) => $coupon->setAttribute('order_count', $uses[strtolower($coupon->code)] ?? 0));

        // The one first-order rule, which carries the per-market clause (Q-04) and asks only this customer's own orders: counting by
        // `customer_id` alone counted a stranger's GUEST order as theirs, because a guest id comes from `guest_users`' own counter and
        // starts at 1 as the customers' does, and took the coupon off the list of somebody entitled to it.
        $isTheirFirstOrder = !OrderManager::customerHasOrderedBefore(customerId: $customerId);
        $coupons = $coupons->filter(static fn (Coupon $coupon): bool => ($coupon->coupon_type === 'first_order'
                ? $isTheirFirstOrder
                : $coupon->limit > $coupon->order_count)
            && CouponAllowance::refusalFor(coupon: $coupon) === null);

        return response()->json($coupons->values());
    }

    /** The basket's own question: a first order takes the coupon whoever sells, and any other coupon needs a line of its shop and of its items. */
    private function isForSomethingIn(Collection $basket, Coupon $coupon): bool
    {
        $coveredProductIds = CouponEligibleItems::coveredProductIds(
            coupon: $coupon,
            productIds: $basket->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all(),
        );

        return $basket->contains(static fn (Cart $line): bool => CouponEligibleItems::covers($coveredProductIds, $line)
            && ($coupon->coupon_type === 'first_order' || $coupon->isForTheGoodsOf(sellerIs: $line->seller_is, sellerId: $line->seller_id)));
    }

    public function apply(Request $request): JsonResponse
    {
        app(TriesAtCheckout::class)->countACoupon(request: $request);

        $result = OrderManager::getTotalCouponAmount(request: $request, couponCode: $request['code']);

        // The same measurement the web coupon form records, so a code's rejection rate is the
        // code's, not the storefront's.
        app(Analytics::class)->couponApplied(
            code: (string) $request['code'],
            accepted: (bool) $result['status'],
            discount: $result['status'] ? (float) ($result['discount'] ?? 0) : null,
            reason: $result['status'] ? null : 'rejected',
        );

        if ($result['status']) {
            return response()->json([
                'coupon_discount' => $result['discount'],
                'coupon_type' => $result['coupon_type']
            ], 200);
        }
        return response()->json($result['messages'] ?? translate('invalid_coupon'), 202);
    }

    public function getSellerWiseCoupon(Request $request, $slug): array
    {
        $customerId = $request->user() ? $request->user()->id : '0';
        $shop = Shop::where('slug', $slug)->first();
        $sellerIds = ['0'];
        $coupons = Coupon::with('seller.shop')
            ->forStorefront()
            ->offeredTo(customerId: $request->user()?->id)
            ->where(['status' => 1])
            ->whereDate('start_date', '<=', DayOfTheMarket::today())
            ->whereDate('expire_date', '>=', DayOfTheMarket::today())
            ->when($shop && $shop['author_type'] == 'admin', function ($query) use ($sellerIds) {
                return $query->whereNull('seller_id');
            })
            ->when($shop && $shop['author_type'] != 'admin', function ($query) use ($sellerIds, $shop) {
                $sellerIds[] = $shop['seller_id'];
                return $query->whereIn('seller_id', $sellerIds);
            })
            // WHOSE COUPONS THESE ARE. A coupon carries the customer it was written for, or 0 for one offered to everybody, and this list
            // narrowed on it only when nobody was signed in -- so a signed-in customer asking a shop for its coupons was answered the code,
            // title and discount of a coupon issued to somebody else. `list()` above has always read `whereIn('customer_id', [$customer_id,
            // '0'])`, and this is that same condition: for an anonymous caller `$customerId` IS '0', so the set is ['0', '0'] and the answer
            // they already got is unchanged.
            ->whereIn('customer_id', [$customerId, '0'])
            ->select('coupons.*', DB::raw('DATE(expire_date) as plain_expire_date'))
            ->inRandomOrder()
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        return [
            'total_size' => $coupons->total(),
            'limit' => (int)$request['limit'],
            'offset' => (int)$request['offset'],
            'coupons' => $coupons->items()
        ];
    }
}
