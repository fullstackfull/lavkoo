<?php

namespace App\Services\Shipping;

use App\Enums\Address\AddressAbility;
use App\Models\CartShipping;
use App\Models\ShippingMethod;
use App\Services\Geography\Address\AddressAbilities;
use Illuminate\Support\Facades\Schema;

/**
 * The price of the shipping a customer chose, worked out again for the address they chose after it. The method stays; what it costs there is asked of
 * {@see DestinationShippingCost}, which both the website and the app were quoted by. It works with the shops that deliver outside their markets.
 */
class ShippingOfAChangedAddress
{
    private const SMALLEST_DIFFERENCE = 0.0005;

    public function __construct(private readonly DestinationShippingCost $costs)
    {
    }

    /**
     * @param list<int|string> $cartGroupIds
     * @return bool whether a price is another one now, so that nobody pays one they were not shown
     */
    public function workOutAgain(array $cartGroupIds, int|string|null $addressId): bool
    {
        if ((int) $addressId < 1 || $cartGroupIds === [] || !AddressAbilities::isOn(AddressAbility::DeliveryOutsideMarkets)) {
            return false;
        }

        $chosen = CartShipping::query()->whereIn('cart_group_id', $cartGroupIds)->get();
        $methods = ShippingMethod::query()->whereKey($chosen->map(static fn (CartShipping $shipping): ?int => $shipping->shipping_method_id)->filter())->get()->keyBy('id');
        $keepsTheSource = Schema::hasColumn('cart_shippings', 'rate_source');

        $hasChanged = false;
        foreach ($chosen as $shipping) {
            $method = $methods->get($shipping->shipping_method_id);
            if ($method === null) {
                continue;
            }
            $quote = $this->costs->quoteFor(cartGroupId: $shipping->cart_group_id, methodCost: (float) $method->cost, addressId: $addressId, methodId: $method->id);
            if (abs($quote['cost'] - (float) $shipping->shipping_cost) < self::SMALLEST_DIFFERENCE) {
                continue;
            }
            $shipping->shipping_cost = $quote['cost'];
            if ($keepsTheSource) {
                $shipping->rate_source = $quote['source'];
            }
            $shipping->save();
            $hasChanged = true;
        }

        return $hasChanged;
    }
}
