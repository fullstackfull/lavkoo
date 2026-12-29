<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\PagedList;
use App\Exports\CouponListExport;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeCouponsToStaffCountries;
use App\Http\Requests\Admin\CouponAddRequest;
use App\Http\Requests\Admin\CouponUpdateRequest;
use App\Models\Coupon;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponFigures;
use App\Services\Coupon\CouponsByTheirDays;
use App\Services\CouponService;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\PlatformOffers;
use App\Services\Panel\OrderOfAList;
use App\Services\Storefront\CouponCountry;
use App\Services\Staff\PickerChoices;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CouponController extends BaseController
{
    /**
     * @param CouponRepositoryInterface $couponRepo
     * @param VendorRepositoryInterface $vendorRepo
     */
    public function __construct(
        private readonly PickerChoices $pickerChoices,
        private readonly CouponRepositoryInterface   $couponRepo,
        private readonly VendorRepositoryInterface   $vendorRepo,
    )
    {
        // A coupon belongs to a market, so acting on one is an act in that market: an employee restricted to some countries may act only on
        // their own coupons, and a bulk list holding one of anybody else's is refused whole (G-11, StaffCouponRoutes).
        $this->middleware(ScopeCouponsToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        return $this->getAddListView(request: $request);
    }

    public function getAddListView(Request $request): View
    {
        $filters = ['added_by' => 'admin'];
        if ($request->filled('status')) {
            $filters['status'] = (int) $request['status'];
        }
        if (in_array(requestString('days'), CouponsByTheirDays::ALL, true)) {
            $filters['days'] = requestString('days');
        }
        $sorting = $this->orderOfTheCoupons(request: $request);
        $coupons = $this->couponRepo->getListWhere(orderBy: $sorting->orderBy(otherwise: []), searchValue: requestString('searchValue') ?: null, filters: $filters, dataLimit: PagedList::sizeOrTheShopsDefault());
        $customers = $this->pickerChoices->customers(request: request(), everybody: ['id' => 0, 'text' => translate('All_Customer')]);
        $ofThePlatform = Coupon::query()->where('added_by', 'admin');

        return view('admin-views.coupon.add-new', [
            'coupons' => $coupons,
            'customers' => $customers,
            'howMany' => CouponsByTheirDays::count(coupons: $ofThePlatform),
            'endingFirst' => CouponsByTheirDays::endingFirst(coupons: $ofThePlatform),
            'sorting' => $sorting,
        ]);
    }

    private function orderOfTheCoupons(Request $request): OrderOfAList
    {
        return OrderOfAList::asked(request: $request, columns: ['used' => ['order_count', OrderOfAList::FIGURES], 'ends' => ['expire_date', OrderOfAList::LAST_DAYS]]);
    }

    /** Which shops agreed to pay a part of the platform's discounts. Read only: an answer is the shop's own to give, in its panel or its app. */
    public function agreements(PlatformOffers $offers): View
    {
        abort_unless(DiscountAgreements::areKept(), 404);

        return view('admin-views.coupon.agreements', [
            'offers' => $offers->withTheAnswersOfTheShops(),
            'standing' => $offers->standing(),
            'history' => $offers->historyOfTheAnswers(),
        ]);
    }

    public function add(CouponAddRequest $request, CouponService $couponService): JsonResponse
    {
        try {
            // Both questions a coupon's figures answer, where this screen asked only the first and the vendor panel's twin asked both:
            // a percentage of a hundred or more was written here and nowhere else refused ({@see CouponFigures}).
            $refusal = CouponFigures::refusalFor(
                discountType: $request['discount_type'],
                discount: $request['discount'],
                minimumPurchase: $request['min_purchase'],
            );

            if ($refusal !== null) {
                return response()->json([
                    'status' => 0,
                    'message' => translate($refusal)
                ]);
            }
            $data = $couponService->getAddData(request: $request);
            $this->couponRepo->add(data: $data);
            return response()->json([
                'status' => 1,
                'redirect_url' => route('admin.coupon.add'),
                'message' => translate('coupon_added_successfully')
            ]);
        }catch (Exception $e){
            report($e);

            return response()->json([
                'status' => 0,
                'message' => translate('something_went_wrong')
            ]);
        }
    }

    public function getUpdateView(string|int $id): View|RedirectResponse
    {
        $sellers = $this->vendorRepo->getListWhere(filters: ['status' => 'approved'], relations: ['shop'], dataLimit: 'all');

        // Under the filter the rest of this screen reads: the list, the export, the quick view and the bulk switch have always asked `added_by` =
        // 'admin', and without it here the edit form opened a vendor's coupon by its number and filled the fields of a row the save then rewrote.
        $coupon = $this->couponRepo->getFirstWhere(params: ['id' => $id, 'added_by' => 'admin']);
        if (!$coupon) {
            ToastMagic::error(translate('invalid_coupon'));
            return redirect()->route('admin.coupon.add');
        }

        // A form fills its fields in the money in force and saves what they hold, so a coupon whose storefront has lost the currency its
        // amounts were typed in is not opened at all: the three numbers would be read, shown and saved as the platform's own money.
        if (!CouponCountry::isInItsOwnMoney(couponId: $id)) {
            ToastMagic::error(translate('the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited'));
            return redirect()->route('admin.coupon.add');
        }

        $customers = $this->pickerChoices->customers(request: request(), chosen: $coupon['customer_id'], everybody: ['id' => 0, 'text' => translate('All_Customer')]);

        return view('admin-views.coupon.edit', compact('coupon', 'customers', 'sellers'));
    }

    public function update(CouponUpdateRequest $request, string|int $id, CouponService $couponService): JsonResponse
    {
       try{
           // Whose coupon this is, before a figure is looked at or a row is touched. The write below is `where('id', $id)->update($data)`, which
           // rewrote a vendor's coupon from this screen by its number alone and matched nothing at all for a number with no row -- and answered
           // `coupon_updated_successfully` in both cases. The refusal is 200 with `status` 0, as the two below it are, because that is the only
           // shape the form can show: promotion-management/coupon.js prints `response.message` on success and "Something went wrong!" on any
           // status but 200 and 422.
           if (!$this->couponRepo->getFirstWhere(params: ['id' => $id, 'added_by' => 'admin'])) {
               return response()->json([
                   'status' => 0,
                   'message' => translate('invalid_coupon')
               ]);
           }

           // The same two questions as the add screen above, and the same one was missing here.
           $refusal = CouponFigures::refusalFor(
               discountType: $request['discount_type'],
               discount: $request['discount'],
               minimumPurchase: $request['min_purchase'],
           );

           if ($refusal !== null) {
               return response()->json([
                   'status' => 0,
                   'message' => translate($refusal)
               ]);
           }
           if (!CouponCountry::isInItsOwnMoney(couponId: $id)) {
               return response()->json([
                   'status' => 0,
                   'message' => translate('the_currency_of_this_storefront_is_not_active_so_the_amounts_of_this_coupon_cannot_be_edited')
               ]);
           }
           $data = $couponService->getUpdateData(request: $request);
           $this->couponRepo->update(id: $id, data: $data);
           return response()->json([
               'status' => 1,
               'message' => translate('coupon_updated_successfully'),
               'redirect_url' => route('admin.coupon.add')
           ]);
       }catch (Exception $e){
           report($e);

           return response()->json([
               'status' => 0,
               'message' => translate('something_went_wrong')
           ]);
       }

    }

    /**
     * The switch of the coupon list, which writes the one column.
     *
     * It wrote by number alone, so a number belonging to a vendor flipped that vendor's coupon from this screen -- against what bulkStatus() below
     * says of itself -- and a number with no row flipped nothing; both were answered `coupon_status_updated`. The screen itself is a GET form, so
     * its refusal is a toast and the way back; the `ajax()` arm, which no view in the tree reaches, answers 404 as the vendor twin does.
     *
     * The value written is the route's own `{status}` segment, taken as a parameter the way the vendor twin takes it. It was `$request->get('status',
     * 0)`, and `Request::get()` reads attributes, then query, then body -- Laravel writes route parameters into none of the three -- so the segment
     * was never read and `coupon/status/7/1` with no query disabled coupon 7 while its own URL said enable. (`$request['id']` read the id only
     * because `Request::__get` falls back to `route($key)`.) The screen hid it: the list builds the action with the new status in the path AND
     * submits a checkbox carrying 1 only when the coupon is being turned on, so for a real click the two always agreed. The route now bounds the
     * segment to `0|1`, as both vendor switches now do, so anything else is a router 404 before this runs and no unbounded value reaches the column.
     */
    public function updateStatus(Request $request, string|int $id, string|int $status): JsonResponse|RedirectResponse
    {
        if (!$this->couponRepo->getFirstWhere(params: ['id' => $id, 'added_by' => 'admin'])) {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0,
                    'message' => translate('invalid_coupon')
                ], 404);
            }
            ToastMagic::error(translate('invalid_coupon'));
            return back();
        }

        $this->couponRepo->update(id: $id, data: ['status' => $status]);
        if ($request->ajax()) {
            return response()->json([
                'status' => 1,
                'message' => translate('coupon_status_updated')
            ]);
        }
        ToastMagic::success(translate('coupon_status_updated'));
        return back();
    }

    /**
     * Enable or disable several coupons at once. Scoped to admin coupons the
     * same way delete() and quickView() are, so vendor coupons cannot be
     * flipped from this screen no matter what ids arrive.
     */
    public function bulkStatus(Request $request): JsonResponse
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
            'status' => 'required|in:0,1',
        ]);

        $updated = 0;
        foreach ($request['ids'] as $id) {
            $coupon = $this->couponRepo->getFirstWhere(params: ['id' => $id, 'added_by' => 'admin']);
            if ($coupon) {
                $this->couponRepo->update(id: $id, data: ['status' => (int) $request['status']]);
                $updated++;
            }
        }

        return response()->json([
            'status' => 1,
            'updated' => $updated,
            'message' => translate('coupon_status_updated'),
        ]);
    }

    /**
     * The one screen that shows a coupon's spend against the budget it was given (I1-14).
     *
     * `CouponAllowance::spendOf()` answers null for every coupon while `gcc.coupons.limits.enabled` is off, for a coupon with no budget,
     * and until the cap, budget and redemption migrations have run -- so the markup is byte for byte what it was in all three cases, which
     * is every installation as this ships. It writes its own figures in the money of the coupon's own storefront, as every other amount on
     * this screen does.
     */
    public function quickView(Request $request): JsonResponse
    {
        $coupon = $this->couponRepo->getFirstWhere(params: ['id' => $request['id'], 'added_by' => 'admin']);
        abort_if($coupon === null, 404);
        $spend = CouponAllowance::spendOf($coupon);

        return response()->json([
            'view' => CouponCountry::inMoneyOf(coupon: $coupon, callback: fn (): string => view('admin-views.coupon.details-quick-view', ['coupon' => $coupon, 'spend' => $spend])->render()),
        ]);
    }

    /**
     * The one single-coupon write that already asked whose coupon it was. What it did not do was say when nothing matched: a vendor's coupon and a
     * number with no row behind it were both answered `Coupon_deleted_successfully`, with the list coming back unchanged.
     */
    public function delete(string|int $id): RedirectResponse
    {
        if (!$this->couponRepo->getFirstWhere(params: ['id' => $id, 'added_by' => 'admin'])) {
            ToastMagic::error(translate('invalid_coupon'));
            return redirect()->back();
        }

        $this->couponRepo->delete(params: ['id' => $id, 'added_by' => 'admin']);
        ToastMagic::success(translate('Coupon_deleted_successfully'));
        return redirect()->back();
    }

    public function getVendorList(Request $request): JsonResponse
    {
        $sellers = $this->vendorRepo->getListWhere(filters: ['status' => 'approved'], relations: ['shop'], dataLimit: 'all');
        $output = '<option value="" disabled selected>' . translate('select_vendor') . '</option><option value="0">' . translate('all_vendor') . '</option>';
        $output .= $request['coupon_bearer'] == 'inhouse' ? '<option value="inhouse">' . getInHouseShopConfig(key:'name') . '</option>' : '';
        foreach ($sellers as $seller) {
            if ($seller?->shop) {
                $output .= '<option value="' . $seller->id . '">' . $seller->shop->name . '</option>';
            }
        }
        return response()->json($output);
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $coupons = $this->couponRepo->getListWhere(orderBy: $this->orderOfTheCoupons(request: $request)->orderBy(otherwise: []), searchValue: requestString('searchValue') ?: null, filters: ['added_by' => 'admin'], dataLimit: 'all');
        return Excel::download(new CouponListExport([
            'coupon' => $coupons,
            'search' => $request['searchValue'],
        ]), 'Coupon-list.xlsx'
        );
    }

}
