<?php

namespace App\Http\Controllers\Web;

use App\Enums\PagedList;
use App\Services\Catalogue\BrandLetters;
use App\Services\Catalogue\PriceFilter;
use App\Services\Checkout\TriesAtCheckout;
use App\Enums\Payments\PaymentChannel;
use App\Services\Checkout\WaysToPay;
use App\Services\Payments\Doors\ContextOfADoor;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Payments\Doors\WaysToPayHere;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Marketplace\OutsideSellers;
use App\Services\Marketplace\ReviewsOfShops;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\Identity\OneTimeCodeResendInterval;
use App\Services\Identity\RegisteredCustomer;
use App\Services\Identity\PasswordOfAPendingAccount;
use App\Services\Payments\Bnpl\BnplOffer;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Address\AddressSchema;
use App\Services\Address\StorefrontAddressService;
use App\Services\Checkout\OneOrderPerCheckoutSubmit;
use App\Services\Checkout\OrderRefused;
use App\Services\Customer\WalletOrderDebit;
use App\Services\Analytics\Analytics;
use App\Services\DigitalFileAddressService;
use App\Services\DigitalProductFileService;
use App\Services\Fulfillment\Decision\Rules\OwnersRules;
use App\Services\Fulfillment\CheckoutCodGuard;
use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Wallet\WalletPaymentRefused;
use App\Contracts\Repositories\RobotsMetaContentRepositoryInterface;
use App\Models\Admin;
use App\Services\ProductService;
use App\Services\RecaptchaService;
use App\Services\ShopService;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontLegalPages;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Traits\CacheManagerTrait;
use App\Traits\InHouseTrait;
use App\Models\User;
use App\Traits\MaintenanceModeTrait;
use App\Utils\BrandManager;
use App\Utils\CategoryManager;
use App\Utils\Helpers;
use App\Events\DigitalProductOtpVerificationEvent;
use App\Http\Controllers\Controller;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Models\ShippingAddress;
use App\Models\ShippingMethod;
use App\Models\ShippingType;
use App\Models\Shop;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Marketing\NewsletterSignup;
use App\Models\OrderDetail;
use App\Models\Review;
use App\Models\Brand;
use App\Models\Cart;
use App\Models\CartShipping;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Currency;
use App\Models\DeliveryZipCode;
use App\Models\DigitalProductOtpVerification;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductCompare;
use App\Models\Seller;
use App\Models\Setting;
use App\Models\Wishlist;
use App\Traits\CommonTrait;
use App\Traits\SmsGateway;
use App\Utils\CartManager;
use App\Utils\CustomerManager;
use App\Utils\OrderManager;
use App\Utils\ProductManager;
use App\Utils\SMSModule;
use Brian2694\Toastr\Facades\Toastr;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Services\Marketplace\PaymentRoutingService;
use App\Services\Payments\Doors\EmailAtTheDoor;
use App\Services\Payments\MethodsThisMarketCanCollectWith;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Services\Reviews\ReviewSort;
use App\Services\Fulfillment\Providers\Oto\OtoCheckout;
use App\Services\Shipping\CheckoutCustomsQuote;
use App\Services\Shipping\ShippingEligibility;
use function App\Utils\payment_gateways;

class WebController extends Controller
{
    use CommonTrait;
    use InHouseTrait;
    use SmsGateway;
    use MaintenanceModeTrait;
    use CacheManagerTrait;

    /**
     * The address the order this checkout is about to place will carry, and the only address its gates may be asked about.
     *
     * `session('address_id')` and nothing else. Every checkout of this controller writes that id on the order it makes, and no template
     * of either theme posts an `address_id` -- so a request that carries one is a request asking these gates about an address the order
     * will not use, and the gates preferred it. A Saudi address id (ANYONE's: the row was read by key alone) made the cross-border
     * engine answer "crosses no border" for a basket being delivered to Kuwait, and the payment-route refusal and the duty notice took
     * the same detour. One reader, so the three cannot disagree about which address this checkout is for.
     */
    private function destinationOfThisCheckout(): ?ShippingAddress
    {
        $addressId = session('address_id');

        // The rules of who ships for whom may ask for the region and the postcode too.
        $columns = OwnersRules::areOn() ? ['*'] : ['country', 'city_id', 'city', 'state', ...(AddressSchema::placeColumnReady() ? ['geo_place_id'] : [])];

        return $addressId === null ? null : ShippingAddress::query()->whereKey($addressId)->first($columns);
    }

    /**
     * Why this basket may not be shipped to the address the checkout is using (H1-06), already translated, or null when it may.
     *
     * The website reads the address the session is checking out with, which is the same address the order will carry. One engine answers
     * for every surface, so a basket refused in the app is refused on the website with the same words.
     */
    private function crossBorderRefusal(Request $request, string $method): ?string
    {
        if (!ShippingEligibility::isAsked()) {
            return null;
        }

        $refusal = app(ShippingEligibility::class)->refusalBeforePayment(
            cartGroupIds: CartManager::get_cart_group_ids(request: $request, type: 'checked'),
            address: $this->destinationOfThisCheckout(),
            method: $method,
        );

        return $refusal === null ? null : translate($refusal);
    }

    /**
     * Why this way of paying is not available for where this basket is going, or null when it is (D2-06, D2-18).
     *
     * The same service the API path asks, asked here too, so the website and the app refuse one basket for one reason. A ROUTE is the
     * pair -- the market the goods leave and the country they arrive in -- which `payment_routing_rules` cannot express, and whether a
     * courier banks cash at the far end is a carrier fact no rule an operator types can answer. Off by default, when it answers null
     * before reading anything.
     */
    private function routeRefusalFor(Request $request, string $method): ?string
    {
        if (!PaymentMethodsOnTheRoute::isAsked()) {
            return null;
        }

        $destination = $this->destinationOfThisCheckout()?->country;

        $refusal = app(PaymentMethodsOnTheRoute::class)->refusalForCheckout(
            cartGroupIds: CartManager::get_cart_group_ids(request: $request, type: 'checked'),
            destination: $destination,
            method: $method,
        );

        return $refusal === null ? null : translate($refusal);
    }

    /**
     * What this basket is told about customs duty before payment (H1-09): the amount, who pays it, and the sentence that says so.
     *
     * Null while duty is off and for a basket that crosses no border, and a view reading null draws no line -- a line about duty on an
     * order that never approaches a border is noise. The same service answers the app, so a customer is shown one figure in one place.
     *
     * @return array{quote: \App\Services\Shipping\CustomsDutyQuote, notice: ?string}|null
     */
    private function customsDutyQuote(Request $request): ?array
    {
        $destination = $this->destinationOfThisCheckout()?->country;

        $quote = app(CheckoutCustomsQuote::class)->forCart(
            CartManager::get_cart_group_ids(request: $request, type: 'checked'),
            $destination,
        );

        if ($quote === null) {
            return null;
        }

        $notice = $quote->noticeKey();

        return ['quote' => $quote, 'notice' => $notice === null ? null : translate($notice)];
    }

    public function __construct(
        private OrderDetail                                   $order_details,
        private Product                                       $product,
        private Wishlist                                      $wishlist,
        private Order                                         $order,
        private Category                                      $category,
        private Brand                                         $brand,
        private Seller                                        $seller,
        private ProductCompare                                $compare,
        private readonly RobotsMetaContentRepositoryInterface $robotsMetaContentRepo,
        private readonly ProductService                       $productService,
        private readonly ShopService                              $shopService,
        private readonly StorefrontAddressService                 $storefrontAddresses,
        private readonly DigitalProductFileService                $digitalFiles,
        private readonly DigitalFileAddressService                $digitalFileAddresses,
        private readonly StorefrontPaymentMethods                 $storefrontPaymentMethods,
        private readonly StorefrontCurrency                       $storefrontCurrency,
        private readonly StorefrontLegalPages                     $storefrontLegalPages,
    )
    {

    }

    public function maintenance_mode(): View|RedirectResponse
    {
        if ($this->checkMaintenanceMode()) {
            return view(VIEW_FILE_NAMES['maintenance_mode'], [
                'maintenanceMessages' => getWebConfig(name: 'maintenance_message_setup') ?? [],
                'maintenanceTypeAndDuration' => getWebConfig(name: 'maintenance_duration_setup') ?? [],
            ]);
        }
        return redirect()->route('home');
    }

