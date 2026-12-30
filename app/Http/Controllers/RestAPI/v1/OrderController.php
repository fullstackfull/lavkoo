<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Services\Checkout\TriesAtCheckout;
use App\Services\Checkout\WaysToPay;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Identity\GuestIdentifier;
use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Refund\RefundClaims;
use App\Services\Refund\WhenACustomerMayAskForARefund;
use App\Services\Wallet\MarketBalanceReader;
use App\Services\Identity\OneTimeCodeResendInterval;
use App\Services\Identity\RegisteredCustomer;
use App\Services\Loyalty\TheOrdersLoyaltyReward;
use App\Services\Loyalty\WhenARefundWouldTakePointsBelowZero;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Payments\CheckoutCurrency;
use App\Enums\Address\AddressChannel;
use App\Events\DigitalProductOtpVerificationEvent;
use App\Events\RefundEvent;
use App\Http\Controllers\Controller;
use App\Services\Address\OrderAddressService;
use App\Services\Address\StorefrontAddressService;
use App\Services\DigitalFileAddressService;
use App\Services\DigitalProductFileService;
use App\Services\Customer\WalletOrderDebit;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Http\Requests\API\v1\RefundStoreRequest;
use App\Models\Cart;
use App\Models\Currency;
use App\Models\DigitalProductOtpVerification;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\OrderDetailsRewards;
use App\Models\RefundRequest;
use App\Models\Setting;
use App\Models\ShippingAddress;
use App\Services\OrderService;
use App\Services\Wallet\WalletPaymentRefused;
use App\Traits\CommonTrait;
use App\Traits\FileManagerTrait;
use App\Traits\SmsGateway;
use App\Models\User;
use App\Utils\CartManager;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Utils\ImageManager;
use App\Services\Checkout\OrderRefused;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Services\Storefront\RefundOrderMoney;
use App\Services\Shipping\ShippingEligibility;
use App\Utils\OrderManager;
use App\Utils\PlainFileName;
use App\Utils\SMSModule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderController extends Controller
{
    use CommonTrait, FileManagerTrait;

    /** Wrong codes for one order line before the download is locked, and for how long: the code is four digits. */
    private const DIGITAL_DOWNLOAD_OTP_ATTEMPTS = 5;
    private const DIGITAL_DOWNLOAD_OTP_LOCK_SECONDS = 900;

    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderAddressService $orderAddresses,
        private readonly StorefrontAddressService $storefrontAddresses,
        private readonly DigitalProductFileService $digitalFiles,
        private readonly DigitalFileAddressService $digitalFileAddresses,
        private readonly StorefrontCurrency $storefrontCurrency,
        private readonly GuestIdentifier $guests,
    )
    {
    }

    /**
     * Refuses an order before anything is created, registered or charged when the address it names is not the caller's, is gone, or
     * is an old Saudi address that has to be completed first. The answer keeps the {message} shape these endpoints already use.
     */
    /**
     * Why this basket may not be shipped: no way of sending it was chosen, or the address it names is refused by the one engine that answers it (H1-06). Null when it may.
     *
     * Every door of the website asks the first question, and so does the gateways' door for the app. These three left it to the app's own cart, and ask it with them now.
     *
     * Asked BEFORE payment, beside the other pre-payment guards, because a cross-border refusal discovered after the money is taken is a
     * refund and an apology. With the cross-border switch off the engine answers allowed for everything, so only the first question is asked.
     *
     * @param list<int|string> $cartGroupIds
     */
    private function shippingRefusal(array $cartGroupIds, mixed $user, Request $request): ?JsonResponse
    {
        // A shop that never said who ships has nothing to choose from: it charges what each product says ({@see CartManager::updateProductShippingCost()}).
        $offersAChoice = $cartGroupIds !== [] && getWebConfig(name: 'shipping_method');
        if ($offersAChoice && (OrderManager::checkValidationForCheckoutPages($request)['errorType'] ?? null) === 'empty-shipping') {
            return response()->json(['message' => translate('select_shipping_method')], 403);
        }

        if (!ShippingEligibility::isOn()) {
            return null;
        }

        $address = ShippingAddress::query()
            ->where('customer_id', $user === 'offline' ? $request['guest_id'] : $user->id)
            ->where('is_guest', $user === 'offline' ? 1 : 0)
            ->whereKey($request['address_id'])
            ->first();

        $decision = app(ShippingEligibility::class)->decide($cartGroupIds, $address?->country, $address?->city_id);

        if ($decision->allowed) {
            return null;
        }

        return response()->json([
            'message' => translate($decision->reasons[0]),
            // Every reason, so an app can show them all rather than one at a time.
            'reasons' => array_map(static fn (string $reason): string => translate($reason), $decision->reasons),
        ], 403);
    }

    /**
     * Why this way of paying is not available for where this basket is going, answered as the other refusals of these endpoints are
     * (D2-06, D2-18).
     *
     * A ROUTE is the pair -- the market the goods leave and the country they arrive in -- and nothing compared a way of paying with it:
     * `payment_routing_rules` judges the destination alone, and whether a courier can bank cash at the far end is a fact in a carrier
     * contract that no rule an operator types can answer. {@see PaymentMethodsOnTheRoute} asks
     * `ProviderRouteSupport::collectsCashOn()` for exactly that. Off by default, when it answers null before reading anything.
     */
    private function routeRefusal(array $cartGroupIds, Request $request, mixed $user, string $method): ?JsonResponse
    {
        if (!PaymentMethodsOnTheRoute::isAsked()) {
            return null;
        }

        $destination = ShippingAddress::query()
            ->where('customer_id', $user === 'offline' ? $request['guest_id'] : $user->id)
            ->where('is_guest', $user === 'offline' ? 1 : 0)
            ->whereKey($request['address_id'])
            ->value('country');

        $refusal = app(PaymentMethodsOnTheRoute::class)->refusalForCheckout(
            cartGroupIds: $cartGroupIds,
            destination: $destination,
            method: $method,
        );

        if ($refusal === null) {
            return null;
        }

        return response()->json([
            'message' => translate($refusal),
            'errors' => [['code' => 'payment-method', 'message' => translate($refusal)]],
        ], 403);
    }

    private function addressRefusal(Request $request, mixed $user): ?JsonResponse
    {
        try {
            $this->orderAddresses->assertOrderable(
                shippingId: $request['address_id'],
                billingId: $request['billing_address_id'],
                customerId: $user === 'offline' ? $request['guest_id'] : $user->id,
                isGuest: $user === 'offline',
                channel: AddressChannel::Api,
                guestId: $request['guest_id'],
            );
        } catch (ValidationException $exception) {
            $errors = Helpers::validationErrorProcessor($exception->validator);

            return response()->json(['message' => $errors[0]['message'], 'errors' => $errors], 403);
        }

        return null;
    }

    public function track_by_order_id(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // Ownership scope: this returns a full order (customer name, address, phone, items). Without a
        // scope it dumped ANY order by id to an unauthenticated caller. An authenticated customer sees
        // only their own orders; a guest must present the guest_id the order was placed under.
        $data = Order::with(['deliveryMan', 'orderStatusHistory' => function ($query) {
            return $query->latest();
        }])
            ->where('id', $request['order_id'])
            ->where(function ($query) use ($request) {
                auth('api')->check()
                    ? $query->ownedByCustomer(customerId: auth('api')->id())
                    : app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $request['guest_id']);
            })
            ->first();

        if (!$data) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('not_found')]]], 404);
        }

        $data = json_decode(json_encode($data), true);
        // Additive: only an order that has provider shipments carries this key.
        if ($fulfillments = app(CustomerFulfillmentPresenter::class)->forOrder((int) $data['id'])) {
            $data['fulfillments'] = $fulfillments;
        }
        return response()->json($data, 200);
    }

    public function track_order_details_history(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required'
        ]);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        $orderId = $request['order_id'];
        // Ownership scope, mirroring track_by_order_id: authenticated customer -> own orders; guest ->
        // orders under their guest_id. Without it any id returned another order's status timeline. The signed-in half asks through
        // `ownedByCustomer`, which carries `is_guest = 0`: the two id spaces overlap, so a customer's own id can name a guest's order.
        $order = Order::where('id', $orderId)
            ->where(function ($query) use ($request) {
                auth('api')->check()
                    ? $query->ownedByCustomer(customerId: auth('api')->id())
                    : app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $request['guest_id']);
            })
            ->first();
        if (!$order) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('not_found')]]], 404);
        }
        $isOrderOnlyDigital = $this->orderService->getCheckIsOrderOnlyDigital(order: $order);
        $getTrackOrderHistory = OrderManager::getTrackOrderStatusHistory(orderId: $orderId, isOrderOnlyDigital: $isOrderOnlyDigital);
        return response()->json($getTrackOrderHistory, 200);

    }

    public function order_cancel(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }
        // Scope to the authenticated customer (route is auth:api): only the order's owner may cancel it,
        // otherwise any caller could enumerate sequential ids and cancel/restock arbitrary orders.
        $order = Order::where('id', $request->order_id)->ownedByCustomer(customerId: auth('api')->id())->first();
        if (!$order) {
            return response()->json(['message' => translate('order_not_found')], 404);
        }

        if (app(RefundClaims::class)->claimCancellationByItsCustomer($order['id'])) {
            OrderManager::getStockUpdateOnOrderStatusChange($order, 'canceled');

            return response()->json(translate('order_canceled_successfully'), 200);
        }

        return response()->json(['message' => translate('status_not_changeable_now')], 403);
    }

    /** Asked by every door of the app before it reads a price or a shelf: how often, and whether this basket may be paid this way now. */
    private function assertMayOrder(Request $request, mixed $user, string $method, array $cartGroupIds): void
    {
        app(TriesAtCheckout::class)->countAnOrder(request: $request);
        app(WaysToPay::class)->assertMayPayANewOrder(method: $method, isAGuest: $user === 'offline', cartGroupIds: $cartGroupIds);
    }

    public function place_order(Request $request): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);
        $newCustomerRegister = null;
        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        $this->assertMayOrder(request: $request, user: $user, method: StorefrontPaymentMethods::CASH_ON_DELIVERY, cartGroupIds: $cartGroupIds);
        $carts = Cart::whereHas('product', function ($query) {
            return $query->active();
        })->with('product')->whereIn('cart_group_id', $cartGroupIds)->where(['is_checked' => 1])->get();

        $productStockCheck = CartManager::product_stock_check($carts);
        if (!$productStockCheck) {
            return response()->json(['message' => translate('The_following_items_in_your_cart_are_currently_out_of_stock')], 403);
        }

        $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
        if ($verifyStatus['status'] == 0) {
            return response()->json(['message' => translate('Check_minimum_order_amount_requirement')], 403);
        }

        if ($refusal = $this->addressRefusal(request: $request, user: $user)) {
            return $refusal;
        }

        if ($refusal = $this->shippingRefusal(cartGroupIds: $cartGroupIds, user: $user, request: $request)) {
            return $refusal;
        }

        if ($refusal = $this->routeRefusal(cartGroupIds: $cartGroupIds, request: $request, user: $user, method: 'cash_on_delivery')) {
            return $refusal;
        }

        if ($user == 'offline' && $request->has('address_id') && $request['address_id']) {
            $shippingAddress = ShippingAddress::where(['customer_id' => $request['guest_id'], 'is_guest' => 1, 'id' => $request->input('address_id')])->first();
            if ($request['is_check_create_account'] && $shippingAddress) {
                if (RegisteredCustomer::under(email: $shippingAddress['email'], phone: $shippingAddress['phone'])) {
                    return response()->json(['message' => translate('Already_registered')], 403);
                } else {
                    $newCustomerRegister = self::addNewCustomer(request: $request, address: $shippingAddress);
                }
            }
        }

        $physicalProduct = false;
        foreach ($carts as $cart) {
            if ($cart->product_type == 'physical') {
                $physicalProduct = true;
            }
        }

        if ($physicalProduct) {
            $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
            $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');

            if ($request->has('billing_address_id') && $request['billing_address_id']) {
                if ($user == 'offline') {
                    $billingAddress = ShippingAddress::where(['customer_id' => $request['guest_id'], 'is_guest' => 1, 'id' => $request->input('billing_address_id')])->first();
                    if ($request['is_check_create_account'] && $billingAddress && $request['address_id'] == null) {
                        if (RegisteredCustomer::under(email: $billingAddress['email'], phone: $billingAddress['phone'])) {
                            return response()->json(['message' => translate('Already_registered')], 403);
                        } else {
                            $newCustomerRegister = self::addNewCustomer(request: $request, address: $billingAddress);
                        }
                    }
                } else {
                    $billingAddress = ShippingAddress::where(['customer_id' => $user->id, 'is_guest' => '0', 'id' => $request->input('billing_address_id')])->first();
                }

                if (!$billingAddress) {
                    return response()->json(['message' => translate('address_not_found')], 403);
                } elseif ($countryRestrictStatus && !self::delivery_country_exist_check($billingAddress->country)) {
                    return response()->json(['message' => translate('Delivery_unavailable_for_this_country')], 403);
                } elseif ($zipRestrictStatus && !self::delivery_zipcode_exist_check($billingAddress->zip)) {
                    return response()->json(['message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
                }
            }
        }

        // One answer to what currency this purchase is in, shared with the website's own checkout: the money of the storefront the
        // request is served from while it trades in its own, and otherwise the code this endpoint has always used.
        $pickedByTheClient = getWebConfig(name: 'currency_model') == 'multi_currency' ? $request->current_currency_code : null;
        $currencyCode = $this->storefrontCurrency->purchaseCurrencyCode(picked: $pickedByTheClient)
            ?? CheckoutCurrency::platformDefault();

        $orderIds = OrderManager::generateOrder(data: [
            'is_guest' => $user == 'offline' ? 1 : 0,
            'guest_id' => $request['guest_id'],
            'customer_id' => $user == 'offline' ? $request['guest_id'] : $user['id'],
            'address_channel' => AddressChannel::Api,
            'order_status' => 'pending',
            'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid',
            'transaction_ref' => '',
            'address_id' => $request['address_id'],
            'billing_address_id' => $request['billing_address_id'],
            'coupon_code' => $request['coupon_code'],
            'newCustomerRegister' => $newCustomerRegister,
            'bring_change_amount' => $request['bring_change_amount'] ?? 0,
            'bring_change_amount_currency' => $currencyCode,
            'requestObj' => $request,
            'order_note' => $request['order_note'] ?? '',
        ]);


        // generateOrder() returns an empty list when it refused the order inside its transaction: stock ran out between the check above
        // and the write, or the coupon reached a limit of its own (I1-14). Nothing was created, no stock was taken and no money moved.
        // Reported with the same 403 + message shape this endpoint already uses for the pre-order stock check, so existing app builds
        // handle it without a change -- and the SENTENCE is the refusal's own where the writer named one, because telling a customer whose
        // coupon is spent to go and look for an item that ran out sends them to do the one thing that cannot help.
        if (empty($orderIds)) {
            return response()->json(['message' => OrderRefused::message() ?? translate('The_following_items_in_your_cart_are_currently_out_of_stock')], 403);
        }

        return response()->json([
            'order_ids' => $orderIds,
            'new_user' => (bool)$newCustomerRegister
        ], 200);
    }

    function addNewCustomer($request, $address): User
    {
        $newCustomer = User::create([
            'name' => $address['contact_person_name'],
            'f_name' => $address['contact_person_name'],
            'l_name' => '',
            'email' => $address['email'],
            'phone' => $address['phone'],
            'is_active' => 1,
            'password' => bcrypt($request['password']),
            'referral_code' => Helpers::generate_referer_code(),
        ]);
        app(MarketingConsentChoice::class)->recordAtRegistration(customerId: (int) $newCustomer->id, input: $request->all());

        return $newCustomer;
    }

    public function placeOrderByOfflinePayment(Request $request): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);
        $newCustomerRegister = null;
        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        $this->assertMayOrder(request: $request, user: $user, method: StorefrontPaymentMethods::OFFLINE_PAYMENT, cartGroupIds: $cartGroupIds);
        $carts = Cart::whereHas('product', function ($query) {
            return $query->active();
        })->with('product')->whereIn('cart_group_id', $cartGroupIds)->where(['is_checked' => 1])->get();

        $productStockCheck = CartManager::product_stock_check($carts);
        if (!$productStockCheck) {
            return response()->json(['message' => translate('answer_the_following_items_in_your_cart_are_currently_out_of_stock')], 403);
        }

        $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
        if ($verifyStatus['status'] == 0) {
            return response()->json(['message' => translate('answer_check_minimum_order_amount_requirement')], 403);
        }

        if ($refusal = $this->addressRefusal(request: $request, user: $user)) {
            return $refusal;
        }

        if ($refusal = $this->shippingRefusal(cartGroupIds: $cartGroupIds, user: $user, request: $request)) {
            return $refusal;
        }

        if ($refusal = $this->routeRefusal(cartGroupIds: $cartGroupIds, request: $request, user: $user, method: 'offline_payment')) {
            return $refusal;
        }

        if ($user == 'offline' && $request->has('address_id') && $request['address_id']) {
            $shippingAddress = ShippingAddress::where(['customer_id' => $request['guest_id'], 'is_guest' => 1, 'id' => $request->input('address_id')])->first();
            if ($request['is_check_create_account'] && $shippingAddress) {
                if (RegisteredCustomer::under(email: $shippingAddress['email'], phone: $shippingAddress['phone'])) {
                    return response()->json(['message' => translate('Already_registered')], 403);
                } else {
                    $newCustomerRegister = self::addNewCustomer(request: $request, address: $shippingAddress);
                }
            }
        }

        $physicalProductExist = false;
        foreach ($carts as $cart) {
            if ($cart->product_type == 'physical') {
                $physicalProductExist = true;
            }
        }

        if ($physicalProductExist) {
            $zipRestrictStatus = getWebConfig(name: 'delivery_zip_code_area_restriction');
            $countryRestrictStatus = getWebConfig(name: 'delivery_country_restriction');

            if ($request->has('billing_address_id') && $request['billing_address_id']) {
                if ($user == 'offline') {
                    $billingAddress = ShippingAddress::where(['customer_id' => $request['guest_id'], 'is_guest' => 1, 'id' => $request->input('billing_address_id')])->first();
                    if ($request['is_check_create_account'] && $billingAddress && $request['address_id'] == null) {
                        if (RegisteredCustomer::under(email: $billingAddress['email'], phone: $billingAddress['phone'])) {
                            return response()->json(['message' => translate('Already_registered')], 403);
                        } else {
                            $newCustomerRegister = self::addNewCustomer(request: $request, address: $billingAddress);
                        }
                    }
                } else {
                    $billingAddress = ShippingAddress::where(['customer_id' => $user->id, 'is_guest' => '0', 'id' => $request->input('billing_address_id')])->first();
                }

                if (!$billingAddress) {
                    return response()->json(['message' => translate('address_not_found')], 200);
                } elseif ($countryRestrictStatus && !self::delivery_country_exist_check($billingAddress->country)) {
                    return response()->json(['message' => translate('Delivery_unavailable_for_this_country')], 403);

                } elseif ($zipRestrictStatus && !self::delivery_zipcode_exist_check($billingAddress->zip)) {
                    return response()->json(['message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
                }
            }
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
                return response()->json(['errors' => [['code' => 'method_id', 'message' => translate('offline_payment_method_not_found')]]], 403);
            }

            $offlinePaymentInfo = $offeredMethods->detailsFor(method: $method, values: (array) json_decode(base64_decode((string) $request['method_informations']), associative: true));
        }

        $orderIds = OrderManager::generateOrder(data: [
            'is_guest' => $user == 'offline' ? 1 : 0,
            'guest_id' => $request['guest_id'],
            'customer_id' => $user == 'offline' ? $request['guest_id'] : $user['id'],
            'address_channel' => AddressChannel::Api,
            'order_status' => 'pending',
            'payment_method' => 'offline_payment',
            'payment_status' => 'unpaid',
            'transaction_ref' => '',
            'address_id' => $request['address_id'],
            'billing_address_id' => $request['billing_address_id'],
            'newCustomerRegister' => $newCustomerRegister,
            'offline_payment_info' => $offlinePaymentInfo,
            'payment_note' => $request['payment_note'],
            'order_note' => $request['order_note'],
            'coupon_code' => $request['coupon_code'],
            'requestObj' => $request,
        ]);

        // Same refusal signal as the other order endpoints: an empty list means the order was rolled back, for stock or for the coupon's
        // own limit, and OrderRefused carries which of the two where the writer named it.
        if (empty($orderIds)) {
            return response()->json(['message' => OrderRefused::message() ?? translate('The_following_items_in_your_cart_are_currently_out_of_stock')], 403);
        }

        return response()->json([
            'messages' => translate('order_placed_successfully'),
            'new_user' => (bool)$newCustomerRegister,
            'order_ids' => $orderIds,
        ], 200);
    }

    public function placeOrderByWallet(Request $request): JsonResponse
    {
        // This route asks for a customer's token and for no guest, so `APIGuestMiddleware` does not stand in front of it, and the address
        // of a guest the request names is read below all the same.
        $this->guests->forgetAGuestTheCallerCannotProve(request: $request);

        $user = Helpers::getCustomerInformation($request);
        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        $this->assertMayOrder(request: $request, user: $user, method: WaysToPay::WALLET, cartGroupIds: $cartGroupIds);
        $carts = Cart::whereHas('product', function ($query) {
            return $query->active();
        })->with('product')->whereIn('cart_group_id', $cartGroupIds)->where(['is_checked' => 1])->get();

        $product_stock = CartManager::product_stock_check($carts);
        if (!$product_stock) {
            return response()->json(['message' => translate('answer_the_following_items_in_your_cart_are_currently_out_of_stock')], 403);
        }

        $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
        if ($verifyStatus['status'] == 0) {
            return response()->json(['message' => translate('answer_check_minimum_order_amount_requirement')], 403);
        }

        $vendorWiseCartList = OrderManager::processOrderGenerateData(data: [
            'coupon_code' => $request['coupon_code'] ?? '',
            'requestObj' => $request,
        ]);
        $paymentAmount = WhatTheCustomerPays::ofTheOrders($vendorWiseCartList);

        if ($refusal = $this->addressRefusal(request: $request, user: $user)) {
            return $refusal;
        }

        if ($refusal = $this->shippingRefusal(cartGroupIds: $cartGroupIds, user: $user, request: $request)) {
            return $refusal;
        }

        if ($refusal = $this->routeRefusal(cartGroupIds: $cartGroupIds, request: $request, user: $user, method: 'pay_by_wallet')) {
            return $refusal;
        }

        // An empty cart is nothing to order, and an order of nothing must not reach the wallet: it would be charged 0.00 and leave a
        // committed ledger row saying an order was paid for, with no order behind it. The CART is what decides this and not the amount --
        // a cart holding a free product is a real order worth 0.00, which WalletDebitBoundaryCharacterizationTest pins as it is.
        if (empty($vendorWiseCartList)) {
            return response()->json(['message' => translate('cart_is_empty')], 403);
        }

        $walletDebit = WalletOrderDebit::forOrderAmount($paymentAmount);
        if (!$walletDebit->isCoveredBy(app(MarketBalanceReader::class)->wallet(customer: $user))) {
            return $this->insufficientWalletBalance();
        } else {
            $physical_product = false;
            foreach ($carts as $cart) {
                if ($cart->product_type == 'physical') {
                    $physical_product = true;
                }
            }

            if ($physical_product) {
                $zip_restrict_status = getWebConfig(name: 'delivery_zip_code_area_restriction');
                $country_restrict_status = getWebConfig(name: 'delivery_country_restriction');

                if ($request->has('billing_address_id') && $request['billing_address_id']) {
                    $shipping_address = ShippingAddress::where(['customer_id' => $request->user()->id, 'is_guest' => '0', 'id' => $request->input('billing_address_id')])->first();

                    if (!$shipping_address) {
                        return response()->json(['message' => translate('address_not_found')], 403);
                    } elseif ($country_restrict_status && !self::delivery_country_exist_check($shipping_address->country)) {
                        return response()->json(['message' => translate('Delivery_unavailable_for_this_country')], 403);

                    } elseif ($zip_restrict_status && !self::delivery_zipcode_exist_check($shipping_address->zip)) {
                        return response()->json(['message' => translate('Delivery_unavailable_for_this_zip_code_area')], 403);
                    }
                }
            }

            try {
                $orderIds = OrderManager::generateOrder(data: [
                    'is_guest' => 0,
                    'guest_id' => $request['guest_id'] ?? 0,
                    'customer_id' => $user['id'],
                    'address_channel' => AddressChannel::Api,
                    'order_status' => 'confirmed',
                    'payment_method' => 'pay_by_wallet',
                    'payment_status' => 'paid',
                    'transaction_ref' => '',
                    'address_id' => $request['address_id'],
                    'billing_address_id' => $request['billing_address_id'],
                    'payment_note' => $request['payment_note'],
                    'order_note' => $request['order_note'],
                    'coupon_code' => $request['coupon_code'],
                    'requestObj' => $request,
                    'walletPayment' => ['customerId' => $user->id],
                ]);
            } catch (WalletPaymentRefused) {
                return $this->insufficientWalletBalance();
            }

            // The debit is written inside the order transaction, so an order refused for stock or for its coupon's limit took nothing
            // from the wallet.
            if (empty($orderIds)) {
                return response()->json(['message' => OrderRefused::message() ?? translate('The_following_items_in_your_cart_are_currently_out_of_stock')], 403);
            }

            return response()->json([
                'messages' => translate('order_placed_successfully'),
                'order_ids' => $orderIds,
            ], 200);
        }
    }

    private function insufficientWalletBalance(): JsonResponse
    {
        return response()->json(['message' => trans('new-messages.answer_your_wallet_balance_does_not_cover_this_order')], 403);
    }

    public function refund_request(Request $request): JsonResponse
    {
        $order_details = OrderDetail::find($request->order_details_id);

        $user = $request->user();
        // Ownership: the order line must belong to the requesting customer.
        if (!$order_details || !Order::where('id', $order_details->order_id)->ownedByCustomer(customerId: $user->id)->exists()) {
            return response()->json(['errors' => [['code' => 'order-details', 'message' => translate('not_found')]]], 404);
        }
        $loyaltyPointStatus = getWebConfig(name: 'loyalty_point_status');
        if ($loyaltyPointStatus == 1) {
            $loyaltyPoint = CustomerManager::countLoyaltyPointForAmount($request->order_details_id);
            if (WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $order_details->order_id), wanted: (float) $loyaltyPoint)) {
                return response()->json(['message' => translate('you_have_not_sufficient_loyalty_point_to_refund_this_order')], 202);
            }
        }

        if ($order_details->delivery_status == 'delivered') {
            // The line's subtotal and its share of the order's coupon come from the one reader that asks whether the order's
            // product total is greater than zero. The copy of that arithmetic which stood here divided by the total without
            // asking, so a fully discounted order -- a coupon with no minimum on a cart that totals nothing -- was a
            // DivisionByZeroError and a 500. This method already called the reader for the refundable amount.
            $data = [];
            $refundInfo = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $request['order_details_id']);

            $data['product_price'] = $order_details->price;
            $data['quntity'] = $order_details->qty;
            $data['product_total_discount'] = $order_details->discount;
            $data['product_total_tax'] = $order_details->tax;
            $data['subtotal'] = $refundInfo['sub_total'];
            $data['coupon_discount'] = $refundInfo['coupon_discount'];
            $data['refund_amount'] = $refundInfo['total_refundable_amount'];
            $data['referral_discount'] = $refundInfo['referral_discount'];

            $expired = false;
            $already_requested = false;
            if ($order_details->refund_request != 0) {
                $already_requested = true;
            }
            // The return window is per-category now (spec item 10). CategoryGovernanceService resolves
            // the category's window, falling back to the global refund_day_limit when the category
            // sets none — so this is identical to the old behaviour for every ungoverned category,
            // and honours a stricter (or more generous) window where one is configured.
            $refundCategoryId = $order_details->product_details ? (json_decode($order_details->product_details, true)['category_id'] ?? null) : null;
            if (!app(\App\Services\Marketplace\CategoryGovernanceService::class)
                    ->isWithinReturnWindow($refundCategoryId, $order_details?->refund_started_at)) {
                $expired = true;
            }
            return response()->json(['already_requested' => $already_requested, 'expired' => $expired, 'refund' => $data], 200);
        } else {
            return response()->json(['message' => translate('You_can_request_for_refund_after_order_delivered')], 200);
        }
    }

    public function store_refund(RefundStoreRequest $request): JsonResponse
    {
        $orderDetails = OrderDetail::find($request->order_details_id);
        $user = $request->user();

        // Ownership: a customer may only refund a line of their OWN order.
        if (!$orderDetails || !Order::where('id', $orderDetails->order_id)->ownedByCustomer(customerId: $user->id)->exists()) {
            return response()->json(['errors' => [['code' => 'order-details', 'message' => translate('not_found')]]], 404);
        }

        // Points against points: a line also records the coupon it earned, and that is an amount of money.
        $orderDetailsReward = OrderDetailsRewards::where('order_details_id', $request->order_details_id)
            ->where('reward_type', 'loyalty_point')
            ->first();

        $pointsOfTheLine = app(TheOrdersLoyaltyReward::class)->pointsOfTheLine($orderDetailsReward);
        if (WhenARefundWouldTakePointsBelowZero::refusesTheRefund(held: (float) app(MarketBalanceReader::class)->forTheOrder(kind: MarketBalanceKind::Loyalty, customer: $user, orderId: $orderDetails->order_id), wanted: $pointsOfTheLine)) {
            return response()->json(
                translate('you have not sufficient loyalty point to refund this order!!'),
                200
            );
        }

        if ($orderDetails->refund_request != 0) {
            return response()->json(
                translate('already_applied_for_refund_request!!'),
                302
            );
        }

        $refund_request = new RefundRequest();
        $refund_request->order_details_id = $request->order_details_id;
        $refund_request->customer_id = $user->id;
        $refund_request->status = 'pending';
        $refund_request->amount = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $orderDetails->id)['total_refundable_amount'];
        $refund_request->product_id = $orderDetails->product_id;
        $refund_request->order_id = $orderDetails->order_id;
        $refund_request->refund_reason = $request->refund_reason;
        // Answered as the refusal above: the apps in use tell the customer that a request was taken wherever the status is 200.
        $order = Order::find($orderDetails->order_id);
        if ($refusal = WhenACustomerMayAskForARefund::whyNot(order: $order, line: $orderDetails)) {
            return response()->json($refusal, 302);
        }

        foreach (app(RefundOrderMoney::class)->of(order: $order, table: 'refund_requests') as $column => $value) {
            $refund_request->{$column} = $value;
        }

        if ($request->hasFile('images')) {
            $images = [];

            foreach ($request->file('images') as $img) {
                $images[] = [
                    'image_name' => ImageManager::upload('refund/', 'webp', $img),
                    'storage' => getWebConfig(name: 'storage_connection_type') ?? 'public',
                ];
            }
            $refund_request->images = $images;
        }

        $isFiled = DB::transaction(fn (): bool => app(RefundClaims::class)->claimLineForARequest($orderDetails->id) && $refund_request->save());
        if (!$isFiled) {
            return response()->json(translate('already_applied_for_refund_request!!'), 302);
        }
        $orderDetails->refresh();
        $order = Order::find($orderDetails->order_id);

        event(new RefundEvent(
            status: 'refund_request',
            order: $order,
            refund: $refund_request,
            orderDetails: $orderDetails
        ));

        return response()->json(
            translate('refunded_request_updated_successfully!!'),
            200
        );
    }

    public function refund_details(Request $request): JsonResponse
    {
        $orderDetails = OrderDetail::find($request->id);
        // Ownership: the order line (price/qty/discount/tax) must belong to the requesting customer.
        if (!$orderDetails || !Order::where('id', $orderDetails->order_id)->ownedByCustomer(customerId: $request->user()->id)->exists()) {
            return response()->json(['errors' => [['code' => 'order-details', 'message' => translate('not_found')]]], 404);
        }
        $refund = RefundRequest::where('customer_id', $request->user()->id)
            ->with(['refundStatus'])
            ->where('order_details_id', $orderDetails->id)->get();

        $order = Order::find($orderDetails->order_id);

        // One read of the one reader, for the three figures it works out: the copy of its arithmetic that stood here divided
        // the order's product total without asking whether it was zero, which it is for a fully discounted order.
        $data = [];
        $refundInfo = OrderManager::getRefundDetailsForSingleOrderDetails(orderDetailsId: $orderDetails['id']);

        $data['product_price'] = $orderDetails->price;
        $data['quntity'] = $orderDetails->qty;
        $data['product_total_discount'] = $orderDetails->discount;
        $data['product_total_tax'] = $orderDetails->tax;
        $data['subtotal'] = $refundInfo['sub_total'];
        $data['coupon_discount'] = $refundInfo['coupon_discount'];
        $data['refund_amount'] = $refundInfo['total_refundable_amount'];
        $data['refund_request'] = $refund;
        $data['order_place_date'] = $order->created_at;
        $data['referral_discount'] = $order?->refer_and_earn_discount ?? 0;

        return response()->json($data, 200);
    }

    public function digital_product_download($id, Request $request): JsonResponse|BinaryFileResponse
    {
        $user = Helpers::getCustomerInformation($request);
        $order_details_data = OrderDetail::with('order.customer')->find($id);

        if ($order_details_data) {
            if ($order_details_data->order->payment_status !== "paid") {
                return response()->json([
                    'status' => 0,
                    'message' => translate('Payment_must_be_confirmed_first') . ' !!',
                ]);
            };

            if ($order_details_data->order->is_guest) {
                $customer_email = $order_details_data->order->shipping_address_data ? $order_details_data->order->shipping_address_data->email : ($order_details_data->order->billing_address_data ? $order_details_data->order->billing_address_data->email : '');

                $customer_phone = $order_details_data->order->shipping_address_data ? $order_details_data->order->shipping_address_data->phone : ($order_details_data->order->billing_address_data ? $order_details_data->order->billing_address_data->phone : '');

                $customer_name = $order_details_data->order->shipping_address_data?->contact_person_name ?? $order_details_data->order->billing_address_data?->contact_person_name ?? '';
                $customer_data = ['name' => $customer_name, 'email' => $customer_email, 'phone' => $customer_phone];
                return self::digital_product_download_process($order_details_data, $customer_data);
            } else {
                if ($user != 'offline' && $user->id == $order_details_data->order->customer->id) {
                    $file_name = '';
                    if ($order_details_data->product->digital_product_type == 'ready_product' && $order_details_data->product->digital_file_ready) {
                        $file_path = asset('storage/app/public/product/digital-product/' . $order_details_data->product->digital_file_ready);
                        $file_name = $order_details_data->product->digital_file_ready;
                    } else {
                        $file_path = asset('storage/app/public/product/digital-product/' . $order_details_data->digital_file_after_sell);
                        $file_name = $order_details_data->digital_file_after_sell;
                    }

                    if ($this->digitalFiles->isPrivate()) {
                        return $this->digitalFiles->download(name: $file_name) ?? response()->json([
                            'status' => 0,
                            'message' => translate('file_not_found'),
                        ]);
                    }

                    if (PlainFileName::isPlain($file_name) && File::exists(base_path('storage/app/public/product/digital-product/' . $file_name))) {
                        return \response()->download($file_path);
                    } else {
                        return response()->json([
                            'status' => 0,
                            'message' => translate('file_not_found'),
                        ]);
                    }
                } else {
                    $customer_data = ['name' => $order_details_data->order->customer->f_name ?? '', 'email' => $order_details_data->order->customer->email ?? '', 'phone' => $order_details_data->order->customer->phone ?? ''];
                    return self::digital_product_download_process($order_details_data, $customer_data);
                }
            }
        } else {
            return response()->json(['message' => translate('Order_not_found')], 403);
        }
    }

    public function digital_product_download_process($order_details_data, $customer): JsonResponse
    {
        $status = 2;
        $emailServices_smtp = getWebConfig(name: 'mail_config');
        if ($emailServices_smtp['status'] == 0) {
            $emailServices_smtp = getWebConfig(name: 'mail_config_sendgrid');
        }

        $paymentPublishedStatus = config('get_payment_publish_status') ?? 0;

        if ($paymentPublishedStatus == 1) {
            $smsConfigStatus = Setting::where(['settings_type' => 'sms_config', 'is_active' => 1])->count() > 0 ? 1 : 0;
        } else {
            $smsConfigStatus = Setting::where(['settings_type' => 'sms_config', 'is_active' => 1])->whereIn('key_name', Helpers::getDefaultSMSGateways())->count() > 0 ? 1 : 0;
        }

        if ($emailServices_smtp['status'] || $smsConfigStatus) {
            $token = random_int(100000, 999999);
            if ($customer['email'] == '' && $customer['phone'] == '') {
                return response()->json([
                    'status' => $status,
                    'file_path' => '',
                    'view' => view(VIEW_FILE_NAMES['digital_product_order_otp_verify_failed'])->render(),
                ]);
            }

            $verification_data = DigitalProductOtpVerification::whereIn('identity', array_filter([$customer['email'], $customer['phone']]))->where('order_details_id', $order_details_data->id)->latest()->first();

            if (isset($verification_data) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($verification_data->created_at)) {
                $time_count_in_second = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($verification_data->created_at);
                return response()->json([
                    'status' => 0,
                    'email_config_status' => $emailServices_smtp['status'],
                    'sms_config_status' => $smsConfigStatus,
                    'time_count_in_second' => $time_count_in_second,
                ]);
            } else {
                $verify_data = [
                    'order_details_id' => $order_details_data->id,
                    'token' => $token,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                DigitalProductOtpVerification::updateOrInsert(['identity' => $customer['email'], 'order_details_id' => $order_details_data->id], $verify_data);
                DigitalProductOtpVerification::updateOrInsert(['identity' => $customer['phone'], 'order_details_id' => $order_details_data->id], $verify_data);

                $reset_data = DigitalProductOtpVerification::whereIn('identity', array_filter([$customer['email'], $customer['phone']]))->where('order_details_id', $order_details_data->id)->latest()->first();
                $otp_resend_time = app(OneTimeCodeResendInterval::class)->seconds();
                $token_time = Carbon::parse($reset_data->created_at);
                $convert_time = $token_time->addSeconds((int)$otp_resend_time);
                $time_count_in_second = $convert_time > Carbon::now() ? Carbon::now()->diffInSeconds($convert_time) : 0;
                $mail_status = 0;

                if ($emailServices_smtp['status'] == 1) {
                    try {
                        $data = [
                            'userName' => $customer['name'],
                            'userType' => 'customer',
                            'templateName' => 'digital-product-otp',
                            'subject' => translate('verification_code'),
                            'title' => translate('verification_code') . '!',
                            'verificationCode' => $token,
                        ];
                        event(new DigitalProductOtpVerificationEvent(email: $customer['email'], data: $data));
                        $mail_status = 1;
                    } catch (\Exception $exception) {
                    }
                }

                $response = SMSModule::sendCentralizedSMS($customer['phone'], $token);

                $sms_status = ($response == "not_found" || $smsConfigStatus == 0) ? 0 : 1;
                if ($mail_status || $sms_status) {
                    return response()->json([
                        'status' => 1,
                        'email_config_status' => $emailServices_smtp['status'],
                        'sms_config_status' => $smsConfigStatus,
                        'email_sent_status' => $mail_status,
                        'sms_sent_status' => $sms_status,
                        'time_count_in_second' => $time_count_in_second,
                    ], 200);
                } else {
                    return response()->json([
                        'status' => 0,
                        'email_config_status' => $emailServices_smtp['status'],
                        'sms_config_status' => $smsConfigStatus,
                        'email_sent_status' => $mail_status,
                        'sms_sent_status' => $sms_status,
                        'time_count_in_second' => $time_count_in_second,
                    ], 403);
                }
            }
        } else {
            return response()->json([
                'status' => 0,
                'email_config_status' => $emailServices_smtp['status'],
                'sms_config_status' => $smsConfigStatus,
                'email_config_status' => $emailServices_smtp['status'],
                'sms_config_status' => $smsConfigStatus,
            ], 403);
        }

    }

    public function digital_product_download_otp_verify(Request $request)
    {
        $orderDetailsId = $request->input('order_details_id');
        $otp = $request->input('otp');
        $attemptsKey = 'digital-product-download-otp:' . (is_scalar($orderDetailsId) ? $orderDetailsId : '');

        if (RateLimiter::tooManyAttempts($attemptsKey, self::DIGITAL_DOWNLOAD_OTP_ATTEMPTS)) {
            return response()->json([
                'message' => translate('Too_Many_Requests'),
            ], 429);
        }

        $verification = is_scalar($orderDetailsId) && is_scalar($otp)
            ? DigitalProductOtpVerification::where(['token' => $otp, 'order_details_id' => $orderDetailsId])->first()
            : null;
        if (!$verification) {
            RateLimiter::hit($attemptsKey, self::DIGITAL_DOWNLOAD_OTP_LOCK_SECONDS);

            return response()->json([
                'message' => translate('The_OTP_is_incorrect'),
            ], 403);
        }

        $order_details_data = OrderDetail::with('order.customer')->find($orderDetailsId);
        if ($order_details_data && $order_details_data->order->payment_status !== 'paid') {
            return response()->json([
                'status' => 0,
                'message' => translate('Payment_must_be_confirmed_first') . ' !!',
            ]);
        }

        if ($order_details_data) {
            if ($order_details_data->product->digital_product_type == 'ready_product' && $order_details_data->product->digital_file_ready) {
                $file_name = $order_details_data->product->digital_file_ready;
            } else if ($order_details_data->digital_file_after_sell) {
                $file_name = $order_details_data->digital_file_after_sell;
            }
        }

        if ($request->has('action') && $request->action == "download") {
            DigitalProductOtpVerification::where(['token' => $otp, 'order_details_id' => $orderDetailsId])->delete();
        }

        $download = $this->digitalFiles->download(name: $file_name ?? null);
        if ($download !== null) {
            RateLimiter::clear($attemptsKey);

            return $download;
        }

        return response()->json([
            'status' => 0,
            'message' => translate('file_not_found'),
        ]);
    }

    public function digital_product_download_otp_resend(Request $request)
    {
        $token_info = DigitalProductOtpVerification::where(['order_details_id' => $request->order_details_id])->first();
        $otp_interval_time = app(OneTimeCodeResendInterval::class)->seconds();
        if (isset($token_info) && app(OneTimeCodeResendInterval::class)->tooSoonAfter($token_info->created_at)) {
            $time_count_in_second = app(OneTimeCodeResendInterval::class)->remainingSecondsAfter($token_info->created_at);

            return response()->json([
                'status' => 0,
                'time_count_in_second' => $time_count_in_second,
                'message' => str_replace(':seconds', (string) (int) $time_count_in_second, translate('answer_try_again_in_seconds'))
            ]);
        } else {
            $guest_email = '';
            $guest_phone = '';
            $token = random_int(100000, 999999);

            $order_details_data = OrderDetail::with('order.customer')->find($request->order_details_id);
            if (!$order_details_data || $order_details_data->order->payment_status !== 'paid') {
                return response()->json([
                    'status' => 0,
                    'message' => translate('Payment_must_be_confirmed_first') . ' !!',
                ]);
            }

            try {
                if ($order_details_data->order->shipping_address_data) {
                    $guest_name = $order_details_data->order->shipping_address_data ? $order_details_data->order->shipping_address_data->contact_person_name : null;
                    $guest_email = $order_details_data->order->shipping_address_data ? $order_details_data->order->shipping_address_data->email : null;
                    $guest_phone = $order_details_data->order->shipping_address_data ? $order_details_data->order->shipping_address_data->phone : null;
                } else {
                    $guest_name = $order_details_data->order->billing_address_data ? $order_details_data->order->billing_address_data->contact_person_name : null;
                    $guest_email = $order_details_data->order->billing_address_data ? $order_details_data->order->billing_address_data->email : null;
                    $guest_phone = $order_details_data->order->billing_address_data ? $order_details_data->order->billing_address_data->phone : null;
                }
            } catch (\Throwable $th) {

            }

            $emailServices_smtp = getWebConfig(name: 'mail_config');
            if ($emailServices_smtp['status'] == 0) {
                $emailServices_smtp = getWebConfig(name: 'mail_config_sendgrid');
            }
            if ($emailServices_smtp['status'] == 1) {
                try {
                    $data = [
                        'userName' => $guest_name,
                        'userType' => 'customer',
                        'templateName' => 'digital-product-otp',
                        'subject' => translate('verification_code'),
                        'title' => translate('verification_code') . '!',
                        'verificationCode' => $token,
                    ];
                    event(new DigitalProductOtpVerificationEvent(email: $guest_email, data: $data));
                    $mail_status = 1;
                } catch (\Exception $exception) {
                    $mail_status = 0;
                }
            } else {
                $mail_status = 0;
            }

            $response = SMSModule::sendCentralizedSMS($guest_phone, $token);

            $sms_status = $response == "not_found" ? 0 : 1;
            if ($mail_status || $sms_status) {
                $verify_data = [
                    'order_details_id' => $order_details_data->id,
                    'token' => $token,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                DigitalProductOtpVerification::updateOrInsert(['identity' => $guest_email, 'order_details_id' => $order_details_data->id], $verify_data);
                DigitalProductOtpVerification::updateOrInsert(['identity' => $guest_phone, 'order_details_id' => $order_details_data->id], $verify_data);
            }

            return response()->json([
                'mail_status' => $mail_status,
                'sms_status' => $sms_status,
                'status' => ($mail_status || $sms_status) ? 1 : 0,
                'new_time' => $otp_interval_time,
                'message' => translate('answer_otp_sent_successfully'),
            ]);

        }
    }

    public function order_again(Request $request): JsonResponse
    {
        $orderData = OrderManager::generateOrderAgain($request);
        $addToCartCount = $orderData['add_to_cart_count'];

        if ($orderData['order_product_count'] == $addToCartCount) {
            return response()->json(['message' => translate('answer_added_to_cart_successfully')], 200);
        } elseif ($addToCartCount > 0) {
            $message = $orderData['failedAddToCartCount'] == 0 ? translate('added_to_cart_successfully!') : translate('Some_items_were_not_added_to_your_cart_because_they_are_currently_unavailable_for_purchase.!');
            return response()->json(['message' => $message], 200);
        }

        return response()->json(['message' => translate('answer_all_items_were_not_added_to_cart_as_they_are_currently_unavailable_for_purchase')], 403);
    }

    public function offline_payment_method_list(Request $request): JsonResponse
    {
        $data = app(OfferedOfflinePaymentMethod::class)->listForCustomers()->get();
        return response()->json(['offline_methods' => $data], 200);
    }

    public function track_order(Request $request): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);

        $orderExist = null;
        $order = Order::with('shippingAddress', 'billingAddress', 'details', 'latestEditHistory')
            ->where(['id' => $request['order_id'], 'order_type' => 'default_type'])
            ->first();

        if ($user != 'offline') {
            if ($order && $order->is_guest) {
                $orderExist = $this->storefrontAddresses->orderWasPlacedWithPhone(order: $order, phone: $request['phone_number']) ? $order : null;
            } elseif ($user->phone == $request['phone_number']) {
                $orderExist = $this->customersOwnOrder(orderId: $request['order_id'], customerId: $user->id);
            }

            // Arriving from the customer's own order-details screen, where they are already signed in, so the telephone number is not asked
            // for a second time. Only when nothing has been opened yet: a guest order the branch above opened by its telephone number is
            // somebody's verified order and is not re-asked as this customer's.
            if (!$orderExist && $request['from_order_details'] == 1) {
                $orderExist = $this->customersOwnOrder(orderId: $request['order_id'], customerId: $user->id);
            }

        } else {
            if (!is_string($request['phone_number'])) {
                return $this->nothingToTrack();
            }

            $user_id = User::where('phone', $request['phone_number'])->first();
            if ($order && $order->is_guest) {
                $orderExist = $this->storefrontAddresses->orderWasPlacedWithPhone(order: $order, phone: $request['phone_number']) ? $order : null;
            } elseif ($user_id) {
                $orderExist = $this->customersOwnOrder(orderId: $request['order_id'], customerId: $user_id->id);
            } else {
                return $this->nothingToTrack();
            }
        }

        if (isset($orderExist)) {
            if ($orderExist->is_guest) {
                app(WhatAGuestReadsBack::class)->rememberOrder($orderExist);
            }

            $details = OrderDetail::with(['order.deliveryMan', 'order.latestEditHistory', 'order.orderEditHistory', 'verificationImages', 'seller.shop', 'product', 'latestEditHistory'])
                ->where(['order_id' => $orderExist['id']])
                ->get();

            $details->map(function ($query) {
                $query['variation'] = is_array($query['variation']) ? $query['variation'] : json_decode($query['variation'], true);
                $product = is_array($query['product_details']) ? $query['product_details'] : json_decode($query['product_details'], true);
                if ($product['product_type'] == 'digital' && $product['digital_product_type'] == 'ready_product' && $product['digital_file_ready']) {
                    $product['digital_file_ready_full_url'] = $this->digitalFileAddresses->readyFileAnswerOfLine(orderDetail: $query);
                }

                if (!isset($product['thumbnail_full_url']) && isset($query?->product?->thumbnail_full_url)) {
                    $product['thumbnail_full_url'] = $query?->product?->thumbnail_full_url;
                }

                $query['product_details'] = Helpers::product_data_formatting($product);
                return $query;
            });

            return response()->json($details, 200);
        }

        return $this->nothingToTrack();
    }

    /** One answer whether the number is unknown here, belongs to somebody else or the order does not exist: which of them it was is told to nobody. */
    private function nothingToTrack(): JsonResponse
    {
        return response()->json(['message' => translate('answer_invalid_order_id_or_phone_number')], 403);
    }

    /**
     * The order of that number the signed-in customer may be shown, with its lines: their own order, never a guest's.
     *
     * A guest checkout files its order under an id from `guest_users`' own auto-increment counter, which starts at 1 exactly as the
     * customers' does, so the same integer names a registered customer and a guest and `is_guest = 0` is the only thing telling the two
     * apart -- which is what `Order::ownedByCustomer()` asks. These reads used to ask `whereHas('details', ...->where('customer_id'))`
     * instead: `order_details` carries no `customer_id` column, so SQL resolved that name outwards to `orders.customer_id` and the
     * condition became the guest-blind half of the question. The lines are still required -- an order with nothing in it is not a parcel to
     * track -- which is all `whereHas('details')` can honestly say.
     *
     * The id is passed in rather than read from `auth('customer')`: this route carries no auth middleware, so an app caller holding a token
     * is identified by `Helpers::getCustomerInformation()` and not by the session guard, which answers null for them.
     */
    private function customersOwnOrder(mixed $orderId, int|string|null $customerId): ?Order
    {
        return Order::where(['id' => $orderId, 'order_type' => 'default_type'])
            ->ownedByCustomer(customerId: $customerId)
            ->whereHas('details')
            ->first();
    }
}
