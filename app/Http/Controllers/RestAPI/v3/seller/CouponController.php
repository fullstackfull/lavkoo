<?php

namespace App\Http\Controllers\RestAPI\v3\seller;

use App\Enums\PagedList;
use App\Http\Controllers\Controller;
use App\Http\Resources\Seller\PosCustomerResource;
use App\Models\Coupon;
use App\Models\User;
use App\Services\Coupon\CouponFigures;
use App\Services\Coupon\CouponsOfAShop;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\CouponService;
use App\Services\Pos\SellerAppTillCoupon;
use App\Services\Storefront\CouponCountry;
use App\Utils\Convert;
use App\Services\Money\TheStoresExchangeRate;
use App\Services\Pos\TillCustomers;
use App\Utils\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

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
        $coupons = CouponsOfAShop::narrowToItsList(coupons: Coupon::query(), sellerId: $seller->id)
            ->tap(fn (Builder $ofTheShop): Builder => $this->markets->narrowRowsOfAMarketOrTheDefault($ofTheShop))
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
        if (CouponsOfAShop::areKeptApart()) {
            // What the server will do with each row, so that no build of the app keeps a copy of the rule.
            $coupons->getCollection()->each(static fn (Coupon $coupon) => $coupon->setAttribute('may_change', true));
            $data['platform_coupons'] = CouponsOfAShop::ofThePlatform(sellerId: $seller->id)
                ->each(static fn (Coupon $coupon) => $coupon->setAttribute('may_change', false));
        }

        return response()->json($data, 200);
    }

    public function store(Request $request): JsonResponse
    {
        $seller = $request->seller;
        $validator = Validator::make($request->all(), [
            'coupon_type' => ['required', Rule::in(CouponService::TYPES_A_SHOP_MAY_MAKE)],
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
            'coupon_type.in' => translate('a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only'),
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

        $noMarket = $this->markets->whyItMayNotCreateInAMarket(
            whenSeveralAndNoneNamed: 'name_the_market_this_belongs_to_your_account_works_in_more_than_one',
            theRowRecordsItsMarket: CouponCountry::isTracked(),
        );
        if ($noMarket !== null) {
            return response()->json(['message' => SellerMarketScope::refusalInWords($noMarket)], 403);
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
        $coupon->forceFill($this->markets->newCouponAttributes());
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
            'coupon_type' => ['required', Rule::in(CouponService::TYPES_A_SHOP_MAY_MAKE)],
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
            'coupon_type.in' => translate('a_shop_makes_a_coupon_for_a_purchase_or_for_free_delivery_only'),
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
        $coupon = CouponsOfAShop::areKeptApart()
            ? $this->findOwnCoupon(sellerId: $seller->id, id: $id)
            : $this->markets->narrowRowsOfAMarketOrTheDefault(Coupon::where(['added_by' => 'seller', 'coupon_bearer' => 'seller'])->whereIn('seller_id', [$seller->id, '0']))->find($id);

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

        // The answer says something about the customer at the counter, so it is given for one this shop's till may sell to (A2-10).
        if (!app(TillCustomers::class)->maySellTo(customerId: $request['user_id'], sellerId: $request->seller->id)) {
            return response()->json(['message' => translate('coupon_invalid')], 202);
        }

        $answer = SellerAppTillCoupon::atTheCounter(
            code: $request['code'],
            sellerId: $request->seller->id,
            customerId: $request->user_id,
            goodsTotal: $request->order_amount,
        );

        if ($answer->refusal !== null) {
            return response()->json(['message' => $answer->refusal], 202);
        }

        return response()->json(['coupon_discount_amount' => $answer->discount], 200);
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

    // seller_id 0 addresses every vendor, so such a coupon is never the vendor's own to edit or switch. Nor is one of a market the request was not granted.
    private function findOwnCoupon(int|string $sellerId, int|string|null $id): ?Coupon
    {
        return $this->markets->narrowRowsOfAMarketOrTheDefault(Coupon::where(CouponsOfAShop::whatMakesOneItsOwn(sellerId: $sellerId)))->find($id);
    }

}