    public function getAllCategoriesView(Request $request): View|RedirectResponse
    {
        $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'categories']);
        if (!$robotsMetaContentData) {
            $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'default']);
        }
        $categories = Category::with(['product' => function ($query) {
            return $query->active()->withCount(['orderDetails']);
        }])->when($request['search'], function ($query) use ($request) {
            return $query->namedLike((string) $request['search']);
        })->withCount(['product' => function ($query) {
            $query->active();
        }])->with(['childes' => function ($query) {
            $query->with(['childes' => function ($query) {
                $query->withCount(['subSubCategoryProduct'])->where('position', 2);
            }])->withCount(['subCategoryProduct'])->where('position', 1);
        }, 'childes.childes'])->where('position', 0)->get();

        return view('web-views.products.categories', [
            'categories' => CategoryManager::getPriorityWiseCategorySortQuery(query: $categories),
            'robotsMetaContentData' => $robotsMetaContentData
        ]);
    }

    public function categories_by_category($id)
    {
        $category = Category::with(['childes.childes'])->where('id', $id)->first();
        abort_if(boolean: is_null($category), code: 404);

        return response()->json([
            'view' => view('web-views.partials._category-list-ajax', compact('category'))->render(),
        ]);
    }

    public function getAllBrandsView(Request $request): View|RedirectResponse
    {
        $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'brands']);
        if (!$robotsMetaContentData) {
            $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(params: ['page_name' => 'default']);
        }
        $brandStatus = getWebConfig(name: 'product_brand');
        session()->put('product_brand', $brandStatus);
        if ($brandStatus == 1) {
            $brandList = Brand::active()->with(['brandProducts' => function ($query) {
                return $query->withCount(['orderDetails']);
            }])
                ->withCount('brandProducts')
                ->when($request->has('search'), function ($query) use ($request) {
                    $query->namedLike((string) $request['search']);
                });
            $letters = app(BrandLetters::class)->all();
            $letter = blank($request['search']) && is_string($request['letter']) && $letters->has($request['letter']) ? $request['letter'] : null;
            $brandList->when($letter !== null, static fn ($query) => $query->whereIn('id', $letters[$letter]));

            return view(VIEW_FILE_NAMES['all_brands'], [
                'brands' => self::getPriorityWiseBrandProductsQuery(request: $request, query: $brandList)->appends(['letter' => $letter]),
                'letters' => $letters->keys(),
                'letter' => $letter,
                'robotsMetaContentData' => $robotsMetaContentData
            ]);
        } else {
            return redirect()->route('home');
        }
    }

    function getPriorityWiseBrandProductsQuery($request, $query)
    {
        $paginateLimit = 18;
        $brandProductSortBy = getWebConfig(name: 'brand_list_priority');
        $asked = in_array($request['order_by'], ['asc', 'desc'], true) ? $request['order_by'] : null;
        $kept = ['order_by' => $asked, 'search' => $request['search']];

        if (empty($request['order_by']) && $brandProductSortBy && ($brandProductSortBy['custom_sorting_status'] == 1)) {
            if ($brandProductSortBy['sort_by'] == 'most_order') {
                $query = $query->get()->map(function ($brand) {
                    $brand['order_count'] = $brand->brandProducts->sum('order_details_count');
                    return $brand;
                })->sortByDesc('order_count');
            } elseif ($brandProductSortBy['sort_by'] == 'latest_created') {
                $query = $query->orderBy('id', 'desc');
            } elseif ($brandProductSortBy['sort_by'] == 'first_created') {
                $query = $query->orderBy('id', 'asc');
            } elseif ($brandProductSortBy['sort_by'] == 'a_to_z') {
                $query = $query->orderBy('name', 'asc');
            } elseif ($brandProductSortBy['sort_by'] == 'z_to_a') {
                $query = $query->orderBy('name', 'desc');
            }

            return $query->paginate($paginateLimit)->appends($kept);
        }

        return app(BrandLetters::class)->inOrder(brands: $query->get(), backwards: $asked === 'desc')->paginate($paginateLimit)->appends($kept);
    }

    public function getAllVendorsView(Request $request): View|RedirectResponse
    {
        $robotsMetaContentData = $this->robotsMetaContentRepo->getFirstWhere(['page_name' => 'vendors'])
            ?? $this->robotsMetaContentRepo->getFirstWhere(['page_name' => 'default']);

        if (OutsideSellers::areOff()) {
            Toastr::warning(OutsideSellers::said());
            return back();
        }

        $categories   = CategoryManager::getCategoriesWithCountingAndPriorityWiseSorting();
        $activeBrands = BrandManager::getActiveBrandWithCountingAndPriorityWiseSorting();

        // A choice that is not one plain value narrows nothing.
        $request->merge(array_map(
            static fn (mixed $value): mixed => is_scalar($value) && $value !== 'all' ? $value : null,
            $request->only(['brand_id', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'product_type', 'publishing_house_id', 'author_id']),
        ));
        $isNarrowed = $request->anyFilled(['brand_id', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'product_type', 'publishing_house_id', 'author_id']);
        $whatIsAskedFor = static fn ($query) => ProductManager::applySellerFilters($query->active(), $request);
        $orderBy = is_string($request->order_by) ? $request->order_by : null;

        $shopQuery = Shop::active()->sellsInCurrentStorefront()
            ->applyNameFilter($request->shop_name)
            ->when($isNarrowed, fn ($query) => $query->whereHas('products', $whatIsAskedFor))
            ->withCount(['products' => $whatIsAskedFor]);

        $vendorsList = $shopQuery->with(['seller' => fn($query) => $query->withCount('orders')])->get();
        $reviews = ReviewsOfShops::of(sellerIds: $vendorsList->pluck('seller_id'));
        $vendorsList = $vendorsList->map(fn($shop) => $this->shopService::calculateReviews($shop, $reviews[$shop->seller_id] ?? ReviewsOfShops::NONE));

        $inhouseShop = $this->shopService->getInhouseShopData($request);
        if ($inhouseShop) {
            $vendorsList = $vendorsList->reject(fn($s) =>
                $s->seller_id === $inhouseShop->seller_id && $s->author_type === $inhouseShop->author_type
            )->prepend($inhouseShop);
        }
        $vendorsList = match (true) {
            filled($orderBy) => $this->shopService->applyOrdering($vendorsList, $request),
            $request->filter === 'top-vendors' => $vendorsList->sortByDesc('orders_count'),
            default => ProductManager::getPriorityWiseVendorQuery(query: $vendorsList),
        };

        return view(VIEW_FILE_NAMES['all_stores_page'], [
            'vendorsList' => $vendorsList->paginate(12)->appends($request->all()),
            'order_by'    => $orderBy,
            'robotsMetaContentData' => $robotsMetaContentData,
            'activeBrands' => $activeBrands,
            'categories'   => $categories,
            // What the search box and the hidden field echo back. Passed from here rather than
            // re-read in the view, because `?shop_name[]=x` reaches htmlspecialchars() as an array
            // and takes the page down — the guard has to be on the value the page prints, not only
            // on the value the query uses.
            'shopName'    => is_string($request->shop_name) ? $request->shop_name : '',
            'storeFilter' => is_string($request->filter) ? $request->filter : '',
        ]);
    }

    public function seller_profile($id)
    {
        $seller_info = Seller::find($id);
        return view('web-views.seller-profile', compact('seller_info'));
    }

    public function getSearchedProducts(Request $request): JsonResponse|RedirectResponse
    {
        // Somebody who followed a link here wants the page of the results; the search box asks for the list alone.
        if ($request->header('Sec-Fetch-Mode') === 'navigate' && is_string($request['name']) && trim($request['name']) !== '') {
            return redirect()->route('products', ['name' => $request['name'], 'data_from' => 'search']);
        }

        $request->validate([
            'name' => 'required|string',
        ], [
            'name.required' => translate('Product name is required!'),
        ]);

        $products = ProductManager::getSearchProductsForWeb($request['name'], $request['category_id'] ?? 'all')['products'];

        // When nothing matched, tell the shopper which words drew a blank instead of a silent dead end.
        $unmatchedTerms = (!$products || count($products) === 0)
            ? app(\App\Services\Search\ProductSearchService::class)->unmatchedTerms($request['name'])
            : [];

        EloquentCollection::make($products)->loadMissing('brand');

        return response()->json([
            'result' => view(VIEW_FILE_NAMES['product_search_result'], compact('products', 'unmatchedTerms') + ['people' => app(\App\Services\Profiles\ProfileDirectory::class)->called(words: $request['name'])])->render(),
            'unmatched_terms' => $unmatchedTerms,
        ]);
    }

    public function getSearchedProductsForCompareList(Request $request): JsonResponse
    {
        $request->validate([
            'name' => 'required',
        ], [
            'name.required' => translate('Product name is required!'),
        ]);
        $compare_id = $request['compare_id'];
        $result = ProductManager::getSearchProductsForWeb($request['name']);
        $products = $result['products'];
        return response()->json([
            'result' => view(VIEW_FILE_NAMES['product_search_result_for_compare_list'], compact('products', 'compare_id'))->render(),
        ]);
    }

    public function checkout_details(Request $request)
    {
        if (
            (!auth('customer')->check() || Cart::ownedBy(shopperId: auth('customer')->id(), byAGuest: false)->count() < 1)
            && (!getWebConfig(name: 'guest_checkout') || !session()->has('guest_id') || !session('guest_id'))
        ) {
            Toastr::error(translate('please_login_your_account'));
            return redirect('customer/auth/login');
        }
        ProductManager::updateProductPriceInCartList(request: $request);

        $response = OrderManager::checkValidationForCheckoutPages($request);
        if ($response['status'] == 0) {
            foreach ($response['message'] as $message) {
                Toastr::error($message);
            }
            return isset($response['redirect']) ? redirect($response['redirect']) : redirect('/');
        }

        // Analytics: the top of the checkout funnel. Recorded after validation, so a customer
        // bounced straight back to the cart is not counted as having started checkout — the
        // difference between a funnel that measures intent and one that measures page loads.
        app(Analytics::class)->checkoutStep(step: 'started', cartValue: CartManager::cart_grand_total());

        $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');
        $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
        $countries = $countryRestrictStatus ? $this->get_delivery_country_array() : COUNTRIES;
        $zipCodes = $zipRestrictStatus ? DeliveryZipCode::all() : 0;
        $billingInputByCustomer = getWebConfig(name: 'billing_input_by_customer');
        $defaultLocation = getWebConfig(name: 'default_location');

        $shippingAddresses = $this->storefrontAddresses->checkoutAddresses();

        $countriesName = [];
        $countriesCode = [];
        foreach ($countries as $country) {
            $countriesName[] = $country['name'];
            $countriesCode[] = $country['code'];
        }

        return view(VIEW_FILE_NAMES['order_shipping'], [
            'physical_product_view' => $response['physical_product_view'],
            'zip_codes' => $zipCodes,
            'country_restrict_status' => $countryRestrictStatus,
            'zip_restrict_status' => $zipRestrictStatus,
            'countries' => $countries,
            'countriesName' => $countriesName,
            'countriesCode' => $countriesCode,
            'billing_input_by_customer' => $billingInputByCustomer,
            'default_location' => $defaultLocation,
            'shipping_addresses' => $shippingAddresses,
            'billing_addresses' => $shippingAddresses,
            'saved_address_prefill' => $shippingAddresses->mapWithKeys(fn (ShippingAddress $address): array => [$address->id => $this->storefrontAddresses->prefillJson($address)])->all(),
            'incomplete_address_ids' => $this->storefrontAddresses->incompleteAddressIds($shippingAddresses),
            'unified_address' => AddressSchema::enabled(),
        ]);
    }

    public function checkout_payment(Request $request): View|RedirectResponse
    {
        if (!session('address_id') && !session('billing_address_id')) {
            Toastr::error(translate('Please_update_address_information'));
            return redirect()->route('checkout-details');
        }

        if (
            !((auth('customer')->check() && Cart::ownedBy(shopperId: auth('customer')->id(), byAGuest: false)->count() > 0)
            || (getWebConfig(name: 'guest_checkout') && session()->has('guest_id') && session('guest_id')))
        ) {
            Toastr::warning(translate('please_login_your_account'));
            return redirect('customer/auth/login');
        }

        $response = OrderManager::checkValidationForCheckoutPages($request);
        if ($response['status'] == 0) {
            foreach ($response['message'] as $message) {
                Toastr::error($message);
            }
            return $response['redirect'] ? redirect($response['redirect']) : redirect('/');
        }

        // Reaching the payment page means the address and shipping steps were completed; recording
        // them here rather than on their own pages keeps the funnel honest when a returning
        // customer skips a step they had already filled in.
        app(Analytics::class)->checkoutStep(step: 'address', cartValue: CartManager::cart_grand_total());
        app(Analytics::class)->checkoutStep(step: 'shipping', cartValue: CartManager::cart_grand_total());
        app(Analytics::class)->checkoutStep(step: 'payment', cartValue: CartManager::cart_grand_total());

        $stockAvailabilityResponse = OrderManager::validateStockAvailability($request);
        if ($stockAvailabilityResponse['status'] == 0) {
            Toastr::error($stockAvailabilityResponse['message']);
            return $stockAvailabilityResponse['redirect'] ? redirect($stockAvailabilityResponse['redirect']) : redirect('/');
        }


        $vendorWiseCartList = OrderManager::processOrderGenerateData(data: [
            'coupon_code' => session('coupon_code') ?? '',
            'address_id' => session('address_id'),
            'billing_address_id' => session('billing_address_id'),
            'requestObj' => $request,
        ]);

        $isPhysicalProductExistArray = [];
        foreach ($vendorWiseCartList as $groupId => $vendorWiseCartListItem) {
            $isPhysicalProductExist = false;
            foreach ($vendorWiseCartListItem['cart_list'] as $cart) {
                if ($cart->product_type == 'physical') {
                    $isPhysicalProductExist = true;
                }
            }
            $isPhysicalProductExistArray[$groupId] = $isPhysicalProductExist;
        }
        $cashOnDeliveryBtnShow = !in_array(false, $isPhysicalProductExistArray)
            && app(CheckoutCodGuard::class)->blockedReason(CartManager::get_cart_group_ids(request: $request, type: 'checked')) === null
            // D2-06: cash on delivery is not OFFERED where no courier on this basket's route banks the cash, which is the half of that
            // criterion a refusal at the submit cannot satisfy -- the customer has to be told before they choose.
            && $this->routeRefusalFor(request: $request, method: PaymentMethodsOnTheRoute::CASH_ON_DELIVERY) === null;

        $vendorWiseCartListCollection = collect($vendorWiseCartList);
        $couponDiscount = $vendorWiseCartListCollection?->sum('coupon_discount') ?? 0;
        $amount = WhatTheCustomerPays::ofTheOrders($vendorWiseCartList);

        // Payment orchestration (Phase 3, Stage E): apply routing rules to the storefront gateway list
        // for this order's context (total + destination country). Backward-compatible — with no active
        // rule the resolver returns the gateways unchanged, so checkout behaves exactly as before.
        $door = app(StartAtTheDoor::class);
        $contextHere = app(ContextOfADoor::class);
        $waysHere = app(WaysToPayHere::class)->of(market: $contextHere->market(), context: static fn (): PaymentContext => $contextHere->here(
            channel: PaymentChannel::WEB, amount: (float) $amount, shoppingIn: $door->currencyNamedIn($request), addressId: session('address_id'), goods: $door->goodsOfTheBasket($request),
        ));
        $openPayment = $door->newestOpenPaymentOf(request: $request);
        $paymentGatewaysList = $waysHere?->rows() ?? $this->resolvePaymentGateways((float) $amount);
        $isOwnWayAllowed = static fn (string $way): bool => $waysHere?->allowsOwnWay($way) ?? true;
        $cashOnDeliveryBtnShow = $cashOnDeliveryBtnShow && $isOwnWayAllowed(StorefrontPaymentMethods::CASH_ON_DELIVERY);

        $inr = Currency::where(['symbol' => '₹'])->first();
        $usd = Currency::where(['code' => 'USD'])->first();
        $myr = Currency::where(['code' => 'MYR'])->first();

        $offlinePaymentMethods = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
        $paymentGatewayPublishedStatus = config('get_payment_publish_status') ?? 0;
        $offlinePaymentStatus = $isOwnWayAllowed(StorefrontPaymentMethods::OFFLINE_PAYMENT) ? getWebConfig(name: 'offline_payment') : null;
        $walletStatus = $isOwnWayAllowed(WaysToPay::WALLET) ? getWebConfig(name: 'wallet_status') : 0;

        $availablePaymentMethod = [];

        $cashOnDeliveryStatus = getWebConfig(name: 'cash_on_delivery');
        if ($cashOnDeliveryStatus && $cashOnDeliveryStatus['status'] && $cashOnDeliveryBtnShow) {
            $availablePaymentMethod = ['cash_on_delivery'];
        }

        if (getWebConfig(name: 'digital_payment') && !$this->storefrontPaymentMethods->isSwitchedOff(method: StorefrontPaymentMethods::DIGITAL_PAYMENT) && count($paymentGatewaysList) > 0) {
            $availablePaymentMethod = ['payment_gateways'];
        }

        if ($offlinePaymentStatus && $offlinePaymentStatus['status'] == 1 && count($offlinePaymentMethods) > 0) {
            $availablePaymentMethod = ['offline_payment'];
        }
        if (auth('customer')->check() && $walletStatus) {
            $availablePaymentMethod = ['wallet_status'];
        }

        if (session()->has('address_id') && session()->has('billing_address_id')) {
            return view(VIEW_FILE_NAMES['payment_details'], [
                'checkoutKey' => (string) Str::uuid(),
                'cashOnDeliveryBtnShow' => $cashOnDeliveryBtnShow,
                'cash_on_delivery' => $cashOnDeliveryStatus,
                'digital_payment' => getWebConfig(name: 'digital_payment'),
                'wallet_status' => $walletStatus,
                'waysHere' => $waysHere,
                'openPayment' => $openPayment,
                'emailAsked' => app(EmailAtTheDoor::class)->asks(request: $request, gateways: $paymentGatewaysList->pluck('key_name')),
                'isBasketBeingPaid' => $openPayment !== null && $door->openPaymentOf(request: $request) !== null,
                'offline_payment' => $offlinePaymentStatus,
                'coupon_discount' => $couponDiscount,
                'amount' => $amount,
                'inr' => $inr,
                'usd' => $usd,
                'myr' => $myr,
                'paymentGatewayPublishedStatus' => $paymentGatewayPublishedStatus,
                'payment_gateways_list' => $paymentGatewaysList,
                'offline_payment_methods' => $offlinePaymentMethods,
                'activeMinimumMethods' => count($availablePaymentMethod) > 0,
                // What the customer is told about customs duty before they pay (H1-09). Null on every order that crosses no border.
                'customsDuty' => $this->customsDutyQuote($request),
                'choosesTheWayOfDelivery' => app(OtoCheckout::class)->isOpen(),
                // And which tax is in the total of such an order (h:189). Null on every other order, and while the naming is off.
                'orderTax' => app(CheckoutCustomsQuote::class)->taxOfTheCart(
                    CartManager::get_cart_group_ids(request: $request, type: 'checked'),
                    $this->destinationOfThisCheckout()?->country,
                ),
                // Read here and not from `web_config`, which is built before the request's storefront is known.
                'acceptedDocuments' => $this->storefrontLegalPages->textsOfTheCheckout(pages: fn () => $this->cacheBusinessPagesTable()),
            ]);
        }

        Toastr::error(translate('incomplete_info'));
        return back();
    }

    /**
     * The payment methods this checkout may offer: the routing rules of this order, and then the methods this market can actually collect
     * its money with (D2-06, D2-05, GCC-05).
     *
     * The resolver hides or floats gateways by rules that match this order's total and destination
     * country; it never invents a gateway that was not already offered. With no active routing rule it
     * returns the codes unchanged, so the list keeps its original order and checkout behaves exactly as
     * it did before this hook existed. The returned collection preserves the same model shape the
     * payment view iterates (`->key_name`, `count()`), so the view is untouched.
     *
     * `MethodsThisMarketCanCollectWith` then asks the two questions the customer app's own method list has been asking since J-09.4, and
     * which this page was NOT asking: whether the gateway takes this market's currency at all, and whether the shop's account with that
     * provider has been confirmed live in this market. Both were asked at the START of a payment and not when the list was drawn, so a
     * Kuwaiti customer met the refusal after choosing a method rather than never seeing it. Being the same service, the website and the
     * app cannot disagree about which methods a market has. Dormant on both counts while storefront currencies are off and the capability
     * register's mode is `off`, which is every installation today, so this page's list is unchanged there.
     */
    private function resolvePaymentGateways(float $amount): \Illuminate\Support\Collection
    {
        $country = session('address_id') ? ShippingAddress::find(session('address_id'))?->country : null;

        // The platform's own gateways, and the methods this order may be paid later with: none while paying later is off, which is how it ships.
        // One company that stands in both lists is one way to pay, and the platform's own row of it comes first.
        $gateways = payment_gateways()->concat(app(BnplOffer::class)->rowsFor(amount: $amount))
            ->unique(static fn (object $gateway): string => PaymentGatewayCatalog::canonicalKey((string) $gateway->key_name));

        return app(MethodsThisMarketCanCollectWith::class)->keep(
            (new PaymentRoutingService())->applyToModels($gateways, usdAmountInDefaultCurrency(amount: $amount), $country),
        );
    }

    /** Asked by every door of the website before it reads a price or a shelf: how often, and whether this basket may be paid this way now. */
    private function assertMayOrder(Request $request, string $method): void
    {
        app(TriesAtCheckout::class)->countAnOrder(request: $request);
        app(WaysToPay::class)->assertMayPayANewOrder(
            method: $method,
            isAGuest: !auth('customer')->check(),
            cartGroupIds: CartManager::get_cart_group_ids(request: $request, type: 'checked'),
        );
        app(StartAtTheDoor::class)->assertMayPayWithoutAGateway(request: $request, method: $method, couponCode: session('coupon_code'), addressId: session('address_id'));
    }

    public function getCashOnDeliveryCheckoutComplete(Request $request): View|RedirectResponse|JsonResponse
    {
        if ($request['payment_method'] != 'cash_on_delivery') {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0, 'message' => translate('Something_went_wrong'),
                ]);
            }
            return back()->with('error', translate('Something_went_wrong'));
        }

        if ($answer = $this->answerOfAPageThatPlacedItsOrder(request: $request)) {
            return $answer;
        }
        $this->assertMayOrder(request: $request, method: StorefrontPaymentMethods::CASH_ON_DELIVERY);

        $response = OrderManager::checkValidationForCheckoutPages($request);
        if ($response['status'] == 0) {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0,
                    'message' => $response['message'][0] ?? translate('something_went_wrong.'),
                ]);
            }
            foreach ($response['message'] as $message) {
                Toastr::error($message);
            }
            return isset($response['redirect']) ? redirect($response['redirect']) : redirect('/');
        }

        // H1-06: the same engine the API asks, asked here too, so the website and the app refuse the same basket for the same reason. With
        // the cross-border switch off it answers allowed and this changes nothing.
        if ($shippingRefusal = $this->crossBorderRefusal(request: $request, method: PaymentMethodsOnTheRoute::CASH_ON_DELIVERY)) {
            if ($request->ajax()) {
                return response()->json(['status' => 0, 'message' => $shippingRefusal]);
            }
            Toastr::error($shippingRefusal);

            return back();
        }

        if ($routeRefusal = $this->routeRefusalFor(request: $request, method: PaymentMethodsOnTheRoute::CASH_ON_DELIVERY)) {
            if ($request->ajax()) {
                return response()->json(['status' => 0, 'message' => $routeRefusal]);
            }
            Toastr::error($routeRefusal);

            return back();
        }

        $cartListQuery = CartManager::getCartListQuery(type: 'checked');
        $productStockCheck = CartManager::product_stock_check($cartListQuery);
        $physicalProductExist = (bool)$cartListQuery->where('product_type', 'physical')->first();

        if (!$physicalProductExist) {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0,
                    'message' => translate('Something_went_wrong'),
                ]);
            }
            return back()->with('error', translate('Something_went_wrong'));
        }

        if (!$productStockCheck) {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0,
                    'message' => translate('the_following_items_in_your_cart_are_currently_out_of_stock'),
                ]);
            }
            Toastr::error(translate('the_following_items_in_your_cart_are_currently_out_of_stock'));
            return redirect()->route('shop-cart');
        }

        $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
        if ($verifyStatus['status'] == 0) {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0,
                    'message' => translate('Check_minimum_order_amount_requirement'),
                    'redirect' => route('shop-cart'),
                ]);
            }

            Toastr::info(translate('Check_minimum_order_amount_requirement'));
            return redirect()->route('shop-cart');
        }

        $addressRefusal = $this->storefrontAddresses->checkoutRefusal();
        if ($addressRefusal !== null) {
            if ($request->ajax()) {
                return response()->json([
                    'status' => 0,
                    'message' => $addressRefusal,
                    'redirect' => route('checkout-details'),
                ]);
            }
            Toastr::error($addressRefusal);
            return redirect()->route('checkout-details');
        }

        if (session('newCustomerRegister')) {
            $newCustomerRegister = session('newCustomerRegister');
            if (RegisteredCustomer::under(email: $newCustomerRegister['email'], phone: $newCustomerRegister['phone'])) {
                if ($request->ajax()) {
                    return response()->json([
                        'status' => 0,
                        'message' => translate('Already_registered'),
                    ]);
                }
                Toastr::error(translate('Already_registered'));
                return back();
            }

            $addCustomer = User::create([
                'name' => $newCustomerRegister['name'],
                'f_name' => $newCustomerRegister['name'],
                'l_name' => $newCustomerRegister['l_name'],
                'email' => $newCustomerRegister['email'],
                'phone' => $newCustomerRegister['phone'],
                'is_active' => 1,
                'password' => PasswordOfAPendingAccount::hashIn($newCustomerRegister),
                'referral_code' => $newCustomerRegister['referral_code'],
            ]);
            app(MarketingConsentChoice::class)->recordTheCarriedAnswers(
                customerId: (int) $addCustomer['id'],
                answers: $newCustomerRegister['marketing_consent'] ?? null,
            );
            session()->put('newRegisterCustomerInfo', $addCustomer);

            $guestID = session()->has('guest_id') ? session('guest_id') : 0;
            OrderManager::updateCustomerShippingAddressForOrder($guestID, $addCustomer['id'], session('address_id'));
            OrderManager::updateCustomerShippingAddressForOrder($guestID, $addCustomer['id'], session('billing_address_id'));
        }

        // The visitor's pick counts only while the platform is in multi-currency mode, which is the same first condition the two v1 writers of
        // this column apply (RestAPI/v1/OrderController and RestAPI/v1/OrderEditController both weigh their pick this way) and the same one
        // CheckoutCurrency::forOrder() opens with. Without it a session value left over from before an operator switched the shop to one
        // currency labels a cash order in money the shop does not trade in. What this route deliberately does NOT copy from those two is their
        // fallback to the platform's default when there is no pick: on the website this column has always stayed empty then, which is the
        // dormancy StorefrontCodOrderCurrencyTest::test_the_default_storefront_stores_exactly_what_it_stored_before pins.
        $pickedByTheVisitor = getWebConfig(name: 'currency_model') == 'multi_currency' ? session('currency_code') : null;

        $orderIds = OrderManager::generateOrder(data: [
            'order_status' => 'pending',
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
            'transaction_ref' => '',
            'coupon_code' => session('coupon_code'),
            'address_id' => session('address_id'),
            'billing_address_id' => session('billing_address_id'),
            'bring_change_amount' => $request['bring_change_amount'] ?? 0,
            // One question, asked the same way by this route and by the two v1 endpoints that write the same column: the
            // storefront's own currency where one is in force, and otherwise the visitor's pick exactly as this route has
            // always stored it -- INCLUDING when there is no pick and the column stays empty. Falling back to the platform
            // default here instead would answer for the default storefront too, which is the dormancy
            // StorefrontCodOrderCurrencyTest::test_the_default_storefront_stores_exactly_what_it_stored_before pins.
            'bring_change_amount_currency' => $this->storefrontCurrency->purchaseCurrencyCode(picked: $pickedByTheVisitor),
        ]);

        // generateOrder() returns an empty list when the order was refused inside its transaction — stock ran out between the pre-order
        // check and the write, or the coupon reached a limit of its own (I1-14). Nothing was created and nothing was taken, so the cart is
        // intact and the customer can simply try again. The sentence is the refusal's own where the writer named one: a customer whose
        // coupon is spent is told that, not to go and look for an item that ran out.
        if (empty($orderIds)) {
            $message = OrderRefused::message() ?? translate('sorry_an_item_in_your_cart_just_went_out_of_stock') . '. ' . translate('your_cart_has_not_been_changed');
            if ($request->ajax()) {
                return response()->json(['status' => 0, 'message' => $message], 200);
            }
            Toastr::error($message);

            return back();
        }

        $this->rememberTheOrdersOfThisSubmit(request: $request, orderIds: $orderIds);

        return $this->answerOfAPlacedOrder(request: $request);
    }

    /** @param list<int|string> $orderIds */
    private function rememberTheOrdersOfThisSubmit(Request $request, array $orderIds): void
    {
        session(['order_success_ids' => $orderIds, 'isNewCustomerInSession' => session('newCustomerRegister')]);
        session()->forget(['newCustomerRegister', 'newRegisterCustomerInfo']);
        OneOrderPerCheckoutSubmit::rememberOnTheWebsite(request: $request);
    }

    /**
     * A second click is answered as the first was. Goods that came into the basket since are another order: they are not called placed, and the page is
     * opened again for them.
     */
    private function answerOfAPageThatPlacedItsOrder(Request $request): RedirectResponse|JsonResponse|null
    {
        $placedAt = OneOrderPerCheckoutSubmit::placedOnTheWebsiteAt(request: $request, customerId: auth('customer')->id());
        if ($placedAt === null) {
            return null;
        }

        $hasNewGoods = Cart::query()
            ->whereIn('cart_group_id', CartManager::get_cart_group_ids(request: $request, type: 'checked'))
            ->where('is_checked', 1)
            ->where('updated_at', '>', $placedAt)
            ->exists();
        if (!$hasNewGoods) {
            return $this->answerOfAPlacedOrder(request: $request);
        }

        $message = translate('that_order_was_placed_already_this_page_shows_your_new_basket');
        if ($request->ajax()) {
            return response()->json(['status' => 0, 'message' => $message, 'redirect' => route('checkout-payment')]);
        }
        Toastr::info($message);

        return redirect()->route('checkout-payment');
    }

    private function answerOfAPlacedOrder(Request $request): RedirectResponse|JsonResponse
    {
        $redirectUrl = route(auth()->guard('customer')->check() ? 'account-oder' : 'home');

        return $request->ajax()
            ? response()->json(['status' => 1, 'message' => translate('Order_Placed_Successfully'), 'redirect' => $redirectUrl])
            : redirect($redirectUrl);
    }

    public function getOrderPlaceView(Request $request): View
    {
        $isNewCustomerInSession = session('newCustomerRegister');
        session()->forget('newCustomerRegister');
        session()->forget('newRegisterCustomerInfo');

        $orderIds = json_decode($request['orderIds'] ?? '', true);

        return view(VIEW_FILE_NAMES['order_complete'], [
            'order_ids' => $orderIds,
            'isNewCustomerInSession' => $isNewCustomerInSession,
        ]);
    }

    public function getOfflinePaymentCheckoutComplete(Request $request): View|RedirectResponse|JsonResponse
    {
        if ($request['payment_method'] != 'offline_payment') {
            return back()->with('error', translate('something_went_wrong'));
        }

        if ($answer = $this->answerOfAPageThatPlacedItsOrder(request: $request)) {
            return $answer;
        }
        $this->assertMayOrder(request: $request, method: StorefrontPaymentMethods::OFFLINE_PAYMENT);

        if (!session('address_id') && !session('billing_address_id')) {
            Toastr::error(translate('Please_update_address_information'));
            return redirect()->route('checkout-details');
        }

        $response = OrderManager::checkValidationForCheckoutPages($request);
        if ($response['status'] == 0) {
            foreach ($response['message'] as $message) {
                Toastr::error($message);
            }
            return isset($response['redirect']) ? redirect($response['redirect']) : redirect('/');
        }

        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        $carts = Cart::whereHas('product', function ($query) {
            return $query->active();
        })->with('product')->whereIn('cart_group_id', $cartGroupIds)->where(['is_checked' => 1])->get();

        $productStockCheck = CartManager::product_stock_check($carts);
        if (!$productStockCheck) {
            Toastr::error(translate('the_following_items_in_your_cart_are_currently_out_of_stock'));
            return redirect()->route('shop-cart');
        }

        $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
        if ($verifyStatus['status'] == 0) {
            Toastr::info(translate('Check_minimum_order_amount_requirement'));
            return redirect()->route('shop-cart');
        }

        if ($routeRefusal = $this->routeRefusalFor(request: $request, method: 'offline_payment')) {
            Toastr::error($routeRefusal);

            return back();
        }

        // An offline payment is a CLAIM the admin has to be able to check, so an id that names no OFFERED method is refused rather
        // than recorded as nothing: this used to place the order with an empty offline block. A request that names NO method at all
        // is left exactly as it was -- the Saudi baseline places one and is accepted (tests/Fixtures/SaudiGolden/offline_payment.json),
        // and requiring one there is the owner's call.
        $offlinePaymentInfo = [];

        if ($request->filled('method_id')) {
            $offeredMethods = app(OfferedOfflinePaymentMethod::class);
            $method = $offeredMethods->offered($request['method_id']);

            if ($method === null) {
                Toastr::error(translate('offline_payment_method_not_found'));

                return back();
            }

            $offlinePaymentInfo = $offeredMethods->detailsFor(method: $method, values: $request->all());
        }

        $addressRefusal = $this->storefrontAddresses->checkoutRefusal();
        if ($addressRefusal !== null) {
            Toastr::error($addressRefusal);
            return redirect()->route('checkout-details');
        }

        // D1-17: the same engine the app and the cash-on-delivery checkout ask. It was asked on ONE of the website's three checkouts, so
        // a basket the app refused was accepted here -- and the address guard above answers only half the question (whether this market
        // may send a parcel to that country), not what the PRODUCT is permitted to do, what the carrier is contracted to carry, whether a
        // regulated line has a recorded clearance, or whether the duty on the route can be determined at all. Asked before the guest's
        // account is created, for the reason the address refusal above is: a refusal must not leave an account behind with no order.
        if ($shippingRefusal = $this->crossBorderRefusal(request: $request, method: 'offline_payment')) {
            Toastr::error($shippingRefusal);

            return back();
        }

        if (session('newCustomerRegister')) {
            $newCustomerRegister = session('newCustomerRegister');
            if (RegisteredCustomer::under(email: $newCustomerRegister['email'], phone: $newCustomerRegister['phone'])) {
                Toastr::error(translate('Already_registered'));
                return back();
            }

            $addCustomer = User::create([
                'name' => $newCustomerRegister['name'],
                'f_name' => $newCustomerRegister['name'],
                'l_name' => $newCustomerRegister['l_name'],
                'email' => $newCustomerRegister['email'],
                'phone' => $newCustomerRegister['phone'],
                'is_active' => 1,
                'password' => PasswordOfAPendingAccount::hashIn($newCustomerRegister),
                'referral_code' => $newCustomerRegister['referral_code'],
            ]);
            app(MarketingConsentChoice::class)->recordTheCarriedAnswers(
                customerId: (int) $addCustomer['id'],
                answers: $newCustomerRegister['marketing_consent'] ?? null,
            );
            session()->put('newRegisterCustomerInfo', $addCustomer);

            $customerID = session()->has('guest_id') ? session('guest_id') : 0;
            ShippingAddress::where(['customer_id' => $customerID, 'is_guest' => 1, 'id' => session('address_id')])
                ->update(['customer_id' => $addCustomer['id'], 'is_guest' => 0]);
            ShippingAddress::where(['customer_id' => $customerID, 'is_guest' => 1, 'id' => session('billing_address_id')])
                ->update(['customer_id' => $addCustomer['id'], 'is_guest' => 0]);
        }

        $orderIds = OrderManager::generateOrder(data: [
            'order_status' => 'pending',
            'payment_method' => 'offline_payment',
            'payment_status' => 'unpaid',
            'transaction_ref' => '',
            'coupon_code' => session('coupon_code'),
            'address_id' => session('address_id'),
            'billing_address_id' => session('billing_address_id'),
            'payment_note' => $request['payment_note'],
            'offline_payment_info' => $offlinePaymentInfo,
        ]);

        // Same refusal signal as the cash-on-delivery checkout above: an empty list means the order was rolled back, for stock or for
        // the coupon's own limit, and nothing was created or taken.
        if (empty($orderIds)) {
            Toastr::error(OrderRefused::message() ?? translate('sorry_an_item_in_your_cart_just_went_out_of_stock') . '. ' . translate('your_cart_has_not_been_changed'));

            return back();
        }

        $this->rememberTheOrdersOfThisSubmit(request: $request, orderIds: $orderIds);

        return $this->answerOfAPlacedOrder(request: $request);
    }

    public function checkout_complete_wallet(Request $request): View|RedirectResponse|JsonResponse
    {
        if ($answer = $this->answerOfAPageThatPlacedItsOrder(request: $request)) {
            return $answer;
        }
        $this->assertMayOrder(request: $request, method: WaysToPay::WALLET);

        if (!session('address_id') && !session('billing_address_id')) {
            Toastr::error(translate('Please_update_address_information'));
            return redirect()->route('checkout-details');
        }

        $response = OrderManager::checkValidationForCheckoutPages($request);
        if ($response['status'] == 0) {
            foreach ($response['message'] as $message) {
                Toastr::error($message);
            }
            return isset($response['redirect']) ? redirect($response['redirect']) : redirect('/');
        }

        $vendorWiseCartList = OrderManager::processOrderGenerateData(data: [
            'coupon_code' => session('coupon_code') ?? '',
            'requestObj' => $request,
        ]);
        $paymentAmount = WhatTheCustomerPays::ofTheOrders($vendorWiseCartList);

        $user = Helpers::getCustomerInformation($request);
        // As in the API path: an emptied cart is sent back to the cart rather than charged 0.00. A free product in the cart is not this.
        if (empty($vendorWiseCartList)) {
            Toastr::info(translate('cart_is_empty'));

            return redirect()->route('shop-cart');
        }

        if ($routeRefusal = $this->routeRefusalFor(request: $request, method: 'pay_by_wallet')) {
            Toastr::error($routeRefusal);

            return back();
        }

        $walletDebit = WalletOrderDebit::forOrderAmount($paymentAmount);
        if (!$walletDebit->isCoveredBy(app(MarketBalanceReader::class)->wallet(customer: $user))) {
            Toastr::warning(translate('Inefficient_balance_in_your_wallet_to_pay_for_this_order') . '!!');
            return back();
        } else {
            $cart_group_ids = CartManager::get_cart_group_ids(type: 'checked');
            $carts = Cart::whereHas('product', function ($query) {
                    return $query->active();
                })->with('product')
                ->whereIn('cart_group_id', $cart_group_ids)
                ->where(['is_checked' => 1])->get();

            $productStockCheck = CartManager::product_stock_check($carts);
            if (!$productStockCheck) {
                Toastr::error(translate('the_following_items_in_your_cart_are_currently_out_of_stock'));
                return redirect()->route('shop-cart');
            }

            $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
            if ($verifyStatus['status'] == 0) {
                Toastr::info(translate('Check_minimum_order_amount_requirement'));
                return redirect()->route('shop-cart');
            }

            $addressRefusal = $this->storefrontAddresses->checkoutRefusal();
            if ($addressRefusal !== null) {
                Toastr::error($addressRefusal);
                return redirect()->route('checkout-details');
            }

            // D1-17: as on the offline-payment checkout above, and before the wallet is debited rather than after -- a cross-border refusal
            // found after the money has left the wallet is a refund and an apology.
            if ($shippingRefusal = $this->crossBorderRefusal(request: $request, method: 'pay_by_wallet')) {
                Toastr::error($shippingRefusal);

                return back();
            }

            try {
                $order_ids = OrderManager::generateOrder(data: [
                    'order_status' => 'confirmed',
                    'payment_method' => 'pay_by_wallet',
                    'payment_status' => 'paid',
                    'transaction_ref' => '',
                    'coupon_code' => session('coupon_code'),
                    'address_id' => session('address_id'),
                    'billing_address_id' => session('billing_address_id'),
                    'requestObj' => $request,
                    'walletPayment' => ['customerId' => $user->id],
                ]);
            } catch (WalletPaymentRefused) {
                Toastr::warning(translate('Inefficient_balance_in_your_wallet_to_pay_for_this_order') . '!!');
                return redirect()->route('shop-cart');
            }

            if (empty($order_ids)) {
                // generateOrder returns [] after rolling back its transaction (e.g. an item went out of
                // stock, a conditional stock decrement failed, or the coupon reached a limit of its own).
                // The wallet debit is written inside that transaction, so it rolled back too and the
                // customer was charged nothing.
                Toastr::error(OrderRefused::message() ?? translate('order_place_failed_please_try_again'));
                return redirect()->route('shop-cart');
            }

            foreach ($order_ids as $order_id) {
                OrderManager::generateReferBonusForFirstOrder(orderId: $order_id);
            }

        }

        OneOrderPerCheckoutSubmit::rememberOnTheWebsite(request: $request);
        if (session()->has('payment_mode') && session('payment_mode') == 'app') {
            return redirect()->route('payment-success');
        }

        $isNewCustomerInSession = session('newCustomerRegister');
        session(['order_success_ids' => $order_ids, 'isNewCustomerInSession' => $isNewCustomerInSession]);
        session()->forget('newCustomerRegister');
        session()->forget('coupon_discount');
        if(auth()->guard('customer')->check()) {
            return redirect()->route('account-oder');
        }
        return redirect()->route('home');
    }

    public function order_placed(): View
    {
        $isNewCustomerInSession = session('newCustomerRegister');
        session()->forget('newCustomerRegister');
        return view(VIEW_FILE_NAMES['order_complete'], compact('isNewCustomerInSession'));
    }

    public function shop_cart(Request $request): View|RedirectResponse
    {

        if (
            (auth('customer')->check() && Cart::ownedBy(shopperId: auth('customer')->id(), byAGuest: false)->count() > 0)
            || (getWebConfig(name: 'guest_checkout') && session()->has('guest_id') && session('guest_id'))
        ) {
            ProductManager::updateProductPriceInCartList(request: $request);

            // Analytics: the middle of the funnel. Recorded here rather than from the browser
            // because the server is the only side that knows what is actually in the cart — and
            // because a page load it can see for itself is not a client's to report.
            app(Analytics::class)->cartViewed(
                items: count(CartManager::getCartListQuery()),
                value: (float) CartManager::cart_grand_total(),
            );

            $topRatedShops = [];
            $newSellers = [];
            $currentDate = date('Y-m-d H:i:s');
            return view(VIEW_FILE_NAMES['cart_list'], compact('topRatedShops', 'newSellers', 'currentDate', 'request'));
        }
        Toastr::warning(translate('please_login_your_account'));
        return redirect('customer/auth/login');
    }

    public function seller_shop_product(Request $request, $id): RedirectResponse|JsonResponse
    {
        $shop = Shop::where('seller_id', $id)->firstOrFail();

        if (!$request->ajax()) {
            return redirect()->route('vendor-shop', ['slug' => $shop['slug']]);
        }

        $products = Product::active()->withCount('reviews')->with('shop')->where(['added_by' => 'seller'])
            ->where('user_id', $id)
            ->whereJsonContains('category_ids', [
                ['id' => strval($request->category_id)],
            ])
            ->paginate(12);

        return response()->json([
            'view' => view(VIEW_FILE_NAMES['products__ajax_partials'], compact('products'))->render(),
        ], 200);
    }

    public function getQuickView(Request $request): JsonResponse
    {
        $product = ProductManager::get_product($request['product_id']);
        abort_if($product === null, 404);
        $initialProductConfig = ProductManager::getInitialProductQuantity($product);

        $wishlist_status = Wishlist::where(['product_id' => $product->id, 'customer_id' => auth('customer')->id()])->count();
        $countOrder = OrderDetail::where('product_id', $product->id)->count();
        $countWishlist = Wishlist::where('product_id', $product->id)->count();
        $relatedProducts = Product::active()->with(['reviews'])->withCount('reviews')->where('category_ids', $product->category_ids)->where('id', '!=', $product->id)->limit(12)->get();
        $currentDate = date('Y-m-d');
        $productAuthorsInfo = $this->productService->getProductAuthorsInfo(product: $product);
        $productPublishingHouseInfo = $this->productService->getProductPublishingHouseInfo(product: $product);

        $temporary_close = getWebConfig(name: 'temporary_close');
        $inhouse_vacation = getWebConfig(name: 'vacation_add');

        $overallRating = getOverallRating($product?->reviews);
        $rating = getRating($product->reviews);
        $reviews_of_product = Review::where('product_id', $product->id)->latest()->paginate(2);
        $decimal_point_settings = getWebConfig(name: 'decimal_point_settings');
        $more_product_from_seller = Product::active()->withCount('reviews')->where('added_by', $product->added_by)->where('id', '!=', $product->id)->where('user_id', $product->user_id)->latest()->take(5)->get();
        $compareList = ProductCompare::where(['product_id' => $product->id, 'user_id' => auth('customer')->id()])->count();

        $firstVariationQuantity = $product['current_stock'];
        if (count(json_decode($product['variation'], true)) > 0) {
            $firstVariationQuantity = json_decode($product['variation'], true)[0]['qty'];
        }
        $firstVariationQuantity = $product['product_type'] == 'physical' ? $firstVariationQuantity : 999;
        return response()->json([
            'success' => 1,
            'product' => $product,
            'view' => view(VIEW_FILE_NAMES['product_quick_view_partials'], compact('product', 'countWishlist', 'countOrder', 'initialProductConfig',
                'relatedProducts', 'currentDate', 'productAuthorsInfo', 'productPublishingHouseInfo', 'wishlist_status', 'overallRating', 'rating', 'firstVariationQuantity', 'compareList'))->render(),
        ]);
    }

    public function discounted_products(Request $request): View|JsonResponse
    {
        $request['sort_by'] == null ? $request['sort_by'] == 'latest' : $request['sort_by'];

        $productData = Product::active()->with(['reviews'])->withCount('reviews');

        $query = $productData;

        if ($request['data_from'] == 'category') {
            $products = $productData->get();
            $product_ids = [];
            foreach ($products as $product) {
                foreach (json_decode($product['category_ids'], true) as $category) {
                    if ($category['id'] == $request['id']) {
                        $product_ids[] = $product['id'];
                    }
                }
            }
            $query = $productData->whereIn('id', $product_ids);
        }

        if ($request['data_from'] == 'brand') {
            $query = $productData->where('brand_id', $request['id']);
        }

        if ($request['data_from'] == 'latest') {
            $query = $productData->orderBy('id', 'DESC');
        }

        if ($request['data_from'] == 'top-rated') {
            $reviews = Review::select('product_id', DB::raw('AVG(rating) as count'))
                ->groupBy('product_id')
                ->orderBy("count", 'desc')->get();
            $product_ids = [];
            foreach ($reviews as $review) {
                $product_ids[] = $review['product_id'];
            }
            $query = $productData->whereIn('id', $product_ids);
        }

        if ($request['data_from'] == 'best-selling') {
            $details = OrderDetail::with('product')
                ->select('product_id', DB::raw('COUNT(product_id) as count'))
                ->groupBy('product_id')
                ->orderBy("count", 'desc')
                ->get();
            $product_ids = [];
            foreach ($details as $detail) {
                $product_ids[] = $detail['product_id'];
            }
            $query = $productData->whereIn('id', $product_ids);
        }

        if ($request['data_from'] == 'most-favorite') {
            $details = Wishlist::with('product')
                ->select('product_id', DB::raw('COUNT(product_id) as count'))
                ->groupBy('product_id')
                ->orderBy("count", 'desc')
                ->get();
            $product_ids = [];
            foreach ($details as $detail) {
                $product_ids[] = $detail['product_id'];
            }
            $query = $productData->whereIn('id', $product_ids);
        }

        if ($request['data_from'] == 'featured') {
            $query = Product::with(['reviews'])->active()->where('featured', 1);
        }

        if ($request['data_from'] == 'search') {
            $key = searchTerms($request['name']);
            $query = $productData->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%");
                }
            });
        }

        if ($request['data_from'] == 'discounted_products') {
            $query = Product::with(['reviews'])->active()->where('discount', '!=', 0);
        }

        if ($request['sort_by'] == 'latest') {
            $fetched = $query->latest();
        } elseif ($request['sort_by'] == 'low-high') {
            $fetched = $query->orderBy('unit_price', 'ASC');
        } elseif ($request['sort_by'] == 'high-low') {
            $fetched = $query->orderBy('unit_price', 'DESC');
        } elseif ($request['sort_by'] == 'a-z') {
            $fetched = $query->orderBy('name', 'ASC');
        } elseif ($request['sort_by'] == 'z-a') {
            $fetched = $query->orderBy('name', 'DESC');
        } else {
            $fetched = $query;
        }

        // Each end of the range on its own, through the one reader (PriceFilter). This was an OR feeding a `whereBetween` that needed
        // BOTH ends, and the absent end converted to 0.0: `?min_price=100` with no maximum asked for `unit_price between 100 and 0`,
        // which is no products at all, on every single-currency store. A word converted to 0.0 the same way, and on a multi-currency
        // store whose code is USD the converter hands the raw value straight to the query.
        $minPrice = PriceFilter::askedFor($request['min_price'] ?? null);
        $maxPrice = PriceFilter::askedFor($request['max_price'] ?? null);
        if ($minPrice !== null) {
            $fetched = $fetched->where('unit_price', '>=', Helpers::convert_currency_to_usd($minPrice));
        }
        if ($maxPrice !== null) {
            $fetched = $fetched->where('unit_price', '<=', Helpers::convert_currency_to_usd($maxPrice));
        }

        $data = [
            'id' => $request['id'],
            'name' => $request['name'],
            'data_from' => $request['data_from'],
            'sort_by' => $request['sort_by'],
            'page_no' => $request['page'],
            'min_price' => $request['min_price'],
            'max_price' => $request['max_price'],
        ];

        $products = $fetched->paginate(5)->appends($data);

        if ($request->ajax()) {
            return response()->json([
                'view' => view(VIEW_FILE_NAMES['products__ajax_partials'], compact('products'))->render()
            ], 200);
        }
        if ($request['data_from'] == 'category') {
            $data['brand_name'] = Category::find((int)$request['id'])->name;
        }
        if ($request['data_from'] == 'brand') {
            $data['brand_name'] = Brand::active()->find((int)$request['id'])->name;
        }

        return view(VIEW_FILE_NAMES['products_view_page'], compact('products', 'data'), $data);

    }

    public function viewWishlist(Request $request): View
    {
        $brand_setting = getWebConfig(name: 'product_brand');

        $wishlists = Wishlist::with([
                'productFullInfo' => function ($query) {
                    $query->with(['brand', 'digitalVariation', 'seller.shop', 'clearanceSale' => function ($query) {
                        $query->active();
                    }]);
                },
                'productFullInfo.compareList' => function ($query) {
                    return $query->where('user_id', auth('customer')->id() ?? 0);
                }
            ])
            ->whereHas('wishlistProduct', function ($q) use ($request) {
                $q->when($request['search'], function ($query) use ($request) {
                    $query->where(function ($query) use ($request) {
                        $query->namedLike((string) $request['search'])
                            ->orWhereHas('category', fn ($category) => $category->namedLike((string) $request['search']));
                    });
                });
            })
            ->where('customer_id', auth('customer')->id())->paginate(15);

        CustomerManager::onlyUpdateCustomerCompareAndWishListSession(userId: auth('customer')->id());
        return view(VIEW_FILE_NAMES['account_wishlist'], compact('wishlists', 'brand_setting'));
    }

    public function storeWishlist(Request $request)
    {
        if ($request->ajax()) {
            if (auth('customer')->check()) {
                $wishlist = Wishlist::where('customer_id', auth('customer')->id())->where('product_id', $request->product_id)->first();
                if ($wishlist) {
                    $wishlist->delete();

                    $countWishlist = Wishlist::whereHas('wishlistProduct', function ($q) {
                        return $q;
                    })->where('customer_id', auth('customer')->id())->count();
                    $product_count = Wishlist::where(['product_id' => $request->product_id])->count();

                    session()->forget('wish_list');
                    session()->put('wish_list', Wishlist::whereHas('product', function ($query) {
                        return $query->active();
                    })->where('customer_id', auth('customer')->user()->id)->pluck('product_id')->toArray());

                    return response()->json([
                        'error' => translate("product_removed_from_the_wishlist"),
                        'value' => 2,
                        'count' => $countWishlist,
                        'product_count' => $product_count
                    ]);

                } else {
                    $wishlist = new Wishlist;
                    $wishlist->customer_id = auth('customer')->id();
                    $wishlist->product_id = $request->product_id;
                    $wishlist->save();

                    $countWishlist = Wishlist::whereHas('wishlistProduct', function ($q) {
                        return $q;
                    })->where('customer_id', auth('customer')->id())->count();

                    $product_count = Wishlist::where(['product_id' => $request->product_id])->count();
                    session()->forget('wish_list');
                    session()->put('wish_list', Wishlist::whereHas('product', function ($query) {
                        return $query->active();
                    })->where('customer_id', auth('customer')->user()->id)->pluck('product_id')->toArray());

                    return response()->json([
                        'success' => translate("Product has been added to wishlist"),
                        'value' => 1, 'count' => $countWishlist,
                        'id' => $request->product_id,
                        'product_count' => $product_count
                    ]);
                }

            } else {
                return response()->json(['error' => translate('please_login_your_account'), 'value' => 0]);
            }
        }
    }

    public function deleteWishlist(Request $request): JsonResponse|RedirectResponse
    {
        $this->wishlist->where(['product_id' => $request['id'], 'customer_id' => auth('customer')->id()])->delete();
        $data = translate('product_has_been_remove_from_wishlist') . '!';
        $wishlists = $this->wishlist->where('customer_id', auth('customer')->id())->paginate(15);
        $brand_setting = getWebConfig(name: 'product_brand');
        session()->forget('wish_list');
        session()->put('wish_list', $this->wishlist->whereHas('product', function ($query) {
            return $query->active();
        })->where('customer_id', auth('customer')->id())->pluck('product_id')->toArray());
        if ($request->ajax()) {
            return response()->json([
                'success' => $data,
                'message' => translate('product_has_been_removed_from_wishlist'),
                'count' => count($wishlists),
                'id' => $request->id,
                'wishlist' => view(VIEW_FILE_NAMES['account_wishlist_partials'], compact('wishlists', 'brand_setting'))->render(),
            ]);
        }

        Toastr::success(translate('product_has_been_removed_from_wishlist'));
        return back();
    }

    public function deleteAllWishListItems(): RedirectResponse
    {
        $this->wishlist->where('customer_id', auth('customer')->id())->delete();
        session()->forget('wish_list');
        session()->put('wish_list', $this->wishlist->where('customer_id', auth('customer')->id())->pluck('product_id')->toArray());
        return redirect()->back();
    }

    public function contact_store(Request $request): RedirectResponse
    {
        $result = RecaptchaService::verificationStatus(request: $request, session: 'default_captcha_value_contact', action: 'contact');
        if ($result && !$result['status']) {
            Toastr::error($result['message']);
            return back();
        }
        $request->validate([
            'mobile_number' => 'required|max:20',
            'subject' => 'required',
            'message' => 'required',
            'email' => 'email',
        ], [
            'mobile_number.required' => translate('phone_number_is_required'),
            'mobile_number.max' => translate('The_phone_number_may_not_be_greater_than_20_characters'),
            'subject.required' => translate('Subject_is_Empty'),
            'message.required' => translate('Message_is_Empty'),
        ]);

        $numericPhoneValue = preg_replace('/[^0-9]/', '', $request['mobile_number']);
        $numericLength = strlen($numericPhoneValue);
        if ($numericLength < 4 || $numericLength > 20) {
            $request->validate([
                'mobile_number' => 'min:5|max:20',
            ], [
                'mobile_number.min' => translate('The_phone_number_must_be_at_least_4_characters'),
                'mobile_number.max' => translate('The_phone_number_may_not_be_greater_than_20_characters'),
            ]);
        }

        $contact = new Contact;
        $contact->name = $request['name'];
        $contact->email = $request['email'];
        $contact->mobile_number = $request['mobile_number'];
        $contact->subject = $request['subject'];
        $contact->message = $request['message'];
        $contact->save();
        Toastr::success(translate('Your_Message_Send_Successfully'));
        return back();
    }

    public function order_note(Request $request): JsonResponse
    {
        if ($request->has('order_note')) {
            session::put('order_note', $request['order_note']);
        }
        $response = OrderManager::checkValidationForCheckoutPages($request);
        return response()->json($response);
    }

    public function getDigitalProductDownload($id, Request $request): JsonResponse
    {
        $orderDetailsData = OrderDetail::with('order.customer')->find($id);
        if ($orderDetailsData) {
            if ($orderDetailsData->order->payment_status !== "paid") {
                return response()->json([
                    'status' => 0,
                    'message' => translate('Payment_must_be_confirmed_first') . ' !!',
                ]);
            };

            if ($orderDetailsData->order->is_guest) {
                $customerEmail = $orderDetailsData->order->shipping_address_data ? $orderDetailsData->order->shipping_address_data->email : ($orderDetailsData->order->billing_address_data ? $orderDetailsData->order->billing_address_data->email : '');

                $customerPhone = $orderDetailsData->order->shipping_address_data ? $orderDetailsData->order->shipping_address_data->phone : ($orderDetailsData->order->billing_address_data ? $orderDetailsData->order->billing_address_data->phone : '');

                $customerData = ['email' => $customerEmail, 'phone' => $customerPhone];
                return self::getDigitalProductDownloadProcess(orderDetailsData: $orderDetailsData, customer: $customerData);
            } else {
                if (auth('customer')->check() && auth('customer')->user()->id == $orderDetailsData->order->customer->id) {
                    $checkFilePath = $this->digitalFileAddresses->answerForTheBuyer(orderDetail: $orderDetailsData);
                    $filePath = $checkFilePath['path'];
                    $fileName = $checkFilePath['key'];
                    $fileExist = $checkFilePath['status'] == 200;

                    if (!is_null($fileName) && $fileExist) {
                        return response()->json([
                            'status' => 1,
                            'file_path' => $filePath,
                            'file_name' => $fileName,
                        ]);
                    } else {
                        return response()->json([
                            'status' => 0,
                            'message' => translate('file_not_found'),
                        ]);
                    }
                } else {
                    $customerData = ['email' => $orderDetailsData->order->customer->email ?? '', 'phone' => $orderDetailsData->order->customer->phone ?? ''];
                    return self::getDigitalProductDownloadProcess(orderDetailsData: $orderDetailsData, customer: $customerData);
                }
            }
        } else {
            return response()->json([
                'status' => 0,
                'message' => translate('Order_not_found') . ' !',
            ]);
        }
    }

    /** The file of an order line, streamed to the signed address that the website handed out after its checks; the order must still be paid. */
    public function getDigitalProductDownloadFile($id): BinaryFileResponse|JsonResponse
    {
        $orderDetailsData = OrderDetail::with('order')->findOrFail($id);
        if ($orderDetailsData->order->payment_status !== 'paid') {
            return response()->json(['status' => 0, 'message' => translate('Payment_must_be_confirmed_first') . ' !!'], 403);
        }

        return $this->digitalFiles->download(name: $orderDetailsData->deliveredDigitalFile())
            ?? response()->json(['status' => 0, 'message' => translate('file_not_found')], 404);
    }

    public function getDigitalProductDownloadOtpVerify(Request $request): JsonResponse
    {
        $verification = DigitalProductOtpVerification::where(['token' => $request->otp, 'order_details_id' => $request->order_details_id])->first();
        $orderDetailsData = OrderDetail::with('order.customer')->find($request->order_details_id);

        // Before the code is looked at, which is spent once it was right.
        if ($orderDetailsData && !$orderDetailsData->isOfAPaidOrder()) {
            return response()->json(['status' => 0, 'message' => translate('Payment_must_be_confirmed_first') . ' !!']);
        }

        if ($verification) {
            $fileName = '';
            $fileExist = false;
            if ($orderDetailsData) {
                $checkFilePath = $this->digitalFileAddresses->answerForTheBuyer(orderDetail: $orderDetailsData);
                $filePath = $checkFilePath['path'];
                $fileName = $checkFilePath['key'];
                $fileExist = $checkFilePath['status'] == 200;
            }

            DigitalProductOtpVerification::where(['token' => $request->otp, 'order_details_id' => $request->order_details_id])->delete();

            if (!is_null($fileName) && $fileExist) {
                return response()->json([
                    'status' => 1,
                    'file_path' => $filePath,
                    'file_name' => $fileName,
                    'message' => translate('successfully_verified'),
                ]);
            } else {
                return response()->json([
                    'status' => 0,
                    'message' => translate('file_not_found'),
                ]);
            }
        } else {
            return response()->json([
                'status' => 0,
                'message' => translate('The_OTP_is_incorrect') . ' !',
            ]);
        }
    }

    public function getDigitalProductDownloadOtpReset(Request $request): JsonResponse
    {
        $line = OrderDetail::with('order')->find($request->order_details_id);
        if ($line?->order && !$line->isOfAPaidOrder()) {
            return response()->json(['status' => 0, 'message' => translate('Payment_must_be_confirmed_first') . ' !!']);
        }

        $tokenInfo = DigitalProductOtpVerification::where(['order_details_id' => $request->order_details_id])->first();
        $otpIntervalTime = app(OneTimeCodeResendInterval::class)->seconds();
        if (isset($tokenInfo) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($tokenInfo->created_at)) {
            $timeCount = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($tokenInfo->created_at);

            return response()->json([
                'status' => 0,
                'time_count' => waitingTime(seconds: $timeCount),
                'message' => translate('please_try_again_after') . ' ' . waitingTime(seconds: $timeCount)
            ]);
        } else {
            $guestEmail = '';
            $guestPhone = '';
            $token = random_int(100000, 999999);

            $orderDetailsData = OrderDetail::with('order.customer')->find($request['order_details_id']);
            if (!$orderDetailsData?->order) {
                return response()->json(['status' => 0, 'message' => translate('order_not_found')], 404);
            }

            try {
                if ($orderDetailsData->order->is_guest) {
                    if ($orderDetailsData->order->shipping_address_data) {
                        $guestName = $orderDetailsData->order->shipping_address_data ? $orderDetailsData->order->shipping_address_data->contact_person_name : null;
                        $guestEmail = $orderDetailsData->order->shipping_address_data ? $orderDetailsData->order->shipping_address_data->email : null;
                        $guestPhone = $orderDetailsData->order->shipping_address_data ? $orderDetailsData->order->shipping_address_data->phone : null;
                    } else {
                        $guestName = $orderDetailsData->order->billing_address_data ? $orderDetailsData->order->billing_address_data->contact_person_name : null;
                        $guestEmail = $orderDetailsData->order->billing_address_data ? $orderDetailsData->order->billing_address_data->email : null;
                        $guestPhone = $orderDetailsData->order->billing_address_data ? $orderDetailsData->order->billing_address_data->phone : null;
                    }
                } else {
                    $guestName = $orderDetailsData->order->customer->f_name;
                    $guestEmail = $orderDetailsData->order->customer->email;
                    $guestPhone = $orderDetailsData->order->customer->phone;
                }
            } catch (\Throwable $th) {

            }

            $verifyData = [
                'order_details_id' => $orderDetailsData->id,
                'token' => $token,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            DigitalProductOtpVerification::updateOrInsert(['identity' => $guestEmail, 'order_details_id' => $orderDetailsData->id], $verifyData);
            DigitalProductOtpVerification::updateOrInsert(['identity' => $guestPhone, 'order_details_id' => $orderDetailsData->id], $verifyData);

            $emailServicesSmtp = getWebConfig(name: 'mail_config');
            if ($emailServicesSmtp['status'] == 0) {
                $emailServicesSmtp = getWebConfig(name: 'mail_config_sendgrid');
            }

            if ($emailServicesSmtp['status'] == 1) {
                try {
                    $data = [
                        'userName' => $guestName,
                        'userType' => 'customer',
                        'templateName' => 'digital-product-otp',
                        'subject' => translate('verification_code'),
                        'title' => translate('verification_code') . '!',
                        'verificationCode' => $token,
                    ];
                    event(new DigitalProductOtpVerificationEvent(email: $guestEmail, data: $data));
                    $mailStatus = 1;
                } catch (\Exception $exception) {
                    $mailStatus = 0;
                }
            } else {
                $mailStatus = 0;
            }

            $response = SMSModule::sendCentralizedSMS($guestPhone, $token);
            $smsStatus = $response == 'success' ? 1 : 0;

            return response()->json([
                'mail_status' => $mailStatus,
                'sms_status' => $smsStatus,
                'status' => ($mailStatus || $smsStatus) ? 1 : 0,
                'new_time' => $otpIntervalTime,
                'message' => ($mailStatus || $smsStatus) ? translate('OTP_sent_successfully') : translate('OTP_sent_fail'),
            ]);

        }
    }

    public function getDigitalProductDownloadProcess($orderDetailsData, $customer): JsonResponse
    {
        $status = 2;
        $emailServicesSmtp = getWebConfig(name: 'mail_config');
        if (($emailServicesSmtp['status'] ?? 0) == 0) {
            $emailServicesSmtp = getWebConfig(name: 'mail_config_sendgrid');
        }

        $paymentPublishedStatus = config('get_payment_publish_status') ?? 0;

        if ($paymentPublishedStatus == 1) {
            $smsConfigStatus = Setting::where(['settings_type' => 'sms_config', 'is_active' => 1])->count() > 0 ? 1 : 0;
        } else {
            $smsConfigStatus = Setting::where(['settings_type' => 'sms_config', 'is_active' => 1])->whereIn('key_name', Helpers::getDefaultSMSGateways())->count() > 0 ? 1 : 0;
        }

        if (($emailServicesSmtp['status'] ?? 0) || $smsConfigStatus) {
            $token = random_int(100000, 999999);
            if ($customer['email'] == '' && $customer['phone'] == '') {
                return response()->json([
                    'status' => $status,
                    'file_path' => '',
                    'view' => view(VIEW_FILE_NAMES['digital_product_order_otp_verify_failed'])->render(),
                ]);
            }

            $verificationData = DigitalProductOtpVerification::whereIn('identity', array_filter([$customer['email'], $customer['phone']]))->where('order_details_id', $orderDetailsData->id)->latest()->first();

            if (isset($verificationData) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($verificationData->created_at)) {
                $timeCount = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($verificationData->created_at);
                return response()->json([
                    'status' => $status,
                    'file_path' => '',
                    'view' => view(VIEW_FILE_NAMES['digital_product_order_otp_verify'], ['orderDetailID' => $orderDetailsData->id, 'time_count' => $timeCount])->render(),
                ]);
            } else {
                $verifyData = [
                    'order_details_id' => $orderDetailsData->id,
                    'token' => $token,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                DigitalProductOtpVerification::updateOrInsert(['identity' => $customer['email'], 'order_details_id' => $orderDetailsData->id], $verifyData);
                DigitalProductOtpVerification::updateOrInsert(['identity' => $customer['phone'], 'order_details_id' => $orderDetailsData->id], $verifyData);

                $resetData = DigitalProductOtpVerification::whereIn('identity', array_filter([$customer['email'], $customer['phone']]))->where('order_details_id', $orderDetailsData->id)->latest()->first();
                $otpResendTime = app(OneTimeCodeResendInterval::class)->seconds();
                $tokenTime = Carbon::parse($resetData->created_at);
                $convertTime = $tokenTime->addSeconds((int)$otpResendTime);
                $timeCount = $convertTime > Carbon::now() ? Carbon::now()->diffInSeconds($convertTime) : 0;
                $mailStatus = 0;

                if ($emailServicesSmtp['status'] == 1) {
                    $emailFirstPart = explode('@', $customer['email']);
                    try {
                        $data = [
                            'userName' => $customer['f_name'] ?? $emailFirstPart[0],
                            'userType' => 'customer',
                            'templateName' => 'digital-product-otp',
                            'subject' => translate('verification_code'),
                            'title' => translate('verification_code') . '!',
                            'verificationCode' => $token,
                        ];
                        event(new DigitalProductOtpVerificationEvent(email: $customer['email'], data: $data));
                        $mailStatus = 1;
                    } catch (\Exception $exception) {
                    }
                }

                $response = SMSModule::sendCentralizedSMS($customer['phone'], $token);

                $smsStatus = ($response != 'success' || $smsConfigStatus == 0) ? 0 : 1;
                if ($mailStatus || $smsStatus) {
                    return response()->json([
                        'status' => $status,
                        'file_path' => '',
                        'view' => view(VIEW_FILE_NAMES['digital_product_order_otp_verify'], ['orderDetailID' => $orderDetailsData->id, 'time_count' => $timeCount])->render(),
                    ]);
                } else {
                    return response()->json([
                        'status' => $status,
                        'file_path' => '',
                        'view' => view(VIEW_FILE_NAMES['digital_product_order_otp_verify_failed'])->render(),
                    ]);
                }
            }
        } else {
            return response()->json([
                'status' => $status,
                'file_path' => '',
                'view' => view(VIEW_FILE_NAMES['digital_product_order_otp_verify_failed'])->render(),
            ]);
        }
    }


    public function subscription(Request $request): RedirectResponse
    {
        $request->validate([
            'subscription_email' => 'required|email'
        ]);
        $customerId = auth('customer')->id();

        app(NewsletterSignup::class)->signUp(email: (string) $request['subscription_email'], customerId: $customerId === null ? null : (int) $customerId)
            ? Toastr::success(translate('Your_subscription_successfully_done'))
            : Toastr::info(translate('You_already_subscribed_this_site'));

        if (str_contains(url()->previous(), 'checkout-complete') || str_contains(url()->previous(), 'web-payment')) {
            return redirect()->route('home');
        }
        return back();
    }

    public function review_list_product(Request $request): JsonResponse
    {
        $request->validate([
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            //
            // The floor is ZERO here, not one: this method pages by `$request['offset'] + 1`, so `offset=0` is the FIRST page. It was
            // given the one-based floor when these rules were written and answered "The offset must be at least 1." to page one.
            'offset' => PagedList::PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);

        $productId = $request['product_id'];
        abort_unless(is_scalar($productId) && Product::active()->whereKey($productId)->exists(), 404);
        $productReviews = ReviewSort::asked(sort: $request['sort'])->applyTo(reviews: Review::where('product_id', $productId))->latest()->paginate(2, ['*'], 'page', $request['offset'] + 1);
        return response()->json([
            'productReview' => view(VIEW_FILE_NAMES['product_reviews_partials'], compact('productReviews'))->render(),
            'not_empty' => $productReviews->count(),
            'checkReviews' => $productReviews->count(),
        ]);
    }

    public function getShopReviewList(Request $request): JsonResponse
    {
        $request->validate([
            // How many rows and which page. `nullable` and not `required`: this route has never asked for either field, and
            // ->paginate(null, ..., null) is fifteen rows of page one, so requiring them would refuse a call that works today.
            // Unbounded, a word was a TypeError and a size below zero a bare OFFSET no engine parses (PagedList).
            //
            // The floor is ZERO here, not one: this method pages by `$request['offset'] + 1`, so `offset=0` is the FIRST page. It was
            // given the one-based floor when these rules were written and answered "The offset must be at least 1." to page one.
            'offset' => PagedList::PAGE_RULES_WHERE_THE_FIRST_PAGE_IS_ZERO,
            'limit' => PagedList::SIZE_RULES_WHERE_PAGING_IS_OPTIONAL,
        ]);

        $sellerId = 0;
        if ($request['shop_id'] != 0) {
            $sellerId = Shop::where('id', $request['shop_id'])->first()->seller_id;
        }
        $getProductIds = Product::active()
            ->when($request['shop_id'] == 0, function ($query) {
                return $query->where(['added_by' => 'admin']);
            })
            ->when($request['shop_id'] != 0, function ($query) use ($sellerId) {
                return $query->where(['added_by' => 'seller', 'user_id' => $sellerId]);
            })
            ->pluck('id')->toArray();

        $productReviews = Review::active()->whereIn('product_id', $getProductIds)->latest()->paginate(4, ['*'], 'page', $request['offset'] + 1);
        $checkReviews = Review::active()->whereIn('product_id', $getProductIds)->latest()->paginate(4, ['*'], 'page', ($request['offset'] + 1));

        return response()->json([
            'productReview' => view(VIEW_FILE_NAMES['product_reviews_partials'], compact('productReviews'))->render(),
            'not_empty' => $productReviews->count(),
            'checkReviews' => $checkReviews->count(),
        ]);
    }

    public function product_view_style(Request $request): JsonResponse
    {
        Session::put('product_view_style', $request['value']);
        return response()->json([
            'message' => translate('View_style_updated') . "!",
        ]);
    }

    public function pay_offline_method_list(Request $request): JsonResponse
    {
        $method = app(OfferedOfflinePaymentMethod::class)->offered($request['method_id']);

        $vendorWiseCartList = \App\Utils\OrderManager::processOrderGenerateData(data: [
            'coupon_code' => session('coupon_code') ?? '',
            'address_id' => session('address_id'),
            'billing_address_id' => session('billing_address_id'),
        ]);

        $vendorWiseCartListCollection = collect($vendorWiseCartList);
        $referralDiscount = $vendorWiseCartListCollection?->sum('refer_and_earn_discount') ?? 0;
        $grandTotal = $vendorWiseCartListCollection?->sum('grand_total') ?? 0;
        $freeDeliveryDiscount = $vendorWiseCartListCollection?->sum('free_delivery_discount') ?? 0;
        $couponDiscount = session()->has('coupon_discount') ? session('coupon_discount') : 0;
        $totalTax = $vendorWiseCartListCollection?->sum('total_tax_amount') ?? 0;
        $totalOfflineAmount = $grandTotal - $referralDiscount - $freeDeliveryDiscount - $couponDiscount + $totalTax;
        if($request->filled('edit_due_amount')){
            $totalOfflineAmount = $request->edit_due_amount;
        }
        return response()->json([
            'methodHtml' => view(VIEW_FILE_NAMES['pay_offline_method_list_partials'], compact('method', 'totalOfflineAmount'))->render(),
        ]);
    }

}
