<?php

namespace App\Http\Controllers\Customer;

use App\Services\Payments\BasketAPaymentStartedWith;
use App\Services\Payments\PricesAPaymentStartedWith;
use App\Services\Checkout\EmailOfTheCustomer;
use App\Services\Checkout\TriesAtCheckout;
use App\Services\Checkout\UnitsHeldWhilePaying;
use App\Services\Checkout\WaysToPay;
use App\Services\Checkout\WhatTheCustomerPays;
use App\Services\Payments\VisitOfAPayment;
use App\Services\Coupon\CouponGrant;
use App\Services\Profiles\Credit\OrderCredit;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\BnplOffer;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Payments\Doors\StartAtTheDoor;
use App\Services\Marketplace\PaymentRoutingService;
use Illuminate\Support\Facades\Schema;
use function App\Utils\payment_gateways;
use App\Enums\Address\AddressChannel;
use App\Events\OrderEditDuePaymentEvent;
use App\Services\Address\OrderAddressService;
use App\Services\Analytics\Analytics;
use App\Services\Checkout\BundleOffers;
use App\Services\Identity\GuestIdentifier;
use App\Services\Identity\RegisteredCustomer;
use App\Services\Identity\PasswordOfAPendingAccount;
use App\Services\Marketing\MarketingConsentChoice;
use App\Services\Payments\GatewayCurrencySupport;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Services\Payments\PaymentMethodsOnTheRoute;
use App\Services\Payments\PaymentStartRefused;
use App\Services\Payments\WayBackFromAPayment;
use App\Services\Payments\WhatAPaymentIsWorth;
use App\Services\Storefront\AcceptedLegalTexts;
use App\Services\Storefront\StorefrontPaymentMethods;
use App\Models\AdminWallet;
use App\Models\Cart;
use App\Models\CustomerWallet;
use App\Models\Order;
use App\Models\Seller;
use App\Models\User;
use App\User as GuardUser;
use App\Library\Payer;
use App\Traits\OrderEditManager;
use App\Utils\Convert;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Traits\Payment;
use App\Library\Receiver;
use App\Services\Shipping\ShippingEligibility;
use App\Services\Shipping\ShippingOfAChangedAddress;
use App\Utils\CartManager;
use App\Utils\OrderManager;
use App\Models\CartShipping;
use App\Models\ShippingType;
use FontLib\Table\Type\name;
use Illuminate\Http\Request;
use App\Models\ShippingAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Redirector;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\UserProfileController;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\RedirectResponse;
use App\Library\Payment as PaymentInfo;
use App\Services\Identity\WhatAGuestReadsBack;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    use Payment, OrderEditManager;

    public function __construct(
        private readonly OrderAddressService $orderAddresses,
        private readonly GuestIdentifier $identifiers,
        private readonly AcceptedLegalTexts $acceptedLegalTexts,
        private readonly BundleOffers $bundleOffers,
        private readonly VisitOfAPayment $visitOfAPayment,
        private readonly OrderCredit $credit,
    ) {
    }

    /**
     * Whether the guest this request says it is paying for is not the caller's own (A2-07), asked for the APP's channel only.
     *
     * The channel is chosen by `payment_request_from` in the BODY, and `payment()` answers two routes: `api/v1/digital-payment`, which
     * carries `apiGuestCheck`, and `customer/web-payment-request`, which carries the storefront gates and no identity gate -- the
     * website's shopper is its session, which a caller cannot write. So a caller could post `payment_request_from=app` to the website
     * route and reach the branch that files the payment under whatever `guest_id` the body names, past the gate the app's own route runs.
     *
     * The check therefore sits beside the identity it guards rather than on one of the two routes. On the API route it repeats what the
     * middleware already said, which costs one shape check and keeps the two doors from drifting apart; `GuestIdentifier` remains the one
     * place that decides whose an identifier is, so a policy turned on there is honoured here without this file changing.
     */
    private function theGuestNamedIsNotTheCallers(Request $request, mixed $user): bool
    {
        return $user === 'offline' && !$this->identifiers->belongsToTheCaller($request['guest_id']);
    }

    /** Why the address this payment is for cannot be ordered with (not the payer's, gone, or an old Saudi address to complete first), or null when it can. */
    private function unusableAddressMessage(Request $request, mixed $user): ?string
    {
        $fromApp = in_array($request['payment_request_from'], ['app']);
        $guestId = $fromApp ? $request['guest_id'] : session('guest_id');

        try {
            $this->orderAddresses->assertOrderable(
                shippingId: $fromApp ? $request['address_id'] : session('address_id'),
                billingId: $fromApp ? $request['billing_address_id'] : session('billing_address_id'),
                customerId: $user === 'offline' ? $guestId : $user->id,
                isGuest: $user === 'offline',
                channel: $fromApp ? AddressChannel::Api : AddressChannel::Web,
                guestId: $guestId,
            );
        } catch (ValidationException $exception) {
            return $exception->validator->errors()->first();
        }

        return $this->whyTheGoodsMayNotGoThere(request: $request, addressId: $fromApp ? $request['address_id'] : session('address_id'));
    }

    /** The question the other ways of paying ask before they take money, asked before a gateway takes it. */
    private function whyTheGoodsMayNotGoThere(Request $request, int|string|null $addressId): ?string
    {
        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        if (app(ShippingOfAChangedAddress::class)->workOutAgain(cartGroupIds: $cartGroupIds, addressId: $addressId)) {
            return translate('shipping_price_is_another_one_for_this_address');
        }
        if (!ShippingEligibility::isAsked()) {
            return null;
        }

        $refusal = app(ShippingEligibility::class)->refusalBeforePayment(
            cartGroupIds: $cartGroupIds,
            address: empty($addressId) ? null : ShippingAddress::query()->find($addressId),
            method: $request['payment_method'] === null ? null : (string) $request['payment_method'],
        );

        return $refusal === null ? null : translate($refusal);
    }

    public function payment(Request $request): JsonResponse|Redirector|RedirectResponse
    {
        $user = Helpers::getCustomerInformation($request);

        // Before anything is read on this identity's behalf, and in the wording `APIGuestMiddleware` answers with, so the refusal a
        // caller sees is the same one whichever of the two routes they came through.
        if (in_array($request['payment_request_from'], ['app']) && $this->theGuestNamedIsNotTheCallers(request: $request, user: $user)) {
            return response()->json(['message' => 'Unauthorized', 'errors' => [['code' => 'guest_id', 'message' => 'Unauthorized']]], 401);
        }

        // Every other payer is somebody already -- a customer by their token, the website's shopper by its session -- so a guest the request
        // names beside that has to be theirs too. The website's form carries the shopper's id as `customer_id`, and the payer's name, phone
        // and address are read by it below.
        $this->identifiers->forgetAGuestTheCallerCannotProve(request: $request);
        if ($user === 'offline' && !in_array($request['payment_request_from'], ['app'])) {
            $this->identifiers->forgetAGuestTheCallerCannotProve(request: $request, namedIn: 'customer_id');
        }

        app(TriesAtCheckout::class)->countAnOrder(request: $request);
        app(WaysToPay::class)->assertMayPayANewOrder(
            method: (string) $request['payment_method'],
            isAGuest: $user === 'offline',
            cartGroupIds: CartManager::get_cart_group_ids(request: $request, type: 'checked'),
        );

        $orderAdditionalData = [];
        $validator = Validator::make($request->all(), [
            'payment_method' => 'required',
            'payment_platform' => 'required',
        ]);

        $response = OrderManager::checkValidationForCheckoutPages($request);
        if ($response['status'] == 0) {
            if (in_array($request['payment_request_from'], ['app'])) {
                $errorKeeper = [];
                foreach ($response['message'] as $index => $message) {
                    $errorKeeper[] = ['code' => $index, 'message' => $message];
                }
                return response()->json(['errors' => $errorKeeper], 403);
            } else {
                foreach ($response['message'] as $message) {
                    Toastr::error($message);
                }
                return $response['redirect'] ? redirect($response['redirect']) : redirect('/');
            }
        }

        $validator->sometimes('customer_id', 'required', function ($input) {
            return in_array($input->payment_request_from, ['app']);
        });
        $validator->sometimes('is_guest', 'required', function ($input) {
            return in_array($input->payment_request_from, ['app']);
        });

        if ($validator->fails()) { //api
            $errors = Helpers::validationErrorProcessor($validator);
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
            } else {
                foreach ($errors as $value) {
                    Toastr::error(translate($value['message']));
                }
                return back();
            }
        }

        // The payer is whoever the request is authenticated as. The app also sends customer_id and is_guest, and they are
        // kept for the order that is created once the gateway reports back, so they must not name anyone else.
        if (in_array($request['payment_request_from'], ['app'])) {
            $request->merge($user === 'offline' ? ['customer_id' => $request['guest_id'], 'is_guest' => 1] : ['customer_id' => $user->id, 'is_guest' => 0]);
        }

        if ($addressMessage = $this->unusableAddressMessage(request: $request, user: $user)) {
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json(['message' => $addressMessage, 'errors' => [['code' => 'address', 'message' => $addressMessage]]], 403);
            }
            Toastr::error($addressMessage);
            return redirect()->route('checkout-details');
        }

        /*
         * A payment the gateway can take in neither the customer's currency nor the market's own is refused, and never handed over in a
         * third one nobody asked for (D2-V1). Asked here, at the entry point, rather than beside the conversion further down: nothing has
         * been read or written yet, and the two answers this route already gives a refusal -- 403 with an `errors` list for the app, a
         * message and the payment page for the website -- are the ones every refusal above uses.
         */
        if ($currencyMessage = $this->unusableCurrencyMessage(request: $request)) {
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json(['message' => $currencyMessage, 'errors' => [['code' => 'payment-currency', 'message' => $currencyMessage]]], 403);
            }
            Toastr::error($currencyMessage);

            return redirect()->route('checkout-payment');
        }

        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        $carts = Cart::whereHas('product', function ($query) {
            return $query->active();
        })->whereIn('cart_group_id', $cartGroupIds)->where(['is_checked' => 1])->get();
        $productStockCheck = CartManager::product_stock_check($carts);
        if (!$productStockCheck && in_array($request['payment_request_from'], ['app'])) {
            return response()->json(['errors' => ['code' => 'product-stock', 'message' => 'The following items in your cart are currently out of stock']], 403);
        } elseif (!$productStockCheck) {
            Toastr::error(translate('the_following_items_in_your_cart_are_currently_out_of_stock'));
            return redirect()->route('shop-cart');
        }

        $verifyStatus = OrderManager::verifyCartListMinimumOrderAmount($request);
        if ($verifyStatus['status'] == 0 && in_array($request['payment_request_from'], ['app'])) {
            return response()->json(['errors' => ['code' => 'Check the minimum order amount requirement']], 403);
        } elseif ($verifyStatus['status'] == 0) {
            Toastr::info(translate('Check_minimum_order_amount_requirement'));
            return redirect()->route('shop-cart');
        }

        if (in_array($request['payment_request_from'], ['app'])) {
            $shippingMethod = getWebConfig(name: 'shipping_method');
            $physicalProductExist = false;
            foreach ($carts as $cart) {
                if ($cart->product_type == 'physical') {
                    $physicalProductExist = true;
                }

                if ($shippingMethod == 'inhouse_shipping') {
                    $adminShipping = ShippingType::where('seller_id', 0)->first();
                    $getShippingType = isset($adminShipping) == true ? $adminShipping->shipping_type : 'order_wise';
                } else {
                    if ($cart->seller_is == 'admin') {
                        $adminShipping = ShippingType::where('seller_id', 0)->first();
                        $getShippingType = isset($adminShipping) == true ? $adminShipping->shipping_type : 'order_wise';
                    } else {
                        $seller_shipping = ShippingType::where('seller_id', $cart->seller_id)->first();
                        $getShippingType = isset($seller_shipping) == true ? $seller_shipping->shipping_type : 'order_wise';
                    }
                }

                if ($getShippingType == 'order_wise') {
                    $cartShipping = CartShipping::where('cart_group_id', $cart->cart_group_id)->first();
                    if (!isset($cartShipping) && $physicalProductExist) {
                        return response()->json(['errors' => ['code' => 'shipping-method', 'message' => 'Data not found']], 403);
                    }
                }
            }

            if (($user == 'offline' && $request['is_check_create_account'])) {
                $getAPIProcess = self::getRegisterNewCustomerAPIProcess($request);
                if ($getAPIProcess['status'] == 0) {
                    return response()->json(['message' => translate('Already_registered')], 403);
                }
                $orderAdditionalData += [
                    'new_customer_info' => $getAPIProcess['data'],
                ];
            }
        }

        // Checked and held at once: of two customers who start to pay for the last piece, one goes on to the gateway and the other is told here.
        $held = app(UnitsHeldWhilePaying::class);
        if (!$held->hold(lines: $carts)) {
            $isGone = translate('the_following_items_in_your_cart_are_currently_out_of_stock');
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json(['message' => $isGone, 'errors' => ['code' => 'product-stock', 'message' => $isGone]], 403);
            }
            Toastr::error($isGone);

            return redirect()->route('shop-cart');
        }

        $redirectLink = $this->getCustomerPaymentRequest($request, $orderAdditionalData);

        /*
         * A refusal decided while the order was being read is answered the way every refusal above it is:
         * 403 and an `errors` list for the app, a message and a page for the browser. It used to be
         * answered with the URL of the checkout page, which the app branch below cannot tell from a
         * gateway's -- so a phone whose payment method a routing rule had ruled out was handed
         * `redirect_link` pointing at the website's checkout, with a 200 and nothing saying no.
         */
        if ($redirectLink instanceof PaymentStartRefused) {
            $held->letGo(shopperId: $carts->first()?->customer_id, isGuest: (bool) $carts->first()?->is_guest);
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json($redirectLink->toTheApp(), 403);
            }

            Toastr::error($redirectLink->message);

            return redirect()->route($redirectLink->route);
        }

        if (in_array($request['payment_request_from'], ['app'])) {
            return response()->json([
                'redirect_link' => $redirectLink,
                'new_user' => isset($orderAdditionalData['new_customer_info']) && $orderAdditionalData['new_customer_info'] != null ? 1 : 0,
            ], 200);
        } else {
            return redirect($redirectLink);
        }
    }

    function getRegisterNewCustomerAPIProcess($request)
    {
        $newCustomerRegister = [];
        $shippingAddress = ShippingAddress::where(['customer_id' => $request['guest_id'], 'is_guest' => 1, 'id' => $request->input('address_id')])->first();
        if ($request->has('address_id') && $request['address_id'] && $shippingAddress) {
            if (RegisteredCustomer::under(email: $shippingAddress['email'], phone: $shippingAddress['phone'])) {
                return ['status' => 0];
            } else {
                $newCustomerRegister = [
                    'status' => 1,
                    'data' => self::getRegisterNewCustomer(
                        request: $request,
                        address: $shippingAddress,
                        shippingId: $request['address_id'],
                        billingId: $request->has('billing_address_id') && $request['billing_address_id'] ? $request['billing_address_id'] : null
                    )
                ];
            }
        }

        $billingAddress = ShippingAddress::where(['customer_id' => $request['guest_id'], 'is_guest' => 1, 'id' => $request->input('billing_address_id')])->first();
        if ($request['address_id'] == null && $request->has('billing_address_id') && $request['billing_address_id'] && $billingAddress) {
            if (RegisteredCustomer::under(email: $billingAddress['email'], phone: $billingAddress['phone'])) {
                return ['status' => 0];
            } else {
                $newCustomerRegister = [
                    'status' => 1,
                    'data' => self::getRegisterNewCustomer(
                        request: $request,
                        address: $billingAddress,
                        shippingId: null,
                        billingId: $request['billing_address_id'],
                    )
                ];
            }
        }

        return $newCustomerRegister;
    }


    /** What the customer is told when the chosen gateway takes neither their currency nor the market's own, or null when the payment can be charged. */
    private function unusableCurrencyMessage(Request $request): ?string
    {
        if (app(StartAtTheDoor::class)->governs(request: $request)) {
            return null;
        }

        $decision = app(GatewayCurrencySupport::class)->decideForRequest($request);

        return $decision->refused() ? $decision->message() : null;
    }

    /**
     * Whom the gateway is told a guest is: the address this payment is for, or else the newest one that may be read back to them.
     *
     * @param array<string, mixed> $usedIn what is kept with the payment
     */
    private function addressOfTheGuestWhoPays(mixed $guestId, array $usedIn): ?ShippingAddress
    {
        $addresses = app(WhatAGuestReadsBack::class)->savedAddressesOf(query: ShippingAddress::query(), guestId: $guestId);
        $usedHere = array_filter([$usedIn['address_id'] ?? null, $usedIn['billing_address_id'] ?? null]);

        return (clone $addresses)->whereKey($usedHere)->first() ?? $addresses->latest()->first();
    }

    /** Does an active routing rule hide the chosen gateway for this order's amount and destination? */
    private function routingHidesTheChosenMethod(string $method, float $amount, int|string|null $addressId): bool
    {
        /*
         * ASK NOTHING BEFORE THERE IS ANYTHING TO ASK WITH. Until the routing-rules table exists no
         * rule can exist either, so the answer is already known -- and reading the offered gateway
         * list to work that out would add a query to EVERY payment start, and throw wherever
         * addon_settings is not there. (It is always there on the platform; it is not always there in
         * a test that builds only the tables its own feature touches, which is how this was found.)
         *
         * This is the same shape as the routing service's own guard, kept here as well so the cost is
         * not paid before the feature is in use.
         */
        if ($method === '' || !Schema::hasTable('payment_routing_rules')) {
            return false;
        }

        $country = $addressId ? ShippingAddress::find($addressId)?->country : null;
        // A pay-later gateway is offered from a company's own account and is in no platform list, and the rules judge it all the same.
        $payLater = app(BnplMode::class)->concerns($method) ? [$method] : [];
        $offered = [...payment_gateways()->pluck('key_name')->filter()->values()->all(), ...$payLater];

        return (new PaymentRoutingService())->hides(gateway: $method, availableGateways: $offered, amount: $amount, country: $country);
    }

    /** Why this basket's route does not allow the chosen way of paying, or null when it does (D2-06, D2-18). */
    private function routeRefusesTheChosenMethod(Request $request, int|string|null $addressId): ?string
    {
        if (!PaymentMethodsOnTheRoute::isAsked()) {
            return null;
        }

        return app(PaymentMethodsOnTheRoute::class)->refusalForCheckout(
            cartGroupIds: CartManager::get_cart_group_ids(request: $request, type: 'checked'),
            destination: $addressId === null ? null : ShippingAddress::query()->whereKey($addressId)->value('country'),
            method: (string) $request['payment_method'],
        );
    }

    function getRegisterNewCustomer($request, $address, $shippingId = null, $billingId = null): array
    {
        return [
            'name' => $address['contact_person_name'],
            'f_name' => $address['contact_person_name'],
            'l_name' => '',
            'email' => $address['email'],
            'phone' => $address['phone'],
            'is_active' => 1,
            ...PasswordOfAPendingAccount::kept($request['password']),
            'referral_code' => Helpers::generate_referer_code(),
            'shipping_id' => $shippingId,
            'billing_id' => $billingId,
            'marketing_consent' => app(MarketingConsentChoice::class)->answersToCarry(input: $request->all()),
        ];
    }

    public function success(Request $request): JsonResponse
    {
        return response()->json(['message' => 'Payment succeeded'], 200);
    }

    public function fail(Request $request): JsonResponse|RedirectResponse|\Illuminate\Contracts\View\View
    {
        // The apps expect JSON here; but gateways also redirect the shopper's
        // BROWSER to this route, which used to dead-end on raw {"message":
        // "Payment failed"} with a 403. Browsers now get a page with a way
        // back into checkout.
        if ($request->expectsJson() || (session()->has('payment_mode') && session('payment_mode') == 'app')) {
            return response()->json(['message' => 'Payment failed'], 403);
        }
        // A page of the browser says that somebody is back and never how a payment ended: what is still undecided is waiting, not failed.
        if ($open = app(StartAtTheDoor::class)->newestOpenPaymentOf(request: $request)) {
            return redirect()->route('payment-waiting', ['payment' => $open->id]);
        }

        return view(VIEW_FILE_NAMES['payment_failed'] ?? 'web-views.checkout.payment-failed');
    }

    public function web_payment_success(Request $request)
    {
        if ($request->flag == 'success') {
            if (session()->has('payment_mode') && session('payment_mode') == 'app') {
                return response()->json(['message' => 'Payment succeeded'], 200);
            } else {
                $transactionReference = WayBackFromAPayment::referenceIn(token: $request['token']);
                if ($transactionReference) {
                    $orderIds = Order::where(['transaction_ref' => $transactionReference])->get()->pluck('id')->toArray();
                    session(['order_success_ids' => $orderIds]);
                }
                if (empty($orderIds) && $open = app(StartAtTheDoor::class)->newestOpenPaymentOf(request: $request)) {
                    return redirect()->route('payment-waiting', ['payment' => $open->id]);
                }

                Toastr::success(translate('Payment_success'));
                session()->forget('newCustomerRegister');
                if (auth()->guard('customer')->check()) {
                    return redirect()->route('account-oder');
                } else {
                    return redirect()->route('home');
                }
            }
        } else {
            if (session()->has('payment_mode') && session('payment_mode') == 'app') {
                return response()->json(['message' => 'Payment failed'], 403);
            } else {
                // Was: toast + homepage — the shopper lost all order context and
                // had to find their own way back to checkout.
                Toastr::error(translate('Payment_failed') . '!');
                return redirect()->route('payment-fail');
            }
        }
    }

    public function getCustomerPaymentRequest(Request $request, $orderAdditionalData = []): mixed
    {
        $additionalData = [
            'business_name' => getWebConfig(name: 'company_name'),
            'business_logo' => getStorageImages(path: getWebConfig('company_web_logo'), type: 'shop'),
            'payment_mode' => $request->has('payment_platform') ? $request['payment_platform'] : 'web',
        ];

        $user = Helpers::getCustomerInformation($request);

        $getGuestId = $request['is_guest'] ? $request['guest_id'] : (session('guest_id') ?? 0);
        $isGuestUser = ($user == 'offline') ? 1 : 0;
        $getCustomerID = null;
        $isGuestUserInOrder = $isGuestUser;
        if ($user == 'offline' && session('newCustomerRegister')) {
            $additionalData['new_customer_info'] = session('newCustomerRegister') ?? null;
            $additionalData['customer_id'] = $getGuestId;
            $additionalData['address_id'] = session('newCustomerRegister')['address_id'] ?? null;
            $additionalData['billing_address_id'] = session('newCustomerRegister')['billing_address_id'] ?? null;
            $getCustomerID = $getGuestId;
            $isGuestUserInOrder = 0;
        } elseif ($user == 'offline' && !session('newCustomerRegister') && isset($orderAdditionalData['new_customer_info'])) {
            $additionalData['new_customer_info'] = $orderAdditionalData['new_customer_info'];
            $getCustomerID = $getGuestId;
            $isGuestUserInOrder = $isGuestUser;
        } elseif ($user != 'offline') {
            $getCustomerID = 0;
            $isGuestUserInOrder = 0;
        }

        $additionalData['is_guest'] = $isGuestUser;
        if (in_array($request['payment_request_from'], ['app'])) {
            $additionalData['customer_id'] = $request['customer_id'];
            $additionalData['guest_id'] = $request['guest_id'];
            $additionalData['is_guest'] = $request['is_guest'];
            $additionalData['order_note'] = $request['order_note'];
            $additionalData['address_id'] = $request['address_id'];
            $additionalData['billing_address_id'] = $request['billing_address_id'];
            $additionalData['coupon_code'] = $request['coupon_code'];
            $additionalData['coupon_discount'] = $request['coupon_discount'];
            $additionalData['payment_request_from'] = $request['payment_request_from'];
        } else {
            $additionalData['customer_id'] = $user != 'offline' ? $user->id : $getCustomerID;
            $additionalData['order_note'] = session('order_note') ?? null;
            $additionalData['address_id'] = session('address_id') ?? 0;
            $additionalData['billing_address_id'] = session('billing_address_id') ?? 0;

            $additionalData['coupon_code'] = session('coupon_code') ?? null;
            $additionalData['coupon_discount'] = session('coupon_discount') ?? 0;
            $additionalData['payment_request_from'] = $request['payment_mode'] ?? 'web';
        }
        $additionalData['new_customer_id'] = $getCustomerID;
        $additionalData['is_guest_in_order'] = $isGuestUserInOrder;
        // The order is written when the gateway reports back, in a request that knows nothing of what this customer was shown.
        $additionalData += $this->acceptedLegalTexts->toKeepWithAPayment(request: $request);
        $additionalData += $this->visitOfAPayment->toKeep(request: $request);
        $additionalData[BundleOffers::KEPT_WITH_A_PAYMENT_AS] = $this->bundleOffers->onSaleTo(customerId: $user == 'offline' ? null : (int) $user['id']);

        if (in_array($request['payment_request_from'], ['app'])) {
            $couponCode = $request['coupon_code'] ?? '';
        } else {
            $couponCode = session()->has('coupon_code') ? session('coupon_code') : '';
        }

        $customer = Helpers::getCustomerInformation($request);
        $vendorWiseCartList = OrderManager::processOrderGenerateData(data: [
            'coupon_code' => $couponCode,
            'requestObj' => $request,
        ]);
        $additionalData += $this->credit->toKeep(request: $request, couponCode: CouponGrant::couponOfTheCart($vendorWiseCartList)['code']);
        $paymentAmount = WhatTheCustomerPays::ofTheOrders($vendorWiseCartList);
        $additionalData[PricesAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS] = PricesAPaymentStartedWith::ofTheBasket(vendorWiseCartList: $vendorWiseCartList);
        // Taken before the amount is turned into the currency a gateway is asked for: a routing limit is typed in the shop's own (d:614).
        $totalInTheShopsCurrency = usdAmountInDefaultCurrency(amount: $paymentAmount);

        if ($customer == 'offline') {
            $address = $this->addressOfTheGuestWhoPays(guestId: $request['customer_id'], usedIn: $additionalData);
            if ($address) {
                $payer = new Payer(
                    $address->contact_person_name,
                    EmailOfTheCustomer::orWhatWasFound(request: $request, email: $address->email),
                    $address->phone,
                    ''
                );
            } else {
                $payer = new Payer(
                    'Contact person name',
                    '',
                    '',
                    ''
                );
            }
        } else {
            $payer = new Payer(
                $customer['f_name'] . ' ' . $customer['l_name'],
                EmailOfTheCustomer::orWhatWasFound(request: $request, email: $customer['email']),
                $customer['phone'],
                ''
            );
            if (empty($customer['phone'])) {
                Toastr::error(translate('please_update_your_phone_number'));
                return route('checkout-payment');
            }
        }

        $door = app(StartAtTheDoor::class);
        $isChosenAtTheDoor = $door->governs(request: $request);
        if ($refusal = $door->refusalOfTheBasket(request: $request, amount: (float) $paymentAmount, addressId: $additionalData['address_id'] ?? null)) {
            return $refusal;
        }

        $additionalData += $door->toKeep($request);
        $currency_code = $isChosenAtTheDoor
            ? app(GatewayCurrencySupport::class)->customersCurrencyCode($request)
            : app(GatewayCurrencySupport::class)->decideForRequest($request)->chargedIn();
        if (getWebConfig(name: 'currency_model') == 'multi_currency') {
            $paymentAmount = usdToAnotherCurrencyConverter(currencyCode: $currency_code, amount: $paymentAmount);
        }
        $additionalData[BasketAPaymentStartedWith::KEPT_WITH_A_PAYMENT_AS] = BasketAPaymentStartedWith::toKeep(
            groups: $vendorWiseCartList,
            charged: $paymentAmount,
            shippingAddressId: $additionalData['address_id'],
            billingAddressId: $additionalData['billing_address_id'],
        );

        /*
         * A routing rule that hides this gateway must refuse the payment, not merely hide the button
         * (D2-06). A customer who was offered the method before the rule was written, who kept a
         * checkout page open, or who posts the method straight to this route would otherwise be handed
         * to a gateway the rules say must not take this order -- and the money moves before anything
         * notices. Judged with the order in front of us, so amount-bound and country-bound rules count
         * here even though the global config answer could not decide them.
         *
         * Only a gateway the platform offers at all is judged: whether an unknown gateway may start a
         * payment is a different question with its own answer, and this must not take it over.
         */
        if (!$isChosenAtTheDoor && $this->routingHidesTheChosenMethod(method: (string) $request['payment_method'], amount: (float) $totalInTheShopsCurrency, addressId: $additionalData['address_id'] ?? null)) {
            return new PaymentStartRefused(
                code: 'payment-method',
                message: translate('this_payment_method_is_not_available_for_this_order'),
                route: 'checkout-payment',
            );
        }

        /*
         * And the ROUTE, which a routing rule cannot express (D2-06, D2-18): a rule names the destination, the amount and the shop, and
         * a route is the PAIR -- the market the goods leave and the country they arrive in. A cross-border payment may use only the
         * methods its route allows, and that has to be refused at the start as well as hidden in the list, for the same reason the rule
         * above is: a customer who kept a page open, or who posts the method straight to this route, would otherwise be handed to a
         * gateway the route does not allow and the money would move before anything noticed. Off by default, when it answers null
         * before reading anything.
         */
        if ($routeRefusal = $this->routeRefusesTheChosenMethod(request: $request, addressId: $additionalData['address_id'] ?? null)) {
            return new PaymentStartRefused(
                code: 'payment-method',
                message: translate($routeRefusal),
                route: 'checkout-payment',
            );
        }

        // And a method that is paid later only while it is offered for this very order: its market, its currency, its amount (D2-09). The page that
        // listed it may be an hour old, and the app lists methods without knowing an amount at all.
        if (!$isChosenAtTheDoor && app(BnplOffer::class)->refusesToTake(
            gateway: (string) $request['payment_method'],
            chargedIn: (string) $currency_code,
            amount: $paymentAmount,
            shoppingIn: $request['current_currency_code'] ?? session('currency_code'),
        )) {
            return new PaymentStartRefused(
                code: 'payment-method',
                message: translate('this_payment_method_is_not_available_for_this_order'),
                route: 'checkout-payment',
            );
        }

        $paymentInfo = new PaymentInfo(
            success_hook: 'digital_payment_success',
            failure_hook: 'digital_payment_fail',
            currency_code: $currency_code,
            payment_method: $request['payment_method'],
            payment_platform: $request['payment_platform'],
            payer_id: $customer == 'offline' ? $request['customer_id'] : $customer['id'],
            receiver_id: '100',
            additional_data: $additionalData,
            payment_amount: $paymentAmount,
            external_redirect_link: $request['payment_platform'] == 'web' ? WayBackFromAPayment::ofTheShop(address: $request['external_redirect_link']) : null,
            attribute: 'order',
            attribute_id: idate("U")
        );

        $receiverInfo = new Receiver('receiver_name', 'example.png');

        // The shopper has been handed to the gateway. Recorded here because it is the last moment
        // the application knows about a payment that may never come back: without it, someone who
        // abandoned at the gateway is invisible and there is no abandonment rate to compute — the
        // event was in the catalogue, mapped in the recorder and charted, and nothing emitted it.
        app(Analytics::class)->paymentAttempted(
            gateway: (string) $request['payment_method'],
            outcome: 'started',
            amount: (float) $paymentAmount,
        );

        return $this->generate_link($payer, $paymentInfo, $receiverInfo);
    }

    public function customer_add_to_fund_request(Request $request): JsonResponse|Redirector|RedirectResponse
    {
        // Money added to a wallet that was switched off is written down nowhere, so it is not taken.
        if (getWebConfig(name: 'add_funds_to_wallet') != 1 || (getWebConfig(name: 'wallet_status') ?? 1) != 1) {
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json(['message' => 'Add funds to wallet is deactivated'], 403);
            }
            Toastr::error(translate('add_funds_to_wallet_is_deactivated'));
            return back();
        }

        $typedIn = CheckoutCurrency::forOrder(
            shoppingIn: is_string($request['current_currency_code']) ? $request['current_currency_code'] : session('currency_code')
        );

        $validator = Validator::make($request->all(), [
            // `numeric`, because the figure is never checked again as text: Convert::usdPaymentModule -> WhatAPaymentIsWorth::storedUnitsFor
            // ends in floatval(), which READS a string it cannot parse rather than refusing it -- "1,000" is 1.0, so a customer naming a
            // thousand would have every refusal, conversion and gateway call below read one. The smallest coin of the currency it is typed
            // in (0.01 of a riyal, 0.001 of a dinar) is the figure's own floor: a shop whose customer-settings screen has never been saved
            // has no minimum and no maximum, and `0 >= 0 && 0 <= 0` let a top-up for nothing start. The sibling money writers ask the same
            // way (SellerPayoutController, DeliveryManCashCollectController).
            'amount' => 'required|numeric|min:' . smallestUnitOf(currencyCode: $typedIn),
            'payment_method' => 'required',
            'payment_platform' => 'required',
        ]);

        if ($validator->fails()) {
            $errors = Helpers::validationErrorProcessor($validator);
            if (in_array($request->payment_request_from, ['app'])) {
                return response()->json(['errors' => $errors]);
            } else {
                foreach ($errors as $value) {
                    Toastr::error(translate($value['message']));
                }
                return back();
            }
        }

        // Same question as the payment start, same answer, in the shape this method's own refusals use.
        if ($currencyMessage = $this->unusableCurrencyMessage(request: $request)) {
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json(['message' => $currencyMessage], 403);
            }
            Toastr::error($currencyMessage);

            return back();
        }

        $door = app(StartAtTheDoor::class);
        if ($refusal = $door->refusalOfATopUp(request: $request)) {
            if (in_array($request['payment_request_from'], ['app'])) {
                return response()->json($refusal->toTheApp(), 403);
            }
            Toastr::error($refusal->message);

            return back()->with('error', $refusal->message);
        }

        $currencySupport = app(GatewayCurrencySupport::class);
        $currentCurrency = $currencySupport->customersCurrencyCode($request);
        $currency_code = $door->governs(request: $request) ? $currentCurrency : $currencySupport->decideForRequest($request)->chargedIn();
        $paymentAmount = $request['amount'];
        if (getWebConfig(name: 'currency_model') == 'multi_currency') {
            // The figure comes through the guard: it is what the gateway will be asked for and what the credit will be written at, and
            // under `multi_currency` the two readings of a payment disagree by the rate of the default currency (E-V1). A top-up is
            // refused rather than started at a figure nobody has decided; where the readings agree the figure is today's, to the digit.
            $paymentAmount = usdToAnotherCurrencyConverter(
                currencyCode: $currency_code,
                amount: WhatAPaymentIsWorth::storedUnitsWhereMoneyMoves(amount: $request['amount'], currency: $currentCurrency, path: 'wallet_top_up_start'),
            );
        }

        $minimumAddFundAmount = getWebConfig(name: 'minimum_add_fund_amount') ?? 0;
        $maximumAddFundAmount = getWebConfig(name: 'maximum_add_fund_amount') ?? 0;

        if (!(Convert::usdPaymentModule($request['amount'], $currentCurrency) >= Convert::usdPaymentModule($minimumAddFundAmount, 'USD')) || !(Convert::usdPaymentModule($request['amount'], $currentCurrency) <= Convert::usdPaymentModule($maximumAddFundAmount, 'USD'))) {
            $errors = [
                'minimum_amount' => $minimumAddFundAmount ?? 0,
                'maximum_amount' => $maximumAddFundAmount ?? 1000,
            ];
            if (in_array($request->payment_request_from, ['app'])) {
                return response()->json($errors, 202);
            } else {
                Toastr::error(translate('the_amount_needs_to_be_between') . ' ' . webCurrencyConverter($minimumAddFundAmount) . ' - ' . webCurrencyConverter($maximumAddFundAmount));
                return back();
            }
        }

        $additional_data = [
            // Read the way getCustomerPaymentRequest() reads them. A shop whose website-setup screen nobody has opened has no
            // `company_name` and no `company_web_logo` row at all: the name was read off `->first()->value`, which raised on
            // the missing row, and the logo was indexed out of a null -- a 500 at the moment the customer pressed pay.
            // getStorageImages() answers a placeholder for a shop with no logo.
            'business_name' => getWebConfig(name: 'company_name'),
            'business_logo' => getStorageImages(path: getWebConfig('company_web_logo'), type: 'shop'),
            'payment_mode' => $request->has('payment_platform') ? $request->payment_platform : 'web',
            ...$door->toKeep($request),
        ];

        $customer = Helpers::getCustomerInformation($request);

        if (in_array($request->payment_request_from, ['app'])) {
            $additional_data['customer_id'] = $customer->id;
            $additional_data['payment_request_from'] = $request->payment_request_from;
        }

        $payer = new Payer(
            $customer->f_name . ' ' . $customer->l_name,
            EmailOfTheCustomer::orWhatWasFound(request: $request, email: $customer['email']),
            $customer->phone,
            ''
        );

        $payment_info = new PaymentInfo(
            success_hook: 'add_fund_to_wallet_success',
            failure_hook: 'add_fund_to_wallet_fail',
            currency_code: $currency_code,
            payment_method: $request->payment_method,
            payment_platform: $request->payment_platform,
            payer_id: $customer->id,
            receiver_id: '100',
            additional_data: $additional_data,
            payment_amount: $paymentAmount,
            external_redirect_link: $request->payment_platform == 'web' ? WayBackFromAPayment::ofTheShop(address: $request->external_redirect_link) : null,
            attribute: 'add_funds_to_wallet',
            attribute_id: idate("U")
        );

        $receiver_info = new Receiver('receiver_name', 'example.png');

        $redirect_link = Payment::generate_link($payer, $payment_info, $receiver_info);

        if (in_array($request['payment_request_from'], ['app'])) {
            return response()->json(['redirect_link' => $redirect_link], 200);
        } else {
            return redirect($redirect_link);
        }
    }

    public function customerOrderEditPayDueAmount(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_method' => 'required',
            'payment_platform' => 'required',
            'order_due_payment_note' => 'nullable|string',
            'method_id' => 'required_if:payment_method,offline_payment',
            'payment_note' => 'nullable|string',
        ]);
        if ($validator->fails()) {
            $errors = Helpers::validationErrorProcessor($validator);
            if ($request->payment_request_from === 'app') {
                return response()->json(['errors' => $errors]);
            }
            foreach ($errors as $error) {
                Toastr::error(translate($error['message']));
            }
            return back();
        }

        $validated = $validator->validated();
        app(StorefrontPaymentMethods::class)->assertChoiceIsNotSwitchedOff(choice: (string) $validated['payment_method']);
        app(WaysToPay::class)->assertIsOpen(method: (string) $validated['payment_method']);

        $order = Order::find($validated['order_id']);
        if (!$order) {
            Toastr::error(translate('Order_not_found'));
            return back();
        }

        $customer = auth('customer')->user() ?? 'offline';
        if (!$this->mayPayEditOrderDue(order: $order, customer: $customer, paymentMethod: $validated['payment_method'])) {
            if ($request->payment_request_from === 'app') {
                return response()->json(['errors' => [['code' => 'order_id', 'message' => translate('Order_not_found')]]]);
            }
            Toastr::error(translate('Order_not_found'));
            return back();
        }

        // The row a due payment belongs to is the one the admin and vendor order screens READ it from -- `latestEditHistory`, which is an
        // edit that left a due or a return amount -- and the one the app's own due-payment route writes. This read the newest edit of any
        // kind instead, so a payment could be recorded on a row no screen shows; and when an order had no such edit at all, `update()` on
        // null was a 500 on this route for cash and for offline payment alike.
        $orderEditHistory = $order->latestEditHistory;

        if ($orderEditHistory === null) {
            return $this->refuseTheDuePayment(request: $request, message: translate('this_order_has_no_due_payment_to_pay'));
        }

        if ($validated['payment_method'] === 'wallet') {
            if (getWebConfig('wallet_status') != 1 && $request['payment_method'] == 'wallet') {
                Toastr::error(translate('wallet_is_deactivated'));
                return back();
            }

            $response = $this->payEditOrderDueByCustomerWallet(order: $order, customer: $customer);
            if ($response['status']) {
                OrderManager::sendPushNotificationAfterDuePayment(order: $order);
                Toastr::success($response['message']);
            } else {
                Toastr::error($response['message']);
            }
            return back();
        }

        if ($validated['payment_method'] === 'offline_payment') {
            // The record IS the payment here: nobody can check a transfer against the bank without the method and the reference the admin
            // asked for. This used to build the record only `if (isset($method))` and record `offline_payment` with an EMPTY block when the
            // id named no offered method -- then push the seller and tell the customer `payment_successful`.
            $offeredMethods = app(OfferedOfflinePaymentMethod::class);
            $method = $offeredMethods->offered($validated['method_id']);

            if ($method === null) {
                return $this->refuseTheDuePayment(request: $request, message: translate('offline_payment_method_not_found'));
            }

            $orderEditHistory->update([
                'order_due_payment_method' => 'offline_payment',
                'order_due_payment_info' => $offeredMethods->detailsFor(
                    method: $method,
                    values: $request->all(),
                    alsoRecord: ['payment_note' => $validated['payment_note'] ?? ''],
                ),
            ]);
            OrderManager::sendPushNotificationAfterDuePayment(order: $order);
            Toastr::success(translate('payment_successful'));
            return back();
        }

        if ($validated['payment_method'] === 'cash_on_delivery') {
            if ($request->filled('bring_change_amount_input')) {
                $order->bring_change_amount = $request['bring_change_amount_input'];
                // Cash is not a gateway. This used to ask the GATEWAY CAPABILITY MAP what currency a
                // cash payment is in; `cash_on_delivery` has no entry there, so the lookup matched
                // nothing and fell through to that map's last line, `return 'USD'` -- labelling every
                // multi-currency cash order USD on the admin order screen, whatever the customer was
                // shopping in. Now the same answer its three siblings already use.
                $order->bring_change_amount_currency = CheckoutCurrency::forOrder(
                    $request->current_currency_code ?? session('currency_code')
                );
                $order->save();
            }
            $orderEditHistory->update(['order_due_payment_method' => 'cash_on_delivery']);
            OrderManager::sendPushNotificationAfterDuePayment(order: $order);
            Toastr::success(translate('payment_method_updated'));
            return back();
        }

        $response = $this->payEditOrderDueByDigitalPayment(request: $request, order: $order, customer: $customer);
        if ($response['status'] && isset($response['message'])) {
            Toastr::success($response['message']);
        } elseif (!$response['status'] && isset($response['message'])) {
            Toastr::error($response['message']);
        }

        if ($response['redirect_link']) {
            return $request->payment_request_from === 'app' ? response()->json(['redirect_link' => $response['redirect_link']]) : redirect($response['redirect_link']);
        }
        return back();
    }

    /**
     * How this route says no, to whichever of its two callers asked: the app reads `errors`, the website reads the toast it is sent back to.
     *
     * One place, because every refusal here must also do the thing a refusal is FOR -- leave the order's record untouched, send no push and
     * never show `payment_successful`.
     */
    private function refuseTheDuePayment(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->payment_request_from === 'app') {
            return response()->json(['errors' => [['code' => 'payment_method', 'message' => $message]]], 403);
        }

        Toastr::error($message);

        return back();
    }

    private function mayPayEditOrderDue(Order $order, User|GuardUser|string $customer, string $paymentMethod): bool
    {
        if (!is_string($customer)) {
            return !$order['is_guest'] && (int)$order['customer_id'] === (int)$customer['id'];
        }

        $verifiedTrackingOrderId = session(UserProfileController::VERIFIED_TRACKING_ORDER_SESSION_KEY);

        return $paymentMethod !== 'wallet'
            && $verifiedTrackingOrderId !== null
            && (int)$verifiedTrackingOrderId === (int)$order['id'];
    }
}
