<?php

namespace App\Http\Controllers\Vendor\POS;

use App\Contracts\Repositories\BrandRepositoryInterface;
use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\CustomerRepositoryInterface;
use App\Contracts\Repositories\DeliveryZipCodeRepositoryInterface;
use App\Contracts\Repositories\OrderRepositoryInterface;
use App\Contracts\Repositories\ProductRepositoryInterface;
use App\Contracts\Repositories\ShopRepositoryInterface;
use App\Enums\LedgerActor;
use App\Enums\PagedList;
use App\Enums\SessionKey;
use App\Http\Controllers\BaseController;
use App\Services\CartService;
use App\Services\POSService;
use App\Services\Pos\CounterOfAShop;
use App\Services\Pos\TillCart;
use App\Services\Pos\TillCounter;
use App\Services\Pos\TillCustomers;
use App\Traits\CalculatorTrait;
use App\Traits\CommonTrait;
use App\Traits\CustomerTrait;
use App\Utils\ProductManager;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

class POSController extends BaseController
{
    use CalculatorTrait, CommonTrait, CustomerTrait;

    public function __construct(
        private readonly BrandRepositoryInterface           $brandRepo,
        private readonly CategoryRepositoryInterface        $categoryRepo,
        private readonly ProductRepositoryInterface         $productRepo,
        private readonly CustomerRepositoryInterface        $customerRepo,
        private readonly ShopRepositoryInterface            $shopRepo,
        private readonly OrderRepositoryInterface           $orderRepo,
        private readonly CartService                        $cartService,
        private readonly POSService                         $POSService,
        private readonly DeliveryZipCodeRepositoryInterface $deliveryZipCodeRepo,
        private readonly TillCounter                        $tillCounter,
        private readonly TillCart                    $tillCart,
        private readonly TillCustomers                      $tillCustomers,
        private readonly CounterOfAShop                     $counterOfAShop,
    )
    {
    }

    /**
     * The two switches that decide whether this seller has a till at all -- the platform's `seller_pos` and the seller's own
     * `pos_status` -- are read by `vendor.till` on the route group, not here. This method used to read them, warn
     * `access_denied!!` and then return the view anyway, while the other seventeen routes of the group read neither.
     *
     * @param Request|null $request
     * @param string|null $type
     * @return View|Collection|LengthAwarePaginator|callable|RedirectResponse|null
     * @throws Exception
     */
    public function index(?Request $request, ?string $type = null): View|Collection|LengthAwarePaginator|null|callable|RedirectResponse
    {
        $filterWhereIn = ProductManager::getSortFilterWhereInArrays(request: $request);
        $vendorId = auth('seller')->id();
        $productType = $request->input('product_type', 'physical');
        $shop = $this->shopRepo->getFirstWhere(params: ['seller_id' => $vendorId]);
        $filter = ProductManager::getPosSearchFilterArray(request: $request);
        $filter['added_by'] = 'seller';
        $filter['seller_id'] = $vendorId;
        $searchValue = $request['searchValue'] ?? null;
        if (!empty($searchValue)) {
            $allSearchResults = $this->productRepo->getWebListWithScope(searchValue: $searchValue, scope: 'active', filters: $filter, whereIn: $filterWhereIn, dataLimit: PagedList::sizeOrTheShopsDefault());
            if ($allSearchResults->count() > 0) {
                $firstProductType = $allSearchResults->first()?->product_type;
                if (!$request->has('product_type')) {
                    $productType = $firstProductType;
                } else {
                    $hasResultsInRequestedType = $allSearchResults->contains('product_type', $productType);
                    if (!$hasResultsInRequestedType) {
                        $productType = $firstProductType;
                    }
                }
            }
        }
        $filter['product_type'] = $productType ?? 'physical';

        $products = $this->productRepo->getWebListWithScope(
            searchValue: $searchValue,
            scope: 'active',
            filters: $filter,
            whereIn: $filterWhereIn,
            relations: [
                'clearanceSale' => function ($query) {
                    return $query->active();
                }
            ], dataLimit: PagedList::sizeOrTheShopsDefault()
        );
        $products->loadMissing('seller');
        $cartId = $this->cartService->aWalkInCounterNameNoHeldCounterHolds();
        $this->cartService->getNewCartSession(cartId: $cartId);
        $customers = $this->customerRepo->getListWhereNotIn(ids: [0], servedBySeller: $vendorId);
        $findsCustomersByNumber = $this->tillCustomers->isLimited(sellerId: $vendorId);
        $getCurrentCustomerData = $this->getCustomerDataFromSessionForPOS();
        $summaryData = array_merge($this->POSService->getSummaryData(), $getCurrentCustomerData);
        $cartItems = $this->getCartData(cartName: session(SessionKey::CURRENT_USER));
        $order = $this->orderRepo->getFirstWhere(params: ['id' => session(SessionKey::LAST_ORDER)]);
        $totalHoldOrder = $summaryData['totalHoldOrders'];
        $countries = getWebConfig(name: 'delivery_country_restriction') ? $this->get_delivery_country_array() : COUNTRIES;
        $zipCodes = getWebConfig(name: 'delivery_zip_code_area_restriction') ? $this->deliveryZipCodeRepo->getListWhere(dataLimit: 'all') : 0;
        $productCounts = $this->cartService->getProductCounts();
        $currentCustomerSessionInfo = session(session(SessionKey::CURRENT_USER));

        $productBrands = $this->brandRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            dataLimit: 'all'
        );

