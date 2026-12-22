<?php

namespace App\Http\Controllers\Admin\Promotion;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Contracts\Repositories\StockClearanceSetupRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Middleware\ScopePromotionsToStaffCountries;
use App\Models\StockClearanceSetup;
use App\Services\Storefront\ClearanceSaleMarkets;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ClearanceSaleVendorOfferController extends BaseController
{
    public function __construct(
        private readonly ShopRepositoryInterface                $shopRepo,
        private readonly StockClearanceSetupRepositoryInterface $stockClearanceSetupRepo,
        private readonly BusinessSettingRepositoryInterface     $businessSettingRepo,
        private readonly ClearanceSaleMarkets                   $clearanceSaleMarkets,
    )
    {
        // Slice 4 of the staff country scopes (GCC-14c, a:234): a clearance sale is changed by staff of every market it runs in, and the
        // switch over all of them by staff of every market there is. Inert while the switch is off.
        $this->middleware(ScopePromotionsToStaffCountries::class);
    }

    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $clearanceConfig = $this->stockClearanceSetupRepo->getFirstWhere(params: ['setup_by' => 'vendor', 'user_id' => auth('seller')->id()]);
        $allVendorList = $this->stockClearanceSetupRepo->getListWhere(
            filters: [
                'setup_by' => 'vendor',
                'is_active' => 1,
                'show_in_homepage_once' => 0,
                'duration_start_date' => Carbon::now(),
                'duration_end_date' => Carbon::now(),
            ],
            relations: ['seller', 'products'],
            dataLimit: 'all'
        );

        $vendorList = $this->stockClearanceSetupRepo->getListWhere(
            filters: [
                'setup_by' => 'vendor',
                'show_in_homepage_once' => 1,
                'is_active' => 1,
                'duration_start_date' => Carbon::now(),
                'duration_end_date' => Carbon::now(),
            ],
            relations: ['seller', 'products'],
            dataLimit: 'all'
        );
        $allVendorList = $this->getProcessVendorList(vendors: $this->theOnesTheyMayAdd(sales: $allVendorList));
        $vendorList = $this->getProcessVendorList(vendors: $this->clearanceSaleMarkets->listedFor(promotions: $vendorList));
        $promotionMarkets = $this->clearanceSaleMarkets;

        return view('admin-views.deal.clearance-sale.vendor-offers', compact('vendorList', 'allVendorList', 'clearanceConfig', 'promotionMarkets'));
    }

    /** Putting a shop's sale on the home page changes the sale, so the picker offers the ones this employee may change. */
    private function theOnesTheyMayAdd(Collection $sales): Collection
    {
        return $sales->filter(fn (StockClearanceSetup $sale): bool => $this->clearanceSaleMarkets->mayChange(promotion: $sale))->values();
    }

    public function getProcessVendorList(object|array|null $vendors)
    {
        return $vendors->map(function ($vendor) {
            $productReviews = $vendor?->seller?->pluck('reviews')->collapse();
            $vendor->products_count = $vendor?->products?->count() ?? 0;
            if ($productReviews) {
                $vendor->average_rating = $productReviews->avg('rating') ?? 0;
                $vendor->review_count = $productReviews->count();
            }
            return $vendor;
        });
    }

    public function getSearchedVendorsView(Request $request): JsonResponse
    {
        $searchValue = $request['searchValue'] ?? null;
        $allVendorList = $this->stockClearanceSetupRepo->getListWhere(
            searchValue: $searchValue,
            filters: [
                'setup_by' => 'vendor',
                'is_active' => 1,
                'show_in_homepage_once' => 0,
                'duration_start_date' => Carbon::now(),
                'duration_end_date' => Carbon::now(),
            ],
            relations: ['products', 'shop' => function ($query) {
                return $query->with(['products' => function ($query) {
                    return $query->active()->with('reviews', function ($query) {
                        $query->active();
                    });
                }]);
            }],
            dataLimit: 'all'
        );
        $allVendorList = $this->getProcessVendorList(vendors: $this->theOnesTheyMayAdd(sales: $allVendorList));
        return response()->json([
            'result' => view('admin-views.deal.clearance-sale.partials._search-vendor', compact('allVendorList'))->render(),
        ]);
    }

    public function updateVendorOfferStatus(Request $request): JsonResponse
    {
        $this->businessSettingRepo->updateOrInsert(type: 'stock_clearance_vendor_offer_in_homepage',
            value: $request->get('homepage-status', 0));
        return response()->json([
            'status' => true,
            'message' => translate('vendor_offer_status_updated_successfully')
        ]);
    }

    public function addClearanceVendorProduct(Request $request): JsonResponse
    {
        $status = true;
        $message = translate('vendor_added_successfully');

        $stockClearanceSetUp = $this->stockClearanceSetupRepo->getFirstWhere(params: ['shop_id' => $request['shopId']]);
        if($stockClearanceSetUp['show_in_homepage_once']) {
                $status = false;
                $message = translate('vendor_already_exists');
        }

        $dataArray = [
            'show_in_homepage' => 1,
            'show_in_homepage_once' => 1
        ];

        $this->stockClearanceSetupRepo->update(id: $stockClearanceSetUp['id'], data: $dataArray);

        return response()->json([
            'status' => $status,
            'message' => $message
        ]);
    }

    public function updateVendorStatus(Request $request): JsonResponse
    {
        $this->stockClearanceSetupRepo->update(id: $request['id'], data: ['show_in_homepage' => $request->get('status', 0)]);
        return response()->json([
            'status' => true,
            'message' => translate('vendor_status_successfully')
        ]);
    }

    /** The sale is the one the address names, which is the one the employee's markets were judged by. */
    public function deleteVendorOffer(string|int $id): RedirectResponse
    {
        $this->stockClearanceSetupRepo->update(id: $id, data: ['show_in_homepage_once' => 0]);
        ToastMagic::success(translate('Vendor_deleted_successfully'));
        return back();
    }


}
