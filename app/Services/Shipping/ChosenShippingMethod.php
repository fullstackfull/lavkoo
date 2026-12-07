<?php

namespace App\Services\Shipping;

use App\Models\ShippingMethod;
use App\Services\Identity\PlainRowId;

/**
 * The shipping method a checkout may be charged for, out of the id a device sent (H1-08, H1-14).
 *
 * The chosen method's cost is banked on the cart group's `cart_shippings` row and the order writes that stored figure
 * (`CartManager::get_shipping_cost`), so this id decides money. Every listing the platform offers a method from is `status = 1` and this
 * storefront's -- `Helpers::getShippingMethods`, the list `CartManager` puts on a cart line when a product is added, the range
 * `ProductManager` shows on a product page -- and the two shipping steps looked the id up with `ShippingMethod::find()` instead. So a
 * method an admin switched off could still be charged, another market's method could be charged at that market's price in that market's
 * money, which is the one thing `StorefrontShippingMethods` exists to prevent, and an id no method has read a cost off nothing at all.
 *
 * WHOSE method it is -- the admin's or the selling seller's, which the `shipping_method` setting and each seller's `ShippingType` decide
 * together -- is a question of the same kind and is not answered here yet: it is the creator clause of those same listings.
 */
final class ChosenShippingMethod
{
    /** The method with this id that a checkout may charge, or null when the id names none it may. */
    public function offered(mixed $methodId): ?ShippingMethod
    {
        $id = PlainRowId::in($methodId);

        return $id === null ? null : ShippingMethod::query()->where('status', 1)->forStorefront()->whereKey($id)->first();
    }
}
