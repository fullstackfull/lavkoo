<?php

namespace App\Http\Controllers\Vendor\Coupon;

use App\Contracts\Repositories\CouponRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Enums\PagedList;
use App\Enums\ViewPaths\Vendor\Coupon;
use App\Exports\CouponListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Vendor\CouponRequest;
use App\Http\Requests\Vendor\CouponUpdateRequest;
use App\Services\Coupon\CouponsOfAShop;
use App\Services\CouponService;
use App\Services\Marketplace\CustomersASellerMayServe;
use App\Services\Marketplace\SellerMarketScope;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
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


    /**
     * @param object $request
     * @return View
     */
    public function getAddListView(object $request): View
    {
        $vendorId = auth('seller')->id();
        $searchValue = $request['searchValue'];
        $coupons = $this->couponRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: $searchValue,
            filters: ['added_by' => 'seller', 'vendorId' => $vendorId],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $customers = $this->customersOfTheForm();
        $platformCoupons = CouponsOfAShop::ofThePlatform(sellerId: $vendorId);
        return view(Coupon::INDEX[VIEW], compact('coupons', 'customers', 'searchValue', 'platformCoupons'));
    }

    /**
     * @param CouponRequest $request
     * @param CouponService $couponService
     * @return RedirectResponse
     * @function add  is the adding request data to coupon table
     */
    public function add(CouponRequest $request, CouponService $couponService, SellerMarketScope $sellerMarkets): RedirectResponse
    {
        $noMarket = $sellerMarkets->whyItMayNotCreateInAMarket(whenSeveralAndNoneNamed: 'name_the_market_this_belongs_to_your_account_works_in_more_than_one');
        if ($noMarket !== null) {
            ToastMagic::error(SellerMarketScope::refusalInWords($noMarket));
            return redirect()->back()->withInput();
        }
        if (!$couponService->checkConditions(request: $request)) {
            return redirect()->back()->withInput();
        }
        if (!$couponService->namesACustomerOfTheShop(request: $request, sellerId: auth('seller')->id())) {
            ToastMagic::error(translate('no_customer_found'));
            return redirect()->back()->withInput();
        }
        // Which storefront offers it, stamped on the way in exactly as the admin's own add does (i:285). Only the add: a coupon's
        // country never changes, so `update()` below leaves it alone, as the admin's getUpdateData() leaves it alone.
        $this->couponRepo->add($couponService->getCouponData(request: $request, addedBy: 'seller') + $sellerMarkets->newCouponAttributes());
        ToastMagic::success(translate('coupon_added_successfully'));
        return redirect()->back();
    }

    /**
     * @param string|int $id
     * @return View
     * @function getUpdateView is the update view
     */
    public function getUpdateView(string|int $id): View
    {
        // Scope to the owning seller — an unscoped lookup let a seller open/edit another vendor's coupon.
        $coupon = $this->getOwnCoupon(id: $id);
        abort_if(!$coupon, 404);
        $customers = $this->customersOfTheForm(coupon: $coupon);
        return view(Coupon::UPDATE[VIEW], compact('coupon', 'customers'));
    }

    /**
     * @param CouponUpdateRequest $request
     * @param CouponService $couponService
     * @param string|int $id
     * @return RedirectResponse
     * @function update is the update the coupon table
     */
    public function update(CouponUpdateRequest $request, string|int $id, CouponService $couponService): RedirectResponse
    {
        if (!$couponService->checkConditions(request: $request)) {
            return redirect()->back()->withInput();
        }
        // Confirm ownership before updating — an unscoped update let a seller rewrite another vendor's coupon.
        $coupon = $this->getOwnCoupon(id: $id);
        if (!$coupon) {
            ToastMagic::error(translate('coupon_not_found'));
            return redirect()->route(Coupon::INDEX[ROUTE]);
        }
        if (!$couponService->namesACustomerOfTheShop(request: $request, sellerId: auth('seller')->id(), coupon: $coupon)) {
            ToastMagic::error(translate('no_customer_found'));
            return redirect()->back()->withInput();
        }
        $this->couponRepo->update(id: $id, data: $couponService->getCouponData(request: $request, addedBy: 'seller'));
        ToastMagic::success(translate('coupon_update_successfully'));
        return redirect()->route(Coupon::INDEX[ROUTE]);
    }

    /**
     * @param string|int $id
     * @param string|int $status
     * @return JsonResponse
     * @function updateStatus ,update the coupon status
     *
     */
    public function updateStatus(string|int $id, string|int $status): JsonResponse
    {
        // Scope to the owning seller — an unscoped lookup let a seller toggle another vendor's coupon.
        $coupon = $this->couponRepo->getFirstWhere(['id' => $id] + CouponsOfAShop::whatMakesOneItsOwn(sellerId: auth('seller')->id()));
        if (!$coupon) {
            return response()->json(['status' => 0, 'message' => translate('coupon_not_found')], 404);
        }
        $this->couponRepo->update(id: $coupon['id'], data: ['status' => $status]);
        return response()->json([
            'status' => 1,
            'message' => translate('coupon_status_updated_successfully')
        ]);
    }

    /**
     * @param string|int $id
     * @return RedirectResponse
     * @function delete,delete coupon from coupon table
     */
    public function delete(string|int $id): RedirectResponse
    {
        $coupon = $this->couponRepo->getFirstWhere(['added_by' => 'seller', 'coupon_bearer' => 'seller', 'id' => $id]);
        if ($coupon && in_array(needle: $coupon['seller_id'], haystack: CouponsOfAShop::areKeptApart() ? [auth('seller')->id()] : [auth('seller')->id(), 0], strict: true)) {
            $this->couponRepo->delete(params: ['id' => $id]);
            ToastMagic::success(translate('Coupon_deleted_successfully'));
        } else {
            ToastMagic::warning(translate('coupon_not_found'));
        }
        return redirect()->back();
    }


    /**
     * @param Request $request
     * @return JsonResponse
     * @function getQuickView showing quick view of coupon details
     */
    public function getQuickView(Request $request): JsonResponse
    {
        $coupon = $this->getListedCoupon(id: $request['id']);
        if (!$coupon) {
            return response()->json(data: ['status' => 0, 'message' => translate('coupon_not_found')], status: 404);
        }
        return response()->json([
            'view' => view(Coupon::QUICK_VIEW[VIEW], compact('coupon'))->render(),
        ]);
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $vendorId = auth('seller')->id();
        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $vendorId]);
        $coupons = $this->couponRepo->getListWhere(orderBy: ['id' => 'desc'], searchValue: requestString('searchValue') ?: null, filters: ['added_by' => 'seller', 'vendorId' => $vendorId], dataLimit: 'all');
        return Excel::download(new CouponListExport([
            'data-from' => 'vendor',
            'vendor' => $vendor,
            'coupon' => $coupons,
            'search' => $request['searchValue'],
        ]), 'Coupon-list.xlsx'
        );
    }

    /** Who a coupon may be made for: the customers this shop may be shown, and the one the coupon names already, by a masked name. */
    private function customersOfTheForm(?Model $coupon = null): Collection
    {
        $mayServe = app(CustomersASellerMayServe::class);
        $customers = $this->customerRepo->getListWhereNotIn(ids: [0], servedBySeller: $mayServe->panelSeller());
        $chosenId = (int) ($coupon['customer_id'] ?? 0);

        if ($chosenId === 0 || $customers->contains('id', $chosenId)) {
            return $customers;
        }

        $chosen = $this->customerRepo->getFirstWhere(params: ['id' => $chosenId]);

        return $chosen === null ? $customers : $customers->push($mayServe->withOnlyAMaskedName(customer: $chosen));
    }

    /**
     * A coupon this vendor may EDIT: its own alone. seller_id 0 addresses every vendor, so a platform coupon is never one vendor's to change.
     * One the vendor added and the platform pays for is edited here only while the two are not kept apart ({@see CouponsOfAShop}).
     */
    private function getOwnCoupon(string|int|null $id): ?Model
    {
        $own = CouponsOfAShop::whatMakesOneItsOwn(sellerId: auth('seller')->id());
        if (!CouponsOfAShop::areKeptApart()) {
            unset($own['coupon_bearer']);
        }

        return $this->couponRepo->getFirstWhere(['id' => $id] + $own);
    }

    /** A coupon this vendor may READ: the set the list and the export show, so that a listed coupon opens instead of answering 404. */
    private function getListedCoupon(string|int|null $id): ?Model
    {
        return $this->couponRepo->getListWhere(
            filters: ['added_by' => 'seller', 'vendorId' => auth('seller')->id(), 'id' => $id],
            dataLimit: 'all'
        )->first();
    }
}
