<?php

namespace App\Services\Shipping;

use App\Models\Cart;
use App\Models\ShippingMethod;
use App\Services\Identity\PlainRowId;
use Illuminate\Database\Eloquent\Builder;

/**
 * The shipping method a cart group may be charged for, out of the id a device sent (H1-08, H1-14).
 *
 * The chosen method's cost is banked on the cart group's `cart_shippings` row and the order writes that stored figure
 * (`CartManager::get_shipping_cost`), so this id decides money. Every listing the platform offers a method from asks two things, and the two
 * shipping steps looked the id up with `ShippingMethod::find()` and asked neither:
 *
 * - OFFERED AT ALL: `status = 1` and this storefront's (`forStorefront()`). So a method an admin switched off could still be charged, another
 *   market's method could be charged at that market's price in that market's money -- the one thing `StorefrontShippingMethods` exists to
 *   prevent -- and an id no method has read a cost off nothing at all.
 * - WHOSE IT IS: `creator_type` and `creator_id`, decided by the `shipping_method` setting and the cart group's own seller, exactly as
 *   `CartManager::addToCartProcess` decides which list to put on a cart line and as `Helpers::getShippingMethods` is asked per cart item.
 *   Under `sellerwise_shipping` each shop's groups are charged that shop's methods, so one seller's cheap method could be charged to another
 *   seller's basket; under in-house shipping only the admin's methods are charged, and a seller's own method could be charged instead.
 *
 * A cart group HAS one seller -- that is what a cart group is -- so the question is asked of the group, not of the request. Under
 * `all_cart_group` each group is asked for itself and one refusal refuses the lot, because a single method id cannot be right for two shops.
 *
 * The shipping TYPE is deliberately NOT asked. The website shows the method select only where the type is `order_wise`, and the add-to-cart
 * list follows that for the admin's branch but not for a seller's, so the platform does not agree with itself about it. More to the point,
 * `CartManager::get_shipping_cost` ADDS a cart-shipping row to the per-line costs without asking the type, so an order-wise charge written
 * where the type is `product_wise` can only make a customer pay MORE than the step offered them. That is a wrong charge to fix, not a way to
 * underpay, and fixing it means deciding what the two disagreeing rules should say -- so it is left named here rather than changed quietly.
 */
final class ChosenShippingMethod
{
    /** The method with this id that the cart group may be charged, or null when the id names none it may. */
    public function offeredFor(mixed $cartGroupId, mixed $methodId): ?ShippingMethod
    {
        $id = PlainRowId::in($methodId);
        $offered = $id === null ? null : $this->listFor($cartGroupId);

        return $offered?->whereKey($id)->first();
    }

    /**
     * Every method this cart group may be charged, or null when there is no such group to charge.
     *
     * @return Builder<ShippingMethod>|null
     */
    public function listFor(mixed $cartGroupId): ?Builder
    {
        $group = Cart::query()->where('cart_group_id', $cartGroupId)->first();

        if ($group === null) {
            return null;
        }

        $sellerOwnsTheList = getWebConfig(name: 'shipping_method') === 'sellerwise_shipping' && $group->seller_is !== 'admin';
        $creator = $sellerOwnsTheList
            ? ['creator_id' => $group->seller_id, 'creator_type' => 'seller']
            : ['creator_type' => 'admin'];

        return ShippingMethod::query()->where('status', 1)->where($creator)->forStorefront();
    }
}
