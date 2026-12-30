<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\ShippingAddress;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\MixedProviderNotice;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Services\Shipping\CheckoutCustomsQuote;
use App\Utils\CartManager;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Customer-facing fulfillment data for the mobile apps. Purely additive: new endpoints, no existing
 * response shape changes. Customers see shipments, statuses and tracking — never provider names.
 */
class FulfillmentController extends Controller
{
    /** GET /api/v1/cart/fulfillment-notice — should the app warn that the order may arrive in several shipments? */
    public function cartNotice(Request $request, MixedProviderNotice $notice): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);

        $productIds = Cart::query()
            ->when($user == 'offline', static fn ($query) => $query->where(['customer_id' => $request->guest_id, 'is_guest' => 1]))
            ->when($user != 'offline', static fn ($query) => $query->where(['customer_id' => $user->id, 'is_guest' => '0']))
            ->where('is_checked', 1)
            ->pluck('product_id');

        return response()->json(['mixed_provider_notice' => $notice->forProducts($productIds)], 200);
    }

    /**
     * GET /api/v1/cart/customs-duty?address_id= — what the app tells the customer about customs duty BEFORE payment (H1-09).
     *
     * `customs_duty` is null while duty is off and for a basket that crosses no border, and an app reading null draws no line: a line
     * about duty on an order that never approaches a border is noise. A route nobody has written a rule for answers `not_quoted` with its
     * own sentence rather than an amount of zero, because a zero says the goods cross free and nobody may say that without a rule.
     *
     * The address has to be the caller's own: the country of somebody else's address is not theirs to read, and the id arrives from a
     * request. An address that is not theirs reads as no destination at all, so there is nothing to quote and nothing to say -- refusing
     * an order whose destination is unknown is the engine's job, which it already does.
     *
     * `order_tax` names the tax that is in the total of a basket that crosses a border (h:189), and is null for every other one and while the naming is off. An app
     * that does not know it reads the duty as before.
     *
     * `amount` and `basis` are numbers, and PHP writes a whole float without its decimal point, so 5.0 goes out as `5`: a client reads
     * them as numbers rather than assuming a decimal.
     */
    public function customsDuty(Request $request, CheckoutCustomsQuote $quotes): JsonResponse
    {
        $user = Helpers::getCustomerInformation($request);
        $isGuest = $user === 'offline';

        $ownAddresses = $isGuest
            ? app(WhatAGuestReadsBack::class)->savedAddressesOf(query: ShippingAddress::query(), guestId: $request['guest_id'])
            : ShippingAddress::query()->where(['customer_id' => $user->id, 'is_guest' => 0]);
        $destination = $ownAddresses
            ->whereKey($request['address_id'])
            ->value('country');

        $cartGroupIds = CartManager::get_cart_group_ids(request: $request, type: 'checked');
        $quote = $quotes->forCart($cartGroupIds, $destination);
        $notice = $quote?->noticeKey();
        $tax = $quotes->taxOfTheCart($cartGroupIds, $destination);

        return response()->json([
            'customs_duty' => $quote === null ? null : $quote->toArray() + ['notice' => $notice === null ? null : translate($notice)],
            'order_tax' => $tax === null ? null : $tax->toArray() + [
                'rates_in_words' => $tax->ratesInWords(),
                'sold_from' => translate('sold_from') . ': ' . $tax->seller(),
                'standing' => $tax->standing(),
                'notice' => $tax->notice(),
            ],
        ], 200);
    }

    /** GET /api/v1/customer/order/fulfillments?order_id= — the shipments of one of the caller's own orders. */
    public function orderFulfillments(Request $request, CustomerFulfillmentPresenter $presenter): JsonResponse
    {
        $validator = Validator::make($request->all(), ['order_id' => 'required']);
        if ($validator->fails()) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)], 403);
        }

        // Same ownership rule as getOrderById: an authenticated customer's own orders, or the guest's. The signed-in half asks through
        // `ownedByCustomer`, which carries `is_guest = 0`, because a customer's own id can be the number of a guest's order. A guest id is a
        // number: MySQL compares a numeric column with the text "abc" as 0, which would match an order stored with customer_id 0.
        $guestId = $request['guest_id'];
        $order = !auth('api')->check() && !(is_scalar($guestId) && ctype_digit((string) $guestId) && (int) $guestId > 0)
            ? null
            : Order::where('id', $request['order_id'])
                ->where(function ($query) use ($request) {
                    auth('api')->check()
                        ? $query->ownedByCustomer(customerId: auth('api')->id())
                        : app(WhatAGuestReadsBack::class)->ordersOf(query: $query, guestId: $request['guest_id']);
                })
                ->first(['id']);

        if (!$order) {
            return response()->json(['errors' => [['code' => 'order', 'message' => translate('not_found')]]], 404);
        }

        return response()->json(['fulfillments' => $presenter->forOrder((int) $order->id)], 200);
    }
}
