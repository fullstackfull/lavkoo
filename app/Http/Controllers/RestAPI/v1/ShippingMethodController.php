<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartShipping;
use App\Models\ShippingAddress;
use App\Models\ShippingMethod;
use App\Models\ShippingType;
use App\Utils\CartManager;
use App\Services\Address\OrderAddressService;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Services\Shipping\ChosenShippingMethod;
use App\Services\Shipping\DestinationShippingCost;
use Illuminate\Support\Facades\Schema;
use App\Utils\Helpers;
use App\Utils\OrderManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ShippingMethodController extends Controller
{
    public function get_shipping_method_info($id)
    {
        try {
            $shipping = ShippingMethod::with('translations')->find($id)?->forItsReader();
            return response()->json($shipping, 200);
        } catch (\Exception $e) {
            return response()->json(['errors' => $e], 403);
        }
    }

    public function shipping_methods_by_seller(Request $request, $id, $seller_is)
    {
        $seller_is = $seller_is == 'admin' ? 'admin' : 'seller';
        return response()->json(Helpers::getShippingMethods($id, $seller_is), 200);
    }

    public function choose_for_order(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'cart_group_id' => 'required',
            'id' => 'required'
        ], [
            'id.required' => translate('shipping_id_is_required')
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        // Both ids a device sent are read once, before the loop below starts rewriting the request it reads.
        $chosenId = $request['id'];
        $destinationId = self::destinationOwnedByTheCaller($request)?->id;

        $groupIds = $request['cart_group_id'] == 'all_cart_group'
            ? CartManager::get_cart_group_ids(request: $request)
            : (CartManager::holdsCartGroup(cartGroupId: $request['cart_group_id'], request: $request) ? [$request['cart_group_id']] : null);

        if ($groupIds === null) {
            return response()->json(['errors' => [['code' => 'cart_group_id', 'message' => translate('Unauthorized')]]], 403);
        }

        // Every group is asked for itself and nothing is written until all of them have answered, so one refused group leaves the cart
        // exactly as it was rather than half re-rated.
        $methods = [];
        foreach ($groupIds as $groupId) {
            $method = app(ChosenShippingMethod::class)->offeredFor(cartGroupId: $groupId, methodId: $chosenId);

            if ($method === null) {
                return response()->json(['errors' => [['code' => 'id', 'message' => translate('shipping_method_is_unavailable')]]], 403);
            }

            $methods[] = ['group_id' => $groupId, 'method' => $method];
        }

        foreach ($methods as $chosen) {
            $request['cart_group_id'] = $chosen['group_id'];
            self::insert_into_cart_shipping($request, $chosen['method'], $destinationId);
        }

        return response()->json(translate('successfully_added'));
    }

    /**
     * The address this shipping step may rate against: the one the caller sent, if it is theirs, and otherwise none.
     *
     * The charge decided here is BANKED on the cart group's row and the order writes that stored figure without asking again
     * (`CartManager::get_shipping_cost`), so the address that rates the basket is the address the customer is charged for. The id arrives
     * from a device, so it is scoped the way the CART is scoped (`CartManager::get_cart_group_ids`): the token's customer, or the guest
     * identifier that was issued. `OrderAddressService::owned()` is the platform's reader for exactly this question one step later.
     *
     * An id that is not the caller's rates nothing, which leaves the chosen method's own cost standing -- the same answer as a checkout
     * that has not picked an address yet, and never a cheaper one than the destination would have given.
     */
    private static function destinationOwnedByTheCaller(Request $request): ?ShippingAddress
    {
        $caller = Helpers::getCustomerInformation($request);

        $address = app(OrderAddressService::class)->owned(
            addressId: $request['address_id'] ?? null,
            customerId: $caller === 'offline' ? null : $caller->id,
            isGuest: false,
            guestId: $caller === 'offline' ? (session('guest_id') ?? $request['guest_id'] ?? null) : null,
        );

        return $address !== null && app(WhatAGuestReadsBack::class)->mayUse($address) ? $address : null;
    }

    /**
     * @param ShippingMethod $method the method this cart group may be charged, as `ChosenShippingMethod::offeredFor()` resolved it
     * @param int|string|null $destinationId the address the caller owns, as `destinationOwnedByTheCaller()` resolved it
     */
    public static function insert_into_cart_shipping($request, ShippingMethod $method, int|string|null $destinationId): void
    {
        $shipping = CartShipping::where(['cart_group_id' => $request['cart_group_id']])->first();
        if (isset($shipping) == false) {
            $shipping = new CartShipping();
        }
        $shipping['cart_group_id'] = $request['cart_group_id'];
        $shipping['shipping_method_id'] = $method->id;
        // The same destination rate the website charges (H1-08). While no address of the caller's has been chosen the method's own cost
        // stands, exactly as it did before this existed.
        $quote = app(DestinationShippingCost::class)->quoteFor(
            cartGroupId: $request['cart_group_id'],
            methodCost: (float) $method->cost,
            addressId: $destinationId,
            methodId: $method->id,
        );
        $shipping['shipping_cost'] = $quote['cost'];
        if (Schema::hasColumn('cart_shippings', 'rate_source')) {
            $shipping['rate_source'] = $quote['source'];
        }
        $shipping->save();
    }

    public function chosen_shipping_methods(Request $request): JsonResponse
    {
        $groupIds = CartManager::get_cart_group_ids(request: $request);
        $cartShipping = CartShipping::whereIn('cart_group_id', $groupIds)->get();

        $cartShipping->map(function ($data) {
            $isCheckedItemExist = Cart::where(['cart_group_id' => $data['cart_group_id'], 'is_checked' => 1])->exists();
            $freeDeliveryStatus = OrderManager::getFreeDeliveryOrderAmountArray($data['cart_group_id'])['status'];
            $data['free_delivery_status'] = $freeDeliveryStatus;
            $data['is_check_item_exist'] = $isCheckedItemExist ? 1 : 0;
            return $data;
        });

        return response()->json($cartShipping, 200);
    }

    public function check_shipping_type(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'seller_is' => 'required',
            'seller_id' => 'required'
        ]);

        if ($validator->errors()->count() > 0) {
            return response()->json(['errors' => Helpers::validationErrorProcessor($validator)]);
        }

        if($request->seller_is == 'admin')
        {
            $admin_shipping = ShippingType::where('seller_id',0)->first();
            $shipping_type = isset($admin_shipping)==true?$admin_shipping->shipping_type:'order_wise';

        }
        else{
            $seller_shipping = ShippingType::where('seller_id',$request->seller_id)->first();
            $shipping_type = isset($seller_shipping)==true? $seller_shipping->shipping_type:'order_wise';

        }
        return response()->json(['shipping_type'=>$shipping_type], 200);
    }
}
