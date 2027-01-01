<?php

namespace App\Http\Controllers\RestAPI\v1;

use App\Http\Controllers\Controller;
use App\Models\ShippingAddress;
use App\Services\Address\OrderAddressService;
use App\Services\Fulfillment\Providers\Oto\OtoCheckout;
use App\Services\Identity\WhatAGuestReadsBack;
use App\Utils\CartManager;
use App\Utils\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The same choice as on the website, as an answer. An app that does not know it goes on as before, and the shop chooses. */
class WayOfDeliveryController extends Controller
{
    public function __construct(private readonly OtoCheckout $checkout)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['address_id' => ['required', 'integer']]);
        $address = $this->addressOf($request);
        $parts = [];
        foreach ($address === null ? [] : CartManager::get_cart_group_ids(request: $request, type: 'checked') as $group) {
            $offers = $this->checkout->offersFor(cartGroupId: (string) $group, address: $address);
            if ($offers !== null) {
                $parts[] = ['cart_group_id' => (string) $group] + $offers->toArray();
            }
        }

        return response()->json(['parts' => $parts]);
    }

    public function choose(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'cart_group_id' => ['required', 'string', 'max:191'], 'address_id' => ['required', 'integer'], 'way_id' => ['required', 'integer', 'min:0'], 'time' => ['nullable', 'string', 'max:60'],
        ]);
        $address = $this->addressOf($request);
        if ($address === null || !CartManager::holdsCartGroup(cartGroupId: $asked['cart_group_id'], request: $request)) {
            return response()->json(['errors' => [['code' => 'cart_group_id', 'message' => translate('Unauthorized')]]], 403);
        }
        if ((int) $asked['way_id'] === 0) {
            $this->checkout->leaveToTheShop(cartGroupId: $asked['cart_group_id']);
        } elseif (!$this->checkout->choose(cartGroupId: $asked['cart_group_id'], address: $address, optionId: (int) $asked['way_id'], slotKey: $asked['time'] ?? null)) {
            return response()->json(['errors' => [['code' => 'way_id', 'message' => translate('this_way_of_delivery_is_not_offered_any_more')]]], 409);
        }

        return response()->json(['message' => translate('successfully_added')]);
    }

    private function addressOf(Request $request): ?ShippingAddress
    {
        $caller = Helpers::getCustomerInformation($request);
        $address = app(OrderAddressService::class)->owned(
            addressId: $request['address_id'],
            customerId: $caller === 'offline' ? null : $caller->id,
            isGuest: false,
            guestId: $caller === 'offline' ? (session('guest_id') ?? $request['guest_id'] ?? null) : null,
        );

        return $address !== null && app(WhatAGuestReadsBack::class)->mayUse($address) ? $address : null;
    }
}