        $productCategories = $this->categoryRepo->getListWhere(
            orderBy: ['id' => 'desc'],
            filters: ['position' => 0],
            relations: ['childes.childes'],
            dataLimit: 'all'
        );
        $shelves = $this->counterOfAShop->shelves(sellerId: $vendorId, kind: $productType === 'digital' ? 'digital' : 'physical', categories: $productCategories);
        $soldToday = $this->counterOfAShop->soldToday(sellerId: $vendorId);

        return view('vendor-views.pos.index', compact(
            'products',
            'cartId',
            'customers',
            'findsCustomersByNumber',
            'shop',
            'searchValue',
            'summaryData',
            'cartItems',
            'order',
            'totalHoldOrder',
            'countries',
            'zipCodes',
            'productType',
            'currentCustomerSessionInfo',
            'productCounts',
            'productBrands',
            'productCategories',
            'shelves',
            'soldToday',
        ));
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Throwable
     */
    /**
     * The customer at the counter, by the one writer both tills share: this panel's header and this panel's cart panel.
     *
     * @throws Throwable
     */
    public function changeCustomer(Request $request): JsonResponse
    {
        return $this->tillCart->changeTheCounterCustomer(request: $request, panel: LedgerActor::Seller);
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws Throwable
     */
    /**
     * The extra discount off the whole counter, by the one writer both tills share.
     *
     * @throws Throwable
     */
    public function updateDiscount(Request $request): JsonResponse
    {
        return $this->tillCart->applyExtraDiscount(request: $request, panel: LedgerActor::Seller);
    }

    /**
     * The coupon on the counter, by the one writer both tills share.
     *
     * @throws Throwable
     */
    public function getCouponDiscount(Request $request): JsonResponse
    {
        return $this->tillCart->applyCoupon(request: $request, panel: LedgerActor::Seller);
    }

    /** @throws Throwable */
    public function getQuickView(Request $request): JsonResponse
    {
        return $this->tillCart->quickView(request: $request, panel: LedgerActor::Seller);
    }

    /**
     * The one reader, in `CartService`. Four copies in two variants, each crashing where the other was safe; see
     * `CartService::customerAtTheCounter`.
     */
    protected function getCustomerDataFromSessionForPOS(): array
    {
        $shop = $this->tillCustomers->shopOf(panel: LedgerActor::Seller);

        return $this->cartService->customerAtTheCounter(
            customerById: fn (string $customerId): mixed => $this->tillCustomers->withId(customerId: $customerId, sellerId: $shop),
        );
    }

    /** One more entry for the till's customer list, or none: the customer who holds the full number the cashier was told. */
    public function getCustomerByNumber(Request $request): JsonResponse
    {
        $shop = $this->tillCustomers->shopOf(panel: LedgerActor::Seller);
        $customer = $this->tillCustomers->withNumber(typed: $request['number'], sellerId: $shop);

        return response()->json($customer === null ? [] : [[
            'id' => $customer->id,
            'text' => trim($customer->f_name . ' ' . $customer->l_name) . ($customer->phone ? ' (' . $customer->phone . ')' : ''),
        ]]);
    }

    /** Everything a screen of this till reads, from the one counter reader: whose cart it is, and what the goods on it come to. */
    protected function getCartData(string $cartName): array
    {
        return $this->tillCounter->cart(cartName: $cartName, panel: LedgerActor::Seller);
    }

    /**
     * The goods a cashier's search box finds, by the one reader both tills share: this panel's shelf, in this panel's own list.
     *
     * @throws Throwable
     */
    public function getSearchedProductsView(Request $request): JsonResponse
    {
        return $this->tillCart->searchTheShelf(request: $request, panel: LedgerActor::Seller);
    }
}
