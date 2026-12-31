<?php

namespace App\Http\Controllers\Admin\Vendor;

use App\Contracts\Repositories\AdminRepositoryInterface;
use App\Contracts\Repositories\DeliveryCountryCodeRepositoryInterface;
use App\Contracts\Repositories\OrderEditHistoryRepositoryInterface;
use App\Enums\GlobalConstant;
use App\Enums\PagedList;
use App\Enums\SellerPushSubject;
use App\Http\Middleware\ScopeOrdersToStaffCountries;
use App\Http\Requests\Admin\VendorAddRequest;
use App\Models\Order;
use App\Models\VendorLedgerEntry;
use App\Services\AuditLogger;
use App\Services\DeliveryCountryCodeService;
use App\Services\Localization\AmountInWords;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\VendorLedger;
use App\Services\Money\WhatABalanceIsCountedIn;
use App\Services\Notification\SellerPhones;
use App\Services\OrderEditService;
use App\Services\OrderService;
use App\Services\Panel\MarketsOfTheReader;
use App\Services\Panel\OrderOfAList;
use App\Traits\OrderEditManager;
use Exception;
use App\Traits\CommonTrait;
use Illuminate\Support\Facades\Session;
use Illuminate\Http\Request;
use App\Services\ShopService;
use App\Services\Staff\SensitiveAdminAction;
use App\Traits\PaginatorTrait;
use App\Services\Storefront\MarketOfASettingsRow;
use App\Services\Reports\ReportWindow;
use App\Services\Vendor\MarketsOfTheShops;
use App\Services\Vendor\ShopsByTheirDoor;
use App\Services\Vendor\WhoWaitsForMoney;
use App\Services\VendorService;
use App\Services\Staff\PickerChoices;
use App\Exports\VendorListExport;
use Illuminate\Http\JsonResponse;
use App\Traits\EmailTemplateTrait;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Facades\Excel;
use App\Traits\PushNotificationTrait;
use Illuminate\Http\RedirectResponse;
use App\Exports\VendorOrderListExport;
use App\Exports\VendorWithdrawRequest;
use App\Events\VendorRegistrationEvent;
use App\Http\Controllers\BaseController;
use App\Models\Admin;
use App\Events\WithdrawStatusUpdateEvent;
use App\Models\Seller;
use App\Models\SellerWallet;
use App\Models\WithdrawRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use Modules\TaxModule\app\Traits\VatTaxManagement;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Contracts\Repositories\ReviewRepositoryInterface;
use App\Contracts\Repositories\VendorRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Enums\ExportFileNames\Admin\Vendor as VendorExport;
use App\Contracts\Repositories\DeliveryManRepositoryInterface;
use App\Contracts\Repositories\VendorWalletRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Contracts\Repositories\ShippingAddressRepositoryInterface;
use App\Contracts\Repositories\WithdrawRequestRepositoryInterface;
use App\Contracts\Repositories\OrderTransactionRepositoryInterface;
use App\Contracts\Repositories\StockClearanceSetupRepositoryInterface;
use App\Contracts\Repositories\StockClearanceProductRepositoryInterface;

class VendorController extends BaseController
{
    /** Statuses an administrator may give to one vendor or to many at once; one alone may also go back to `pending`. */
    private const STATUSES = ['approved', 'suspended', 'rejected'];

    /** Each id emails that vendor, so the cap stays low. */
    private const BULK_LIMIT = 50;

    use PaginatorTrait;
    use CommonTrait;
    use PushNotificationTrait;
    use EmailTemplateTrait;
    use VatTaxManagement;
    use OrderEditManager;

