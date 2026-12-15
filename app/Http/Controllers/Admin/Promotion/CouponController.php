<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\PagedList;
use App\Exports\CouponListExport;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopeCouponsToStaffCountries;
use App\Http\Requests\Admin\CouponAddRequest;
use App\Http\Requests\Admin\CouponUpdateRequest;
use App\Services\Coupon\CouponAllowance;
use App\Services\Coupon\CouponFigures;
use App\Services\CouponService;
use App\Services\Storefront\CouponCountry;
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
     * @param CustomerRepositoryInterface $customerRepo
     * @param VendorRepositoryInterface $vendorRepo
     */
    public function __construct(
        private readonly CouponRepositoryInterface   $couponRepo,
        private readonly CustomerRepositoryInterface $customerRepo,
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
        $coupons = $this->couponRepo->getListWhere(searchValue: requestString('searchValue') ?: null, filters: $filters, dataLimit: PagedList::sizeOrTheShopsDefault());
        $customers = $this->customerRepo->getListWhereNotIn([0]);
        return view('admin-views.coupon.add-new', compact('coupons', 'customers'));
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
            return response()->json([
                'status' => 0,
                'message' => translate($e->getMessage())
            ]);
        }
    }

    public function getUpdateView(string|int $id): View|RedirectResponse
    {
        $sellers = $this->vendorRepo->getListWhere(filters: ['status' => 'approved'], relations: ['shop'], dataLimit: 'all');
        $customers = $this->customerRepo->getListWhereNotIn([0]);
        $coupon = $this->couponRepo->getFirstWhere(['id' => $id]);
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

        return view('admin-views.coupon.edit', compact('coupon', 'customers', 'sellers'));
    }

    public function update(CouponUpdateRequest $request, string|int $id, CouponService $couponService): JsonResponse
    {
       try{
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
           return response()->json([
               'status' => 0,
               'message' => translate($e->getMessage()),
           ]);
       }

    }

    public function updateStatus(Request $request): JsonResponse|RedirectResponse
    {
        $this->couponRepo->update(id: $request['id'], data: ['status' => $request->get('status', 0)]);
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
        $spend = CouponAllowance::spendOf($coupon);

        return response()->json([
            'view' => CouponCountry::inMoneyOf(coupon: $coupon, callback: fn (): string => view('admin-views.coupon.details-quick-view', ['coupon' => $coupon, 'spend' => $spend])->render()),
        ]);
    }

    public function delete(string|int $id): RedirectResponse
    {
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
        $coupons = $this->couponRepo->getListWhere(searchValue: requestString('searchValue') ?: null, filters: ['added_by' => 'admin'], dataLimit: 'all');
        return Excel::download(new CouponListExport([
            'coupon' => $coupons,
            'search' => $request['searchValue'],
        ]), 'Coupon-list.xlsx'
        );
    }

}
