<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Services\Checkout\WaysToPay;
use App\Services\Payments\CheckoutCurrency;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Events\DigitalProductOtpVerificationEvent;
use App\Events\RefundEvent;
use App\Http\Controllers\Controller;
use App\Services\Payments\OfferedOfflinePaymentMethod;
use App\Http\Requests\API\v1\RefundStoreRequest;
use App\Models\AdminWallet;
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
use App\Services\Storefront\StorefrontCurrency;
use App\Traits\CommonTrait;
use App\Traits\FileManagerTrait;
use App\Traits\OrderEditManager;
use App\Traits\SmsGateway;
use App\Models\User;
use App\Utils\CartManager;
use App\Utils\Convert;
use App\Utils\CustomerManager;
use App\Utils\Helpers;
use App\Utils\ImageManager;
use App\Utils\OrderManager;
use App\Utils\SMSModule;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

class OrderEditController extends Controller
{
    use CommonTrait, FileManagerTrait, OrderEditManager;

    public function __construct(
        private readonly OrderService $orderService,
        private readonly StorefrontCurrency $storefrontCurrency,
    )
    {
    }

    /**
     * The order the caller may pay the due amount of, or null. Identity comes from the bearer token only: a signed-in customer reaches
     * their own customer orders, a guest reaches only a guest order placed under the guest_id they send, and the wallet is never open
     * to a guest. A posted `user` or customer id is never trusted.
     */
    private function findCallerOrder(Request $request, bool $allowGuest = true): ?Order
    {
        $query = Order::with(['latestEditHistory'])->where('id', $request['order_id']);

        if (auth('api')->check()) {
            return $query->where(['customer_id' => auth('api')->id(), 'is_guest' => 0])->first();
        }

        $guestId = $this->guestIdFrom(request: $request);
        if (!$allowGuest || $guestId === null) {
            return null;
        }

        return app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $guestId)->first();
    }

    /** A guest_id is only ever a positive whole number in plain digits; anything else would let the database coerce it into another id. */
    private function guestIdFrom(Request $request): ?int
    {
        $guestId = $request['guest_id'];
        $isPlainDigits = (is_string($guestId) || is_int($guestId)) && ctype_digit((string) $guestId);

        return $isPlainDigits && (int) $guestId > 0 ? (int) $guestId : null;
    }

    public function duePaymentByWallet(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_method' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        app(WaysToPay::class)->assertIsOpen(method: WaysToPay::WALLET);

        $user = Helpers::getCustomerInformation($request);
        if (!$user || $user === 'offline') {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $order = Order::with(['latestEditHistory'])->where('id', $request['order_id'])->ownedByCustomer(customerId: $user['id'])->first();
        if (!$order) {
            return response()->json(['message' => translate('Order_not_found')], 401);
        }

        if (getWebConfig('wallet_status') != 1 && $request['payment_method'] == 'wallet') {
            return response()->json(['message' => translate('wallet_is_deactivated')], 403);
        }

        $response = $this->payEditOrderDueByCustomerWallet(order: $order, customer: $user);
        return response()->json([
            'message' => $response['message'],
        ], ($response['status'] ? 200 : 403));
    }

    public function duePaymentByCod(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_method' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $order = $this->findCallerOrder(request: $request);
        if (!$order) {
            return response()->json(['message' => translate('Order_not_found')], 401);
        }


        // Same rule as its offline sibling below: with no edit that left a due amount there is no row to record a choice on, and this
        // matched none and answered `payment_method_updated` regardless.
        $history = $order->latestEditHistory;

        if ($history === null) {
            return response()->json(['errors' => [['code' => 'order_id', 'message' => translate('this_order_has_no_due_payment_to_pay')]]], 403);
        }

        $history->update(['order_due_payment_method' => 'cash_on_delivery']);

        if ($request['bring_change_amount']) {
            // One answer to what currency this purchase is in, shared with the website's own checkout: the money of the storefront the
            // request is served from while it trades in its own, and otherwise the code this endpoint has always used.
            $pickedByTheClient = getWebConfig(name: 'currency_model') == 'multi_currency' ? $request->current_currency_code : null;
            $currencyCode = $this->storefrontCurrency->purchaseCurrencyCode(picked: $pickedByTheClient)
                ?? CheckoutCurrency::platformDefault();
            Order::where('id', $order['id'])->update([
                'bring_change_amount' => $request['bring_change_amount'] ?? 0,
                'bring_change_amount_currency' => $currencyCode,
            ]);
        }
        return response()->json(['message' => translate('payment_method_updated')], 200);
    }

    public function duePaymentByOfflinePayment(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_method' => 'required',
            'order_due_payment_note' => 'nullable|string',
            'method_id' => 'required_if:payment_method,offline_payment',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $order = $this->findCallerOrder(request: $request);
        if (!$order) {
            return response()->json(['message' => translate('Order_not_found')], 401);
        }

        $offeredMethods = app(OfferedOfflinePaymentMethod::class);
        $method = $offeredMethods->offered($request['method_id']);

        if ($method === null) {
            return response()->json(['errors' => [['code' => 'method_id', 'message' => translate('offline_payment_method_not_found')]]], 403);
        }

        // An order with no edit that left a due amount has nothing to pay and no row to record a payment on. This matched no row and
        // answered `Payment_Method_Updated` all the same, so an app was told a payment it never recorded had been made.
        $history = $order->latestEditHistory;

        if ($history === null) {
            return response()->json(['errors' => [['code' => 'order_id', 'message' => translate('this_order_has_no_due_payment_to_pay')]]], 403);
        }

        $history->update([
            'order_due_payment_method' => 'offline_payment',
            'order_due_payment_info' => $offeredMethods->detailsFor(
                method: $method,
                values: (array) json_decode(base64_decode((string) $request['method_informations']), associative: true),
            ),
            'order_due_payment_note' => $request['order_due_payment_note'] ?? '',
        ]);

        return response()->json(['message' => translate('payment_method_updated')], 200);
    }

    public function duePaymentByDigitalPayment(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_id' => 'required',
            'payment_method' => 'required',
            'current_currency_code' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        $order = $this->findCallerOrder(request: $request);
        if (!$order) {
            return response()->json(['message' => translate('Order_not_found')], 401);
        }

        $customer = auth('api')->user() ?? 'offline';
        $response = $this->payEditOrderDueByDigitalPayment(request: $request, order: $order, customer: $customer);

        if (!$response['status'] && isset($response['message'])) {
            /*
             * 401 is what this route has always answered a failed due payment, and the cases that already
             * used it keep it. But the customer app treats ANY 401 as a dead session and clears the login
             * token (api_error_handler.dart case 401 -> AuthController::clearSharedData), so a refusal the
             * platform expects -- a gateway that cannot take the customer's currency -- would sign them out
             * in the middle of paying. A refusal that names itself is answered 403, which the same client
             * displays without touching the token.
             */
            return response()->json(['message' => $response['message']], isset($response['refusal']) ? 403 : 401);
        }

        if ($response['redirect_link']) {
            return response()->json(['redirect_link' => $response['redirect_link']]);
        }

        return response()->json(['message' => $response['message'] ?? 'Failed'], 403);
    }

}
