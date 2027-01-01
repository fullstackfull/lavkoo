<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\ShippingAddress;
use App\Services\Fulfillment\Providers\Oto\OtoCheckout;
use App\Utils\CartManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** How the customer would like each part of the basket to be brought. The payment page asks for it after it is open, so a carrier that is slow holds nobody up. */
class WayOfDeliveryController extends Controller
{
    public function __construct(private readonly OtoCheckout $checkout)
    {
    }

    public function index(): Response
    {
        $address = $this->address();
        $parts = $address === null ? collect() : collect(CartManager::get_cart_group_ids(type: 'checked'))
            ->mapWithKeys(fn (mixed $group): array => [(string) $group => $this->checkout->offersFor(cartGroupId: (string) $group, address: $address)])->filter();

        return response($parts->isEmpty() ? '' : view('web-views.partials._way-of-delivery', [
            'parts' => $parts,
            'shops' => $parts->count() > 1 ? Cart::query()->whereIn('cart_group_id', $parts->keys())->pluck('shop_info', 'cart_group_id') : collect(),
        ])->render())->header('Cache-Control', 'no-store, private');
    }

    public function choose(Request $request): Response
    {
        $asked = $request->validate(['part' => ['required', 'string', 'max:191'], 'way' => ['required', 'integer', 'min:0'], 'time' => ['nullable', 'string', 'max:60']]);
        $address = $this->address();
        abort_if($address === null || !CartManager::holdsCartGroup(cartGroupId: $asked['part']), 404);

        if ((int) $asked['way'] === 0) {
            $this->checkout->leaveToTheShop(cartGroupId: $asked['part']);

            return response('');
        }
        $isTaken = $this->checkout->choose(cartGroupId: $asked['part'], address: $address, optionId: (int) $asked['way'], slotKey: $asked['time'] ?? null);

        return response('', $isTaken ? 200 : 409);
    }

    private function address(): ?ShippingAddress
    {
        return session('address_id') ? ShippingAddress::find(session('address_id')) : null;
    }
}
