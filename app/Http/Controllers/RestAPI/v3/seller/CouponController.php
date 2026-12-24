<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Resources\Seller\PosCustomerResource;
use App\Models\Coupon;
use App\Models\User;
use App\Services\Coupon\CouponDiscount;
use App\Services\Coupon\CouponFigures;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\CouponService;
use App\Utils\Convert;
use App\Services\Money\TheStoresExchangeRate;
use App\Services\Pos\TillCustomers;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CouponController extends Controller
{
    public function list(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            'offset' => PagedList::PAGE_RULES_WHERE_PAGING_IS_OPTIONAL,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;
        $coupons = Coupon::whereIn('seller_id', [$seller->id, '0'])
            ->when(isset($request['search']) && !empty($request['search']), function ($query) use ($request) {
                $key = searchTerms($request['search']);
                $query->where(function ($query) use ($key) {
                    foreach ($key as $value) {
                        $query->where('title', 'like', "%{$value}%")
                            ->orWhere('code', 'like', "%{$value}%")
                            ->orWhere('discount_type', 'like', "%{$value}%");
                    }
                });
            })
            ->withCount('order')->latest()
            ->paginate($request['limit'], ['*'], 'page', $request['offset']);

        $data = array();
        $data['total_size'] = $coupons->total();
        $data['limit'] = $request['limit'];
        $data['offset'] = $request['offset'];
        $data['coupons'] = $coupons->items();

        return response()->json($data, 200);
    }

    public function store(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $validator = Validator::make($request->all(), [
            'coupon_type' => 'required',
            'customer_id' => 'required_if:coupon_type,discount_on_purchase,free_delivery',
            'limit' => ['required_if:coupon_type,discount_on_purchase,free_delivery', ...Coupon::USES_PER_CUSTOMER_RULES],
            'discount_type' => 'required_if:coupon_type,discount_on_purchase',
            // This screen converts with Convert::usd(), which is floatval(), so a word was stored as 0 rather than answering a 500 --
            // the same defect as the panels' and quieter. Coupon::MONEY_FIGURE_RULES.
            'discount' => ['required_if:coupon_type,discount_on_purchase', ...Coupon::MONEY_FIGURE_RULES],
            'min_purchase' => ['required', ...Coupon::MONEY_FIGURE_RULES],
            'max_discount' => Coupon::MONEY_FIGURE_RULES,
            'code' => 'required|unique:coupons',
            'title' => 'required',
            'start_date' => 'required',
            'expire_date' => 'required',
        ], [
            'coupon_bearer.required_if' => translate('coupon_bearer_is_required'),
            'seller_id.required_if' => translate('Seller is required'),
            'customer_id.required_if' => translate('customer_is_required'),
            'limit.required_if' => translate('limit_for_same_user_is_required'),
            'discount_type.required_if' => translate('discount_type_is_required'),
            'discount.required_if' => translate('discount_amount_is_required'),
            'min_purchase.required' => translate('minimum_purchase_is_required'),
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // A share of a hundred per cent or more is not a share, and this route asked nothing of it: the panels refuse it and the seller
        // app's own screen refuses it at `> 100`, so a coupon of exactly a hundred passed the form as well as the route. The OTHER rule
        // of {@see CouponFigures} -- an amount above the minimum purchase -- is deliberately not asked here: round 15 measured its
        // absence, left it, and recorded that which surface is right is the owner's
        // ({@see \Tests\Feature\Coupon\SellerCouponIsStoredAtFaceValueTest::test_the_app_takes_a_flat_discount_above_the_minimum_purchase_that_the_panel_refuses}).
        $refusal = CouponFigures::refusalForAPercentageThatIsNotAShare(
            discountType: $request->discount_type,
            discount: $request->discount,
        );

        if ($refusal !== null) {
            return response()->json(['message' => translate($refusal)], 403);
        }

        if (!CouponService::namesACustomerOfTheShop(request: $request, sellerId: $seller->id)) {
            return response()->json(['message' => translate('no_customer_found')], 403);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $coupon = new Coupon();
        $coupon->added_by = 'seller';
        $coupon->coupon_type = $request->coupon_type;
        $coupon->title = $request->title;
        $coupon->code = $request->code;
        $coupon->start_date = $request->start_date;
        $coupon->expire_date = $request->expire_date;
        $coupon->status = 1;
        $coupon->coupon_bearer = 'seller';
        $coupon->seller_id = $seller->id;
        // Which storefront offers it: the market this request was narrowed to (i:285). Nothing while coupons are untracked, so the
        // insert is the one it always was. Only here -- update() leaves a coupon's country alone, as both panels' edits do.
        $coupon->forceFill(app(SellerMarketScope::class)->newCouponAttributes());
        $coupon->customer_id = CouponService::customerOfACouponOfType(request: $request);
        $coupon->limit = $request->limit;
        $coupon->min_purchase = Convert::usd($request->min_purchase);

        if ($request->coupon_type == 'discount_on_purchase') {
            $coupon->discount_type = $request->discount_type;
            $coupon->discount = $request->discount_type == 'amount' ? Convert::usd($request->discount) : $request['discount'];
            $coupon->max_discount = Convert::usd($request->max_discount != null ? $request->max_discount : $request->discount);
        }
        $coupon->save();

        return response()->json(['message' => translate('coupon_added_successfully')], 200);

    }

    public function update(Request $request, $id): JsonResponse
    {
        $seller = $request->seller;
        $request->validate([
            'coupon_type' => 'required',
            'customer_id' => 'required_if:coupon_type,discount_on_purchase,free_delivery',
            'limit' => ['required_if:coupon_type,discount_on_purchase,free_delivery', ...Coupon::USES_PER_CUSTOMER_RULES],
            'discount_type' => 'required_if:coupon_type,discount_on_purchase',
            // The sixth writer, and the same figures: see the store route above.
            'discount' => ['required_if:coupon_type,discount_on_purchase', ...Coupon::MONEY_FIGURE_RULES],
            'min_purchase' => ['required', ...Coupon::MONEY_FIGURE_RULES],
            'max_discount' => Coupon::MONEY_FIGURE_RULES,
            'code' => 'required|unique:coupons,code,' . $id,
            'title' => 'required',
            'start_date' => 'required',
            'expire_date' => 'required',
        ], [
            'customer_id.required_if' => translate('customer_is_required'),
            'limit.required_if' => translate('limit_for_same_user_is_required'),
            'discount_type.required_if' => translate('discount_type_is_required'),
            'discount.required_if' => translate('discount_amount_is_required'),
            'min_purchase.required' => translate('minimum_purchase_is_required'),

        ]);

        // The same ceiling as the store route above, asked for the same reason and leaving the same rule unasked.
        $refusal = CouponFigures::refusalForAPercentageThatIsNotAShare(
            discountType: $request->discount_type,
            discount: $request->discount,
        );

        if ($refusal !== null) {
            return response()->json(['message' => translate($refusal)], 403);
        }

        $coupon = $this->findOwnCoupon(sellerId: $seller->id, id: $id);
        if (!$coupon) {
            return response()->json(['message' => translate('coupon_not_found')], 403);
        }

        if (!CouponService::namesACustomerOfTheShop(request: $request, sellerId: $seller->id, coupon: $coupon)) {
            return response()->json(['message' => translate('no_customer_found')], 403);
        }

        if (!TheStoresExchangeRate::isUsable()) {
            return response()->json(['message' => translate('no_exchange_rate_is_recorded_for_this_store')], 403);
        }

        $coupon->coupon_type = $request->coupon_type;
        $coupon->title = $request->title;
        $coupon->code = $request->code;
        $coupon->start_date = $request->start_date;
        $coupon->expire_date = $request->expire_date;
        $coupon->limit = $request->limit;
        $coupon->min_purchase = Convert::usd($request->min_purchase);
        // Outside the branches below on purpose: they used to carry this line each, so an edit that CHANGED the type to one they do not
        // cover left the previous type's customer id in place -- a coupon offered to everybody and in fact scoped to one person. The two
        // panels never had that hole, because `CouponService::getUpdateData()` ends with a direct `customer_id = 0` for `first_order`.
        $coupon->customer_id = CouponService::customerOfACouponOfType(request: $request);

        if ($request->coupon_type == 'discount_on_purchase') {
            $coupon->discount_type = $request->discount_type;
            $coupon->discount = $request->discount_type == 'amount' ? Convert::usd($request->discount) : $request['discount'];
            $coupon->max_discount = Convert::usd($request->max_discount != null ? $request->max_discount : $request->discount);
        } elseif ($request->coupon_type == 'free_delivery') {
            $coupon->discount_type = 'percentage';
            $coupon->discount = 0;
            $coupon->max_discount = 0;
        }
        $coupon->save();

        return response()->json(['message' => translate('coupon_updated_successfully')], 200);
    }

    public function status_update(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $coupon = $this->findOwnCoupon(sellerId: $seller->id, id: $request->id);
        if (!$coupon) {
            return response()->json(['message' => translate('coupon_not_found')], 403);
        }
        $coupon->status = $request->status;
        $coupon->save();

        return response()->json(['message' => translate('coupon_status_updated')], 200);
    }

    public function delete(Request $request, $id): JsonResponse
    {
        $seller = $request->seller;
        $coupon = Coupon::where(['added_by' => 'seller', 'coupon_bearer' => 'seller'])
            ->whereIn('seller_id', [$seller->id, '0'])->find($id);

        if (!$coupon) {
            return response()->json(['message' => translate('coupon_not_found')], 403);
        }
        $coupon->delete();

        return response()->json(['message' => translate('Coupon_deleted_successfully')], 200);
    }

    public function check_coupon(Request $request): JsonResponse
    {
        // The till's own total, asked for as a figure before anything compares or divides it. `min_purchase` comes back from the database
        // as a string, and PHP 8 compares a non-numeric string with a numeric one as TEXT, so a posted `abc` sorted ABOVE '50.000...' and
        // cleared the minimum purchase; a coupon of a share then divided that word by a hundred, which is a TypeError and a 500.
        $validator = Validator::make($request->all(), [
            'code' => 'required',
            'order_amount' => ['required', 'numeric', 'min:0'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $seller = $request->seller;
        $user_id = $request->user_id;
        // The answer says something about the customer at the counter, so it is given for one this shop's till may sell to (A2-10).
        if (!app(TillCustomers::class)->maySellTo(customerId: $user_id, sellerId: $seller->id)) {
            return response()->json(['message' => translate('coupon_invalid')], 202);
        }
        if ($user_id != 0) {
            // The one usage count (I1-14): this customer's OWN orders, one use per checkout rather than one per order row, and the
            // redemption ledger's own figure where that is in use. The query it replaces counted by `customer_id` alone -- a guest id
            // comes from `guest_users`' own counter and starts at 1 as the customers' does, so a stranger's guest order spent this
            // customer's allowance -- and counted order ROWS, so one multi-vendor checkout spent three of them. Its
            // `customer_type = 'customer'` looked like the guest filter and was not one: every writer of that column
            // (OrderManager, OrderService, ChannelOrderMaterializer, the seller's own POS) writes that same word for a guest order too.
            $couponLimit = OrderManager::countCouponUses(customerId: $user_id, couponCode: $request['code']);

            $coupon = Coupon::where(['code' => $request['code'], 'coupon_bearer' => 'seller'])
                ->where('limit', '>', $couponLimit)
                ->where('status', '=', 1)
                ->where('expire_date', '>=', Carbon::today())
                ->where('start_date', '<=', Carbon::today())
                ->first();
        } else {
            $coupon = Coupon::where(['code' => $request->code, 'coupon_bearer' => 'seller'])
                ->where('expire_date', '>=', Carbon::today())
                ->where('start_date', '<=', Carbon::today())
                ->where('status', 1)
                ->first();
        }

        if (!$coupon || $coupon->coupon_type == 'free_delivery' || $coupon->coupon_type == 'first_order') {
            return response()->json(['message' => translate('coupon_invalid')], 202);
        }

        if (($coupon->seller_id == '0' || $coupon->seller_id == $seller->id) && ($coupon->customer_id == '0' || $coupon->customer_id == $user_id)) {
            if ($request->order_amount < $coupon->min_purchase) {
                return response()->json(['message' => translate('Does_not_satisfy_minimum_purchase_amount')], 202);
            } else {
                $discount = CouponDiscount::of(
                    eligibleTotal: $request->order_amount,
                    discountType: $coupon->discount_type,
                    figure: $coupon->discount,
                    maximumDiscount: $coupon->max_discount,
                );

                $data = ['coupon_discount_amount' => $discount];

                return response()->json($data, 200);
            }
        }
        return response()->json(['message' => translate('coupon_invalid')], 202);
    }

    public function customers(Request $request): JsonResponse
    {
        $mayServe = app(CustomersASellerMayServe::class);
        $customers = User::when($request['name'], function ($query) use ($request) {
            // One condition of its own, so that a name found narrows the list and never widens the conditions beside it.
            $query->where(function ($query) use ($request) {
                $name_array = explode(' ', $request->name);
                foreach ($name_array as $name) {
                    $query->orWhere('f_name', 'like', "%{$name}%")
                        ->orWhere('l_name', 'like', "%{$name}%");
                }
            });
        })
            ->whereNotNull(['f_name', 'l_name', 'phone'])
            ->whereNotIn('id', [0])
            ->tap(fn (Builder $query) => $mayServe->narrow(customers: $query, sellerId: $mayServe->apiSeller($request)))
            ->take(10)
            ->get();

        // The same seven fields the POS lookup names, from the same resource and read by the same model in the seller app
        // (`lib/features/pos/domain/models/customer_model.dart`, which both pickers decode): this answered `->toArray()`, which is every
        // column of a customer the model does not hide -- their address, postcode, referral codes, verification flags, temporary token and
        // loyalty points -- to a seller picking who a coupon is for.
        $customers = PosCustomerResource::collection($customers)->resolve();

        $customer_add = array(
            array('id' => 0, 'f_name' => 'All', 'l_name' => 'Customer')
        );
        array_splice($customers, 0, 0, $customer_add);

        $data = array(
            'customers' => $customers
        );
        return response()->json($data, 200);
    }

    // seller_id 0 addresses every vendor, so such a coupon is never the vendor's own to edit or switch.
    private function findOwnCoupon(int|string $sellerId, int|string|null $id): ?Coupon
    {
        return Coupon::where(['added_by' => 'seller', 'coupon_bearer' => 'seller', 'seller_id' => $sellerId])->find($id);
    }

}