    public function __construct(
        private readonly PickerChoices $pickerChoices,
        private readonly VendorRepositoryInterface                $vendorRepo,
        private readonly OrderRepositoryInterface                 $orderRepo,
        private readonly ProductRepositoryInterface               $productRepo,
        private readonly ReviewRepositoryInterface                $reviewRepo,
        private readonly DeliveryManRepositoryInterface           $deliveryManRepo,
        private readonly OrderTransactionRepositoryInterface      $orderTransactionRepo,
        private readonly ShippingAddressRepositoryInterface       $shippingAddressRepo,
        private readonly DeliveryZipCodeRepositoryInterface       $deliveryZipCodeRepo,
        private readonly WithdrawRequestRepositoryInterface       $withdrawRequestRepo,
        private readonly VendorWalletRepositoryInterface          $vendorWalletRepo,
        private readonly ShopRepositoryInterface                  $shopRepo,
        private readonly VendorService                            $vendorService,
        private readonly ShopService                              $shopService,
        private readonly StockClearanceProductRepositoryInterface $stockClearanceProductRepo,
        private readonly StockClearanceSetupRepositoryInterface   $stockClearanceSetupRepo,
        private readonly AdminRepositoryInterface                 $adminRepo,
        private readonly DeliveryCountryCodeRepositoryInterface   $deliveryCountryCodeRepo,
        private readonly OrderEditService                         $orderEditService,
        private readonly OrderEditHistoryRepositoryInterface      $orderEditHistoryRepo,
        private readonly SensitiveAdminAction                     $sensitive,
        private readonly AuditLogger                              $audit,
        private readonly WhatABalanceIsCountedIn                  $countedIn,
        private readonly SellerPhones                             $sellerPhones,
        private readonly MarketsOfTheReader                       $marketsOfTheReader,
    )
    {
        $this->middleware(ScopeOrdersToStaffCountries::class);
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $orderBy = match (requestString('sort_by')) {
            'latest' => ['id' => 'desc'],
            'oldest' => ['id' => 'asc'],
            'most-favorite' => ['wishlist_count' => 'desc'],
            'orders_count' => ['orders_count' => 'desc'],
            default => ['waiting_first' => 'asc', 'id' => 'desc'],
        };
        $current_date = date('Y-m-d');
        $vendors = $this->vendorRepo->getListWhere(
            orderBy: $orderBy,
            searchValue: requestString('searchValue') ?: null,
            filters: ['door' => requestString('door')],
            relations: ['orders', 'product', 'shop', 'wallet'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $doors = ShopsByTheirDoor::count();
        $markets = app(MarketsOfTheShops::class)->of(sellerIds: $vendors->pluck('id'));

        return view('admin-views.vendor.index', compact('vendors', 'current_date', 'doors', 'markets'));
    }


    public function getAddView(Request $request): View
    {
        return view('admin-views.vendor.add-new-vendor');
    }

    public function add(VendorAddRequest $request): JsonResponse
    {

        if (Admin::masterAdminUsesEmail($request['email'])) {
            return response()->json([
                'error' => 1,
                'message' => translate('Email_already_exist_please_try_another_email'),
            ]);
        }
        $vendor = $this->vendorRepo->add(data: $this->vendorService->getAddData(request: $request, createdByAdmin: true));
        $this->shopRepo->add($this->shopService->getAddShopDataForRegistration(request: $request, vendorId: $vendor['id']));
        $this->vendorWalletRepo->add($this->vendorService->getInitialWalletData(vendorId: $vendor['id']));
        $data = [
            'vendorName' => $request['f_name'],
            'status' => 'pending',
            'subject' => translate('Vendor_Registration_Successfully_Completed'),
            'title' => translate('Vendor_Registration_Successfully_Completed'),
            'userType' => 'vendor',
            'templateName' => 'registration',
        ];
        try {
            event(new VendorRegistrationEvent(email: $request['email'], data: $data));
        } catch (Exception $e) {
        }
        return response()->json(['message' => translate('vendor_added_successfully')]);
    }

    /**
     * Approve, suspend or reject many vendors at once.
     *
     * Delegates to updateStatus() per vendor. That method picks a different email
     * template for each transition — a pending vendor being approved gets
     * "registration approved", an active one being suspended gets "account
     * suspended" — and the vendor model rotates the auth token on any change of
     * status so their session dies. None of that may be duplicated here.
     *
     * Its RedirectResponse is discarded: this endpoint answers with JSON, and the
     * per-vendor toasts it flashes are replaced by one aggregate result.
     */
    public function bulkUpdateStatus(Request $request): JsonResponse
    {
        $ids = array_values(array_unique(array_filter((array) $request->input('ids', []))));
        // Not cast: `status[]=x` would raise the warning this application turns into a throw,
        // so the allow-list below — which is the real check — would never run.
        $status = is_string($request->input('status')) ? $request->input('status') : '';

        if (empty($ids)) {
            return response()->json(['status' => 0, 'message' => translate('select_at_least_one_vendor')], 422);
        }
        if (!in_array($status, self::STATUSES, true)) {
            return response()->json(['status' => 0, 'message' => translate('unsupported_status')], 422);
        }
        if (count($ids) > self::BULK_LIMIT) {
            return response()->json([
                'status' => 0,
                'message' => translate('select_no_more_than') . ' ' . countOf(of: 'seller', count: self::BULK_LIMIT),
            ], 422);
        }

        $updated = 0;
        $skipped = [];

        foreach ($ids as $id) {
            try {
                $this->updateStatus(new Request(['id' => $id, 'status' => $status]));
                $updated++;
            } catch (\Throwable $exception) {
                report($exception);
                $skipped[] = ['id' => $id, 'reason' => translate('could_not_be_updated')];
            }
        }

        return response()->json([
            'status' => $updated > 0 ? 1 : 0,
            'updated' => $updated,
            'skipped' => $skipped,
            'message' => $updated > 0
                ? translate('vendors_updated') . ': ' . $updated
                : translate('no_vendors_could_be_updated'),
        ]);
    }

    public function updateStatus(Request $request): RedirectResponse
    {
        if (!in_array($request['status'], [...self::STATUSES, 'pending'], true)) {
            ToastMagic::error(translate('unsupported_status'));
            return back();
        }

        $vendor = $this->vendorRepo->getFirstWhere(params: ['id' => $request['id']]);
        if ($vendor?->status === Seller::MEMBER) {
            ToastMagic::error(translate('this_account_belongs_to_a_person_without_a_shop_and_cannot_be_approved_as_a_seller'));
            return back();
        }
        $this->vendorRepo->update(id: $request['id'], data: ['status' => $request['status']]);
        if ($request['status'] == "approved") {
            ToastMagic::success(translate('Vendor_has_been_approved_successfully'));
        } else if ($request['status'] == "rejected") {
            ToastMagic::info(translate('Vendor_has_been_rejected_successfully'));
        } else if ($request['status'] == "suspended") {
            ToastMagic::info(translate('Vendor_has_been_suspended_successfully'));
        }
        if ($vendor['status'] == 'pending') {
            if ($request['status'] == "approved") {
                $data = [
                    'vendorName' => $vendor['f_name'],
                    'status' => 'approved',
                    'subject' => translate('Vendor_Registration_Approved'),
                    'title' => translate('Vendor_Registration_Approved'),
                    'userType' => 'vendor',
                    'templateName' => 'registration-approved',
                ];
            } elseif ($request['status'] == "rejected") {
                $data = [
                    'vendorName' => $vendor['f_name'],
                    'status' => 'denied',
                    'subject' => translate('Vendor_Registration_Denied'),
                    'title' => translate('Vendor_Registration_Denied'),
                    'userType' => 'vendor',
                    'templateName' => 'registration-denied',
                ];
            }
        } else {
            if ($request['status'] == "suspended") {
                $data = [
                    'vendorName' => $vendor['f_name'],
                    'status' => 'suspended',
                    'subject' => translate('account_suspended'),
                    'title' => translate('account_suspended'),
                    'userType' => 'vendor',
                    'templateName' => 'account-suspended',
                ];
            } else {
                $data = [
                    'vendorName' => $vendor['f_name'],
                    'status' => 'approved',
                    'subject' => translate('Account_Activate'),
                    'title' => translate('Account_Activate'),
                    'userType' => 'vendor',
                    'templateName' => 'account-activation',
                ];
            }
        }
        event(new VendorRegistrationEvent(email: $vendor['email'], data: $data));
        return back();
    }

    public function exportList(Request $request): BinaryFileResponse
    {
        $vendors = $this->vendorRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['door' => requestString('door')],
            relations: ['orders', 'product', 'shop'],
            dataLimit: 'all'
        );

        $active = $vendors->where('status', 'approved')->count();
        $inactive = $vendors->where('status', '!=', 'approved')->count();
        $data = [
            'vendors' => $vendors,
            'search' => $request['searchValue'],
            'active' => $active,
            'inactive' => $inactive,
        ];
        return Excel::download(new VendorListExport($data), 'Seller-list.xlsx');
    }

    public function exportOrderList(Request $request, $vendorId): BinaryFileResponse
    {
        $shop = $this->shopRepo->getFirstWhere(params: ['seller_id' => $vendorId]);
        abort_if(boolean: is_null($shop), code: 404);
        $orders = $this->orderRepo->getListWhere(orderBy: $this->orderOfTheSales(request: $request, sellerId: $vendorId)->orderBy(), searchValue: requestString('searchValue') ?: null, filters: ['seller_id' => $vendorId, 'seller_is' => 'seller', 'order_status' => $request['order_status']], dataLimit: 'all');
        $statusArray = [
            'pending' => 0,
            'confirmed' => 0,
            'processing' => 0,
            'out_for_delivery' => 0,
            'delivered' => 0,
            'returned' => 0,
            'failed' => 0,
            'canceled' => 0,
        ];
        $orders?->map(function ($order) use (&$statusArray) { // Pass by reference using &
            if (isset($statusArray[$order->order_status])) {
                $statusArray[$order->order_status]++;
            }
        });
        $data = [
            'shop' => $shop,
            'statusArray' => $statusArray,
            'orders' => $orders,
        ];
        return Excel::download(new VendorOrderListExport($data), 'Order-List.xlsx');
    }

    public function updateSalesCommission(Request $request, $id): RedirectResponse
    {

        if ($request['status'] == 1 && $request['commission'] == null) {
            ToastMagic::error(translate('you_did_not_set_commission_percentage_field'));
            return back();
        }
        $this->vendorRepo->update(id: $id, data: ['sales_commission_percentage' => $request['commission_status'] == 1 ? $request['commission'] : null]);
        ToastMagic::success(translate('Commission_percentage_for_this_seller_has_been_updated'));
        return back();
    }

    public function getOrderDetailsView(string|int $id, DeliveryCountryCodeService $service, OrderService $orderService): View|RedirectResponse
    {
        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');
        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $companyName = getWebConfig(name: 'company_name');
        $companyWebLogo = getWebConfig(name: 'company_web_logo');

        $order = $this->orderRepo->getFirstWhere(
            params: ['id' => $id],
            relations: [
                'details.productAllStatus',
                'latestEditHistory',
                'verificationImages',
                'shipping',
                'seller.shop',
                'offlinePayments',
                'deliveryMan',
                'orderEditHistory' => fn($q) => $q->orderBy('id', 'desc'),
            ]
        );

        if (!$order) {
            ToastMagic::error(translate('Order_not_found'));
            return redirect()->route('admin.orders.list', ['status' => 'all']);
        }

        // The places the order's own market delivers to, whichever markets whoever is reading may see.
        $markets = app(MarketOfASettingsRow::class);
        $deliveryCountry = $markets->servedIn(rows: $this->deliveryCountryCodeRepo->getList(dataLimit: 'all'), table: 'delivery_country_codes', market: $order['storefront_country']);
        $countries = $countryRestrictStatus ? $service->getDeliveryCountryArray(deliveryCountryCodes: $deliveryCountry) : GlobalConstant::COUNTRIES;
        $zipCodes = $zipRestrictStatus
            ? $markets->servedIn(rows: $this->deliveryZipCodeRepo->getList(dataLimit: 'all'), table: 'delivery_zip_codes', market: $order['storefront_country'])
            : 0;

        if ($order['init_order_amount'] <= 0) {
            $this->orderRepo->updateWhere(
                params: ['id' => $id],
                data: ['init_order_amount' => $order['order_amount']]
            );
        }

        $physicalProduct = false;
        foreach ($order->details ?? [] as $orderDetail) {
            $orderDetailProduct = json_decode($orderDetail?->product_details, true);
            if (
                (isset($orderDetail?->product?->product_type) && $orderDetail->product->product_type === 'physical') ||
                (isset($orderDetailProduct['product_type']) && $orderDetailProduct['product_type'] === 'physical')
            ) {
                $physicalProduct = true;
                break;
            }
        }
        $whereNotIn = ['order_group_id' => ['def-order-group'], 'id' => [$order['id']]];
        $linkedOrders = $this->orderRepo->getListWhereNotIn(
            filters: ['order_group_id' => $order['order_group_id']],
            whereNotIn: $whereNotIn,
            dataLimit: 'all'
        );

        // The SHOP's own deliveries. `seller_id` alone is not a shop: every in-house order carries `seller_id` 1 (CartManager writes
        // `added_by == 'admin' ? 1 : $product->user_id`), which is also the id of the first registered vendor, so the two shops counted
        // each other's deliveries. `seller_is` is what tells a vendor's order from the store's.
        $totalDelivered = $this->orderRepo->getListWhereCount(filters: [
            'seller_is' => $order['seller_is'],
            'seller_id' => $order['seller_id'],
            'order_status' => 'delivered',
            'order_type' => 'default_type',
        ]);

        $sellerId = ($order['seller_is'] === 'seller' && $order['shipping_responsibility'] === 'sellerwise_shipping') ? $order['seller_id'] : 0;
        $deliveryMen = $this->deliveryManRepo->getListWhere(filters: ['is_active' => 1, 'seller_id' => $sellerId], dataLimit: 'all');
        $isOrderOnlyDigital = $orderService->getCheckIsOrderOnlyDigital(order: $order);
        $previousOrder = $this->orderRepo->getPreviousFirstOrderWhere(id: $id);
        $nextOrder = $this->orderRepo->getNextFirstOrderWhere(id: $id);
        $relations = [
            'brand',
            'category',
            'seller.shop',
        ];
        $allProductsList = $this->productRepo->getListWhere(
            filters: ['added_by' => 'in_house'],
            relations: $relations,
            dataLimit: 10
        );
        $isOrderEditable = $this->orderEditService->checkIsOrderEditable(order: $order, type: 'admin');
        Session::forget($this->orderEditService->getOrderEditSessionKey(orderId: $order['id']));

        $orderProductsSession = $this->orderEditService->getOrderEditSession(order: $order);
        $editOrderSummary = $this->generateEditOrderSummary(order: $order, editedOrder: ($orderProductsSession['product_list'] ?? []), data: [
            'edit_by' => 'admin',
            'edited_user_id' => auth()->guard('admin')->id(),
            'edited_user_name' => auth()->guard('admin')->user()->name,
        ]);

        $orderEditPaymentHistory = $this->orderEditHistoryRepo->getListWhere(
            filters: ['order_id' => $order['id']],
            dataLimit: 'all'
        );
        // The buyer's OWN orders (A2-10): counted by `customer_id` alone, a guest's order filed under the same id -- a guest checkout takes
        // its id from `guest_users`' own counter, whose floor is 1 as the customers' is -- was counted beside this buyer's name.
        $buyer = ['customer_id' => $order['customer_id'], 'is_guest' => $order['is_guest'] ?? 0];
        $orderCount = $order['order_type'] === 'default_type'
            ? $this->orderRepo->getListWhereCount(filters: $buyer)
            : $this->orderRepo->getListWhereCount(filters: $buyer + ['order_type' => 'POS']);

        $view = $order['order_type'] === 'default_type' ? 'admin-views.order.order-details' : 'admin-views.pos.order.order-details';

        return view($view, compact(
            'order', 'linkedOrders', 'deliveryMen', 'totalDelivered',
            'companyName', 'companyWebLogo', 'physicalProduct',
            'countryRestrictStatus', 'zipRestrictStatus', 'countries', 'zipCodes',
            'orderCount', 'isOrderOnlyDigital', 'previousOrder', 'nextOrder',
            'allProductsList', 'isOrderEditable', 'orderProductsSession',
            'editOrderSummary', 'orderEditPaymentHistory'
        ));
    }

    public function getView(Request $request, $id, $tab = null): View|RedirectResponse
    {
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && !$taxData['is_included'];
        $seller = $this->vendorRepo->getFirstWhere(
            params: ['id' => $id, 'withCount' => ['product', 'orders' => function ($query) use ($id) {
                $query->where(['seller_id' => $id, 'seller_is' => ($id == 0 ? 'admin' : 'seller')]);
            }]],
            relations: ['product' => function ($query) {
                return $query->with(['reviews', 'taxVats' => function ($query) {
                    return $query->with(['tax'])->wherehas('tax', function ($query) {
                        return $query->where('is_active', 1);
                    });
                }]);
            }]
        );

        if (!$seller) {
            return redirect()->route('admin.vendors.vendor-list');
        }
        $seller?->product?->map(function ($product) {
            $product['rating'] = $product?->reviews->pluck('rating')->sum();
            $product['rating_count'] = $product->reviews->count();
            $product['single_rating_5'] = 0;
            $product['single_rating_4'] = 0;
            $product['single_rating_3'] = 0;
            $product['single_rating_2'] = 0;
            $product['single_rating_1'] = 0;
            foreach ($product->reviews as $review) {
                $rating = $review->rating;
                if ($rating > 0) {
                    match ($rating) {
                        5 => $product->single_rating_5++,
                        4 => $product->single_rating_4++,
                        3 => $product->single_rating_3++,
                        2 => $product->single_rating_2++,
                        1 => $product->single_rating_1++,
                    };
                }
            }
        });
        $seller['single_rating_5'] = $seller?->product->pluck('single_rating_5')->sum();
        $seller['single_rating_4'] = $seller?->product->pluck('single_rating_4')->sum();
        $seller['single_rating_3'] = $seller?->product->pluck('single_rating_3')->sum();
        $seller['single_rating_2'] = $seller?->product->pluck('single_rating_2')->sum();
        $seller['single_rating_1'] = $seller?->product->pluck('single_rating_1')->sum();
        $seller['total_rating'] = $seller?->product->pluck('rating')->sum();
        $seller['rating_count'] = $seller->product->pluck('rating_count')->sum();
        $seller['average_rating'] = $seller['total_rating'] / ($seller['rating_count'] == 0 ? 1 : $seller['rating_count']);
        $seller['average_rating'] = $seller['total_rating'] / ($seller['rating_count'] == 0 ? 1 : $seller['rating_count']);

        if (!isset($seller)) {
            ToastMagic::error(translate('vendor_not_found_It_may_be_deleted'));
            return back();
        }

        if ($tab == 'order') {
            return $this->getOrderListTabView(request: $request, seller: $seller);
        } else if ($tab == 'product') {
            return $this->getProductListTabView(request: $request, seller: $seller);
        } else if ($tab == 'setting') {
            return $this->getSettingListTabView(request: $request, seller: $seller, id: $id);
        } else if ($tab == 'transaction') {
            return $this->getTransactionListTabView(request: $request, seller: $seller);
        } else if ($tab == 'review') {
            return $this->getReviewListTabView(request: $request, seller: $seller);
        } else if ($tab == 'clearance_sale') {
            return $this->getClearanceSaleTabView(request: $request, seller: $seller);
        }

        return view('admin-views.vendor.view', [
            'seller' => $seller,
            'walletMoney' => $this->countedIn->theWalletOfTheShop(sellerId: $seller['id']),
            'productWiseTax' => $productWiseTax,
            'sells' => app(MarketsOfTheShops::class)->of(sellerIds: [$seller['id']])[$seller['id']] ?? [],
        ]);
    }

    public function getOrderListTabView(Request $request, $seller): View
    {
        $sorting = $this->orderOfTheSales(request: $request, sellerId: $seller['id']);
        $orders = $this->orderRepo->getListWhere(
            orderBy: $sorting->orderBy(),
            searchValue: requestString('searchValue') ?: null,
            filters: ['seller_id' => $seller['id'], 'seller_is' => 'seller', 'order_type' => 'default_type', 'order_status' => $request['order_status']],
            relations: ['details', 'customer', 'seller.shop', 'orderEditHistory'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );

        $dateType = $request['date_type'];
        $paymentPaidStatus = $request['payment_status'] ?? [];
        $orderStatus = $request['order_current_status'] ?? [];

        $filters = [
            'filter' => $request['filter'] ?? 'all',
            'date_type' => $request['date_type'],
            'from' => $request['from'],
            'to' => $request['to'],
            'delivery_man_id' => $request['delivery_man_id'],
            'customer_id' => $request['customer_id'],
            'seller_id' => $seller['id'],
            'seller_is' => 'seller',
        ];
        $orderAmountSettlement = $request->input('order_amount_settlement', []);

        if (!empty($orderAmountSettlement)) {
            $filters['has_order_edit_settlement'] = $orderAmountSettlement;
        }

        $filterWhereIn = [];
        $filterWhereIn['order_type'] = ['default_type'];
        $filterWhereIn['payment_status'] = $paymentPaidStatus;
        $filterWhereIn['order_status'] = $orderStatus;

        $orderTypes = $request['order_types'] ?? [];
        if (!empty($orderTypes)) {
            $filterWhereIn['order_type'] = $orderTypes;
        }

        $statusCounts = $this->orderRepo->getStatusCounts(
            filters: $filters,
            whereIn: $filterWhereIn,
        );

        $allOrdersInfo = [
            'pending_order' => $statusCounts['pending'] ?? 0,
            'confirmed_order' => $statusCounts['confirmed'] ?? 0,
            'processing_order' => $statusCounts['processing'] ?? 0,
            'out_for_delivery_order' => $statusCounts['out_for_delivery'] ?? 0,
            'delivered_order' => $statusCounts['delivered'] ?? 0,
            'canceled_order' => $statusCounts['canceled'] ?? 0,
            'returned_order' => $statusCounts['returned'] ?? 0,
            'failed_order' => $statusCounts['failed'] ?? 0,
        ];

        return view('admin-views.vendor.view.order', compact('seller', 'orders', 'allOrdersInfo', 'sorting'));
    }

    private function orderOfTheSales(Request $request, int|string $sellerId, bool $areSettlements = false): OrderOfAList
    {
        $ordersOfTheShop = Order::query()->where(['seller_id' => $sellerId, 'seller_is' => 'seller']);
        $markets = $this->marketsOfTheReader->ofRows(rows: $ordersOfTheShop);
        $areOfOneMoney = $this->marketsOfTheReader->shareOneMoney(markets: $markets);

        return OrderOfAList::asked(request: $request, columns: [
            'number' => ['created_at', OrderOfAList::DAYS],
            'amount' => $areOfOneMoney ? ['order_amount', OrderOfAList::FIGURES] : null,
            'kept' => $areOfOneMoney && $areSettlements ? ['seller_amount', OrderOfAList::FIGURES] : null,
        ], byItself: '-number');
    }

    public function getProductListTabView(Request $request, $seller): View
    {
        $taxData = $this->getTaxSystemType();
        $productWiseTax = $taxData['productWiseTax'] && !$taxData['is_included'];

        $products = $this->productRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['seller_id' => $seller['id'], 'added_by' => 'seller'],
            relations: ['translations'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        return view('admin-views.vendor.view.product', [
            'seller' => $seller,
            'products' => $products,
            'productWiseTax' => $productWiseTax,
        ]);
    }

    public function getSettingListTabView(Request $request, $seller, $id): View
    {
        return view('admin-views.vendor.view.setting', compact('seller'));
    }

    public function updateSetting(Request $request, $id): RedirectResponse
    {
        if ($request->has('commission')) {
            request()->validate([
                'commission' => 'required|numeric|min:1',
            ]);
            if ($request['commission_status'] == 1 && $request['commission'] == null) {
                ToastMagic::error(translate('you_did_not_set_commission_percentage_field.'));
            } else {
                $this->vendorRepo->update(id: $id, data: ['sales_commission_percentage' => $request['commission_status'] == 1 ? $request['commission'] : null]);
                ToastMagic::success(translate('commission_percentage_for_this_vendor_has_been_updated.'));
            }
        }
        if ($request->has('gst')) {
            if ($request['gst_status'] == 1 && $request['gst'] == null) {
                ToastMagic::error(translate('you_did_not_set_GST_number_field.'));
            } else {
                $this->vendorRepo->update(id: $id, data: ['gst' => $request['gst_status'] == 1 ? $request['gst'] : null]);
                ToastMagic::success(translate('GST_number_for_this_vendor_has_been_updated.'));
            }
        }
        if ($request->has('seller_pos_update')) {
            $this->vendorRepo->update(id: $id, data: ['pos_status' => $request->get('seller_pos', 0)]);
            ToastMagic::success(translate('vendor_pos_permission_updated'));
        }
        return redirect()->back();
    }

    public function getTransactionListTabView(Request $request, $seller): View
    {
        $asksForDays = in_array(requestString('date_type'), ReportWindow::TYPES, true);
        $period = $asksForDays ? ReportWindow::make(type: requestString('date_type'), from: requestString('from'), to: requestString('to')) : null;
        $searchValue = requestString('searchValue') ?: null;
        $filters = array_filter([
            'seller_is' => 'seller',
            'seller_id' => $seller['id'],
            'status' => requestString('status') ?: 'all',
            'customer_id' => requestString('customer_id') ?: null,
            'created_between' => $period ? [$period->from, $period->to] : null,
        ]);
        $sorting = $this->orderOfTheSales(request: $request, sellerId: $seller['id'], areSettlements: true);
        $transactions = $this->orderTransactionRepo->getListWhere(
            orderBy: $sorting->orderBy(),
            searchValue: $searchValue,
            filters: $filters,
            relations: ['order.customer'],
            dataLimit: PagedList::sizeOrTheShopsDefault(),
        );

        $customers = $this->pickerChoices->customers(request: $request, chosen: $request['customer_id'], everybody: ['id' => 'all', 'text' => translate('All_Customer')]);

        return view('admin-views.vendor.view.transaction', [
            'seller' => $seller,
            'sorting' => $sorting,
            'transactions' => $transactions,
            'customers' => $customers,
            'period' => $period,
            'sums' => $this->orderTransactionRepo->getSumsByCurrency(searchValue: $searchValue, filters: $filters),
        ]);
    }

    public function getReviewListTabView(Request $request, $seller): View
    {
        if ($request->has('searchValue')) {
            $product_id = $this->productRepo->getListWhere(
                searchValue: requestString('searchValue') ?: null,
                filters: ['added_by' => 'seller', 'seller_id' => $seller['id']],
                dataLimit: 'all')->pluck('id')->toArray();
            $filtersBy = [
                'product_id' => !empty($product_id) ? $product_id : [0],
            ];

            $reviews = $this->reviewRepo->getListWhereIn(
                orderBy: ['id' => 'desc'],
                filters: ['added_by' => 'seller', 'product_user_id' => $seller['id']],
                whereInFilters: $filtersBy,
                relations: ['product.seller.shop', 'customer', 'reply'],
                nullFields: ['delivery_man_id'],
                dataLimit: PagedList::sizeOrTheShopsDefault());
        } else {
            $reviews = $this->reviewRepo->getListWhereIn(
                orderBy: ['id' => 'desc'],
                filters: ['added_by' => 'seller', 'product_user_id' => $seller['id']],
                relations: ['product.seller.shop', 'customer', 'reply'],
                dataLimit: PagedList::sizeOrTheShopsDefault());
        }
        return view('admin-views.vendor.view.review', [
            'seller' => $seller,
            'reviews' => $reviews,
        ]);
    }

    public function getClearanceSaleTabView(Request $request, $seller): View
    {
        $searchValue = requestString('searchValue') ?: null;
        $clearanceConfig = $this->stockClearanceSetupRepo->getFirstWhere(params: ['setup_by' => 'vendor', 'user_id' => $seller->id]);
        $stockClearanceProduct = $this->stockClearanceProductRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            searchValue: $searchValue,
            filters: ['added_by' => 'vendor', 'user_id' => $seller->id],
            relations: ['product.brand', 'product.category']
        );
        return view('admin-views.vendor.view.clearance_sale', [
            'seller' => $seller,
            'stockClearanceProduct' => $stockClearanceProduct,
            'clearanceConfig' => $clearanceConfig,
        ]);
    }

    public function getWithdrawView($withdrawId, $vendorId): View|RedirectResponse
    {
        $withdrawRequest = $this->withdrawRequestRepo->getFirstWhere(params: ['id' => $withdrawId], relations: ['seller']);
        if ($withdrawRequest) {
            $withdrawalMethod = is_array($withdrawRequest['withdrawal_method_fields']) ? $withdrawRequest['withdrawal_method_fields'] : json_decode($withdrawRequest['withdrawal_method_fields']);
            $direction = session('direction');
            $requestMoney = $this->countedIn->theRequests(requests: [$withdrawRequest]);
            return view('admin-views.vendor.withdraw-view', compact('withdrawRequest', 'withdrawalMethod', 'direction', 'requestMoney'));
        }
        ToastMagic::error(translate('withdraw_request_not_found'));
        return back();
    }

    public function getWithdrawListView(Request $request, WhoWaitsForMoney $whoWaits): View
    {
        $withdrawRequests = $this->withdrawRequestRepo->getListWhereNull(
            orderBy: ['whoever_waits_longest' => 'asc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['approved' => $request['approved']],
            nullFilters: ['delivery_man_id'],
            relations: ['seller','seller.shop'],
            dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        return view('admin-views.vendor.withdraw', [
            'withdrawRequests' => $withdrawRequests,
            'stacks' => $whoWaits->stacks(),
            'requestMoney' => $this->countedIn->theRequests(requests: $withdrawRequests),
        ]);
    }

    public function exportWithdrawList(Request $request): BinaryFileResponse
    {
        $withdrawRequests = $this->withdrawRequestRepo->getListWhereNull(
            orderBy: ['id' => 'desc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['approved' => $request['approved']],
            nullFilters: ['delivery_man_id'],
            relations: ['seller', 'seller.shop'],
            dataLimit: 'all'
        );

        $requestMoney = $this->countedIn->theRequests(requests: $withdrawRequests);
        $withdrawRequests->map(function ($query) use ($requestMoney) {
            $query->shop_name = $query->seller?->shop?->name ?? '';
            $query->shop_phone = $query->seller?->shop?->contact ?? '';
            $query->shop_address = $query->seller?->shop?->address ?? '';
            $query->shop_email = isset($query->seller) ? $query->seller->email : '';
            $query->withdrawal_amount = app(AmountInWords::class)->asAFileKeepsThem(callback: static fn (): string => $requestMoney[$query->id]->written(amount: $query->amount));
            $query->status = $query->approved == 0 ? 'Pending' : ($query->approved == 1 ? 'Approved' : 'Denied');
            $query->note = $query->transaction_note;
            $query->withdraw_method_name = isset($query->withdraw_method) ? $query->withdraw_method->method_name : '';
            if (!empty($query->withdrawal_method_fields)) {
                $withdrawal_method_fields = is_array($query->withdrawal_method_fields) ? $query->withdrawal_method_fields : json_decode($query->withdrawal_method_fields);
                foreach ($withdrawal_method_fields as $key => $field) {
                    $query[$key] = $field;
                }
            }
        });

        $pending = $withdrawRequests->where('approved', 0)->count();
        $approved = $withdrawRequests->where('approved', 1)->count();
        $denied = $withdrawRequests->where('approved', 2)->count();

        return Excel::download(new VendorWithdrawRequest([
            'data-from' => 'admin',
            'withdraw_request' => $withdrawRequests,
            'requestMoney' => $requestMoney,
            'filter' => session('withdraw_status_filter'),
            'pending' => $pending,
            'approved' => $approved,
            'denied' => $denied,
        ]), 'Vendor-Withdraw-Request.xlsx'
        );
    }


    public function withdrawStatus(Request $request, $id): RedirectResponse
    {
        $withdrawData = [
            'approved' => $request['approved'],
            'transaction_note' => $request['note'],
        ];

        $withdraw = $this->withdrawRequestRepo->getFirstWhere(params: ['id' => $id], relations: ['seller']);

        // State guard: only a still-pending request may be decided. Without this, re-posting approved=1
        // for an already-approved request re-increments 'withdrawn' and re-decrements 'pending_withdraw'
        // every time, corrupting the seller's wallet — and would double-bridge into the ledger below.
        if ((int) ($withdraw->approved ?? 0) !== 0) {
            ToastMagic::warning(translate('this_withdraw_request_has_already_been_processed'));
            return redirect()->route('admin.vendors.withdraw_list');
        }

        // The screen's own select posts 1 to approve and 2 to deny, and the column's 0 is "still pending". A posted 0 passed the guard
        // above, was written back as 0 and left the row claimable, so the denial's movement — the amount back into `total_earning`, the
        // reservation released — could be made again and again, each repeat raising the seller's earnings by the amount.
        if (!in_array((int) $request['approved'], [1, 2], true)) {
            ToastMagic::warning(translate('this_withdraw_request_has_already_been_processed'));
            return redirect()->route('admin.vendors.withdraw_list');
        }

        // It would be paid out of nobody can say which balance. Denying it stays possible, and gives the wallet its money back.
        $closed = (int) $request['approved'] === 1 ? app(PayoutService::class)->whyTheOldWithdrawalIsClosed(sellerId: $withdraw['seller_id']) : null;
        if ($closed !== null) {
            ToastMagic::warning($closed);
            return redirect()->route('admin.vendors.withdraw_list');
        }

        $ledger = app(VendorLedger::class);

        // G-14: the decision records itself. `WithdrawRequest` is in no observer's subject map and this screen called nothing, so a
        // seller's money could be released or refused and the trail say nothing about it. The line is written inside the transaction that
        // moves the wallet, so a decision that is rolled back takes its line with it; whether a line that cannot be written may STOP the
        // decision is the operator's choice, which `performMoneyAction()` carries.
        $isDecided = $this->sensitive->performMoneyAction(fn (): bool => DB::transaction(function () use ($withdraw, $id, $request, $withdrawData, $ledger) {
            $wallet = SellerWallet::where('seller_id', $withdraw['seller_id'])->lockForUpdate()->first();
            $pendingRequest = WithdrawRequest::where(['id' => $id, 'seller_id' => $withdraw['seller_id'], 'approved' => 0])->lockForUpdate()->first();
            if (!$pendingRequest || WithdrawRequest::where(['id' => $id, 'approved' => 0])->update($withdrawData) !== 1) {
                return false;
            }

            if ($request['approved'] == 1) {
                // A legacy withdraw names no order, so it carries the company of the ledger rows it is mirrored against, and none
                // while they name more than one. Read before the payout row is written, and inside this transaction, so the company
                // the entry is filed under is the one the seller's own rows agreed on when the money moved.
                $company = $ledger->companyOfSeller(sellerId: $withdraw['seller_id']);

                // The currency is the request's own, as its page says it: what was asked for in dinars is paid in dinars, also when the shop has sold in
                // Riyadh since. Where a request can name none, it is the one the seller's rows agree on: an account of dinars paid out in riyals held two
                // currencies from then on, and its statement added up no more.
                $currency = $this->countedIn->theRequests(requests: [$pendingRequest])[$pendingRequest['id']]->currencyCode()
                    ?? $ledger->currencyOfSeller(sellerId: $withdraw['seller_id']);

                $wallet->withdrawn += $pendingRequest['amount'];
                $wallet->pending_withdraw -= $pendingRequest['amount'];
                $wallet->save();

                // Consolidation bridge: mirror the legacy payout into the vendor ledger so the ledger is the
                // single record of ALL money that has left, and its withdrawable() accounts for legacy
                // withdrawals too — closing the double-withdraw gap between the two channels. The legacy
                // amount is stored in the store's own unit; the ledger is in base currency, so convert, unless the
                // request is in a currency of its own, whose amounts are stored as they are. Idempotent on the
                // withdraw-request id (VendorLedger::record dedupes on entry+reference). This can only lower
                // ledger withdrawable, never raise it, so it can never enable an over-payment.
                $ledger->record(
                    sellerId: $withdraw['seller_id'],
                    entryType: VendorLedgerEntry::TYPE_PAYOUT,
                    debit: (float) withinTheCurrencyOf($currency, fn () => usdToDefaultCurrency($pendingRequest['amount'])),
                    status: VendorLedgerEntry::STATUS_PAID,
                    referenceType: PayoutService::REFERENCE_OF_AN_OLD_WITHDRAWAL,
                    referenceId: $id,
                    description: 'Legacy withdraw request #' . $id . ' paid',
                    currency: $currency,
                    legalEntityId: $company,
                );
            } else {
                $wallet->total_earning += $pendingRequest['amount'];
                $wallet->pending_withdraw -= $pendingRequest['amount'];
                $wallet->save();
            }

            $this->recordTheWithdrawalDecision(withdraw: $withdraw, decision: (int) $request['approved'], amount: (float) $pendingRequest['amount'], note: $request['note']);

            return true;
        }));
        if (!$isDecided) {
            ToastMagic::warning(translate('this_withdraw_request_has_already_been_processed'));
            return redirect()->route('admin.vendors.withdraw_list');
        }

        foreach ($this->sellerPhones->of(seller: $withdraw->seller, subject: SellerPushSubject::Payouts) as $phone) {
            $this->sellerPhones->inTheLanguageOf(phone: $phone, send: fn () => event(new WithdrawStatusUpdateEvent(
                key: 'withdraw_request_status_message',
                type: 'seller',
                lang: $phone->language ?? getDefaultLanguage(),
                status: $request['approved'],
                fcmToken: $phone->token,
            )));
        }

        if ($request['approved'] == 1) {
            ToastMagic::success(translate('Vendor_Payment_has_been_approved_successfully'));
            return redirect()->route('admin.vendors.withdraw_list');
        }

        ToastMagic::info(translate('Vendor_Payment_request_has_been_Denied_successfully'));
        return redirect()->route('admin.vendors.withdraw_list');

    }

    /**
     * The audit line of one withdrawal decision: who decided, which way, whose money, how much and why (G-14).
     *
     * A withdrawal names no order, so the market is the SHOP'S -- `SellerMarketScope::soleMarketOfShop()`, whose rule is that a shop
     * granted several markets or none belongs to no single one and is attributed to none rather than to the first found. The note is the
     * administrator's own reason for the decision, which is the one thing about it the rows do not already hold; it is bounded because it
     * is free text typed into a screen.
     */
    private function recordTheWithdrawalDecision(object|array $withdraw, int $decision, float $amount, mixed $note): void
    {
        $this->audit->record(
            action: 'seller.withdrawal_decided',
            subject: ['type' => 'withdraw_request', 'id' => $withdraw['id']],
            before: ['approved' => 0],
            after: ['approved' => $decision],
            context: array_filter([
                'seller_id' => $withdraw['seller_id'],
                'amount' => $amount,
                'note' => is_string($note) && $note !== '' ? Str::limit($note, 500) : null,
            ], static fn (mixed $value): bool => $value !== null),
            country: app(SellerMarketScope::class)->soleMarketOfShop(sellerId: $withdraw['seller_id']),
        );
    }


    public function loadMoreStores(Request $request): JsonResponse
    {
        $oldShops = $request['filter_shop_ids'] ? json_decode($request['filter_shop_ids']) : [];
        $page = $request->input('page', 1);
        $filterShops = $this->shopRepo->getListWhere(
            orderBy: ['author_type' => 'asc'],
            dataLimit: 8,
            offset: $page);

        $visibleLimit = $filterShops->perPage();
        $totalShops = $filterShops->total();
        $hiddenCount = $totalShops - ($page * $visibleLimit);

        return response()->json([
            'html' => view('admin-views.partials.product-filters._filter-shops', [
                'filterShops' => $filterShops,
                'oldShops' => $oldShops,
            ])->render(),
            'visibleLimit' => $visibleLimit,
            'hiddenCount' => max(0, $hiddenCount),
            'totalShops' => $totalShops,
        ]);
    }
public function destroy(int $id): RedirectResponse
{
    $seller = $this->vendorRepo->getFirstWhere(params: ['id' => $id]);

    if (!$seller) {
        ToastMagic::error(translate('Vendor_not_found'));
        return back();
    }

    // حماية: منع حذف البائع الرئيسي (In-house / Admin)
    if ($id == 0) {
        ToastMagic::error(translate('Cannot_delete_inhouse_seller'));
        return back();
    }

    try {
        // 1. التحقق من الحالة: إذا كان البائع نشطاً (approved)، نقوم بتعليقه أولاً
        if ($seller->status === 'approved') {
            // تحديث الحالة إلى معلق
            $this->vendorRepo->update(id: $id, data: ['status' => 'suspended']);
        }

        // 2. تنفيذ الحذف الناعم للبائع (سواء كان معلقاً الآن أو معلقاً أصلاً)
        $sellerModel = \App\Models\Seller::find($id);
        if ($sellerModel) {
            $sellerModel->delete(); // هذا يضع تاريخاً في deleted_at ويخفيه من القائمة الرئيسية
        }
        
        ToastMagic::success(translate('Vendor_deleted_successfully'));
        
    } catch (\Exception $e) {
        report($e);
        ToastMagic::error(translate('Failed_to_delete_vendor'));
    }

    return redirect()->route('admin.vendors.vendor-list');
}

}