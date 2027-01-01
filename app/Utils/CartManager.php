<?php

namespace App\Utils;

use App\Services\Fulfillment\Stock\StopsTheSale;
use App\Services\Checkout\WholeCoins;
use App\Services\Advertising\AdEvents;
use App\Services\Analytics\Analytics;
use App\Services\Analytics\WayToTheBasket;
use App\Services\Checkout\BundleDiscount;
use App\Services\Identity\GuestIdentifier;
use App\Services\Shipping\ChosenShippingMethod;
use App\Services\Shipping\DestinationShippingCost;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Tax\IncludedTax;
use App\Models\DigitalProductVariation;
use App\Models\ShippingMethod;
use App\Models\Cart;
use App\Models\CartShipping;
use App\Models\CategoryShippingCost;
use App\Models\Color;
use App\Models\Product;
use App\Models\Scopes\StorefrontCartScope;
use App\Models\ShippingType;
use App\Models\Shop;
use App\Services\Checkout\UnitsHeldWhilePaying;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\TaxModule\app\Traits\VatTaxManagement;

class CartManager
{
    use VatTaxManagement;

    public static function cartListSessionToDatabase($request = null): void
    {
        $user = Helpers::getCustomerInformation($request);
        if (session()->has('guest_id') || (!is_null($request) && !is_null($request->guest_id)) ) {
            self::moveGuestCartToCustomer(guestId: session('guest_id') ?? $request->guest_id, customerId: $user['id']);
        }
    }

    /**
     * Moves the rows of a guest's cart into the cart of a customer. Guests and customers count their ids separately, so a number alone names
     * no owner: the customer's own rows are the ones that are not a guest's. It runs in every storefront, so the rows of each country join
     * the cart of that country and none stays behind because the login was served from another one.
     *
     * The id has to be the caller's own (A2-07). `APIGuestMiddleware` asks `GuestIdentifier` that question of `guest_id` in front of
     * every guest route, but NEITHER caller of this method is covered by it: `RestAPI\v1\CartController::getMergeGuestCart()` reads
     * `cart_guest_id`, a different parameter the gate does not look at, and `RestAPI\v1\auth\SocialAuthController::social_login()` hands
     * over `$request->guest_id` on a route of the auth group, which the gate does not sit in front of. So a value of another shape reached a
     * `bigInteger` column: a strict server refuses it (MySQL 1366, a 500 to the caller) and a lenient one SILENTLY READS IT AS 0, the cart of
     * guest 0. The question belongs here, where every caller passes, rather than at each door.
     */
    public static function moveGuestCartToCustomer(int|string $guestId, int|string $customerId): void
    {
        if (!app(GuestIdentifier::class)->belongsToTheCaller($guestId)) {
            return;
        }

        StorefrontCatalog::inEveryStorefront(function () use ($guestId, $customerId) {
            foreach (Cart::where(['is_guest' => 1, 'customer_id' => $guestId])->get() as $cart) {
                $databaseCart = Cart::where([
                    'customer_id' => $customerId,
                    'is_guest' => 0,
                    'seller_id' => $cart['seller_id'],
                    'seller_is' => $cart['seller_is']
                ])->first();

                Cart::where([
                    'customer_id' => $customerId,
                    'is_guest' => 0,
                    'product_id' => $cart['product_id'],
                    'variant' => $cart['variant'],
                    'seller_id' => $cart['seller_id'],
                    'seller_is' => $cart['seller_is']
                ])->delete();

                $cart->cart_group_id = isset($databaseCart) ? $databaseCart['cart_group_id'] : str_replace('guest', $customerId, $cart['cart_group_id']);
                $cart->customer_id = $customerId;
                $cart->is_guest = 0;
                $cart->save();
            }
        });
    }

    public static function getCartListQuery($groupId = null, $type = null): Collection|array
    {
        ProductManager::updateProductPriceInCartList(request: request());
        self::updateOrderSummaryShippingCost($groupId, $type);

        $cartItems = Cart::with(['product' => function ($query) {
                return $query->active()->with(['category' => function ($query) {
                    return $query->with(['taxVats' => function ($query) {
                        return $query->with(['tax'])->wherehas('tax', function ($query) {
                            return $query->where('is_active', 1);
                        });
                    }]);
                }, 'clearanceSale' => function ($query) {
                    return $query->active();
                }, 'taxVats' => function ($query) {
                    return $query->with(['tax'])->wherehas('tax', function ($query) {
                        return $query->where('is_active', 1);
                    });
                }]);
            }])
            ->whereHas('product', function ($query) {
                return $query->active();
            })
            ->when($groupId == null, function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids());
            })
            ->when($groupId, function ($query) use ($groupId) {
                return $query->where('cart_group_id', $groupId);
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })
            ->get();

        foreach ($cartItems as $item) {
            $item->discount = self::discountOfTheProduct(line: $item);
        }

        return app(BundleDiscount::class)->addTo(lines: $cartItems);
    }

    public static function getCartListQueryAPI($request = null, $groupId = null, $type = null): Collection|array
    {
        ProductManager::updateProductPriceInCartList(request: $request ?? request());

        $cartItems = Cart::with(['product' => function ($query) {
                return $query->active()->with(['clearanceSale' => function ($query) {
                    return $query->active();
                }]);
            }])
            ->whereHas('product', function ($query) {
                return $query->active();
            })
            ->when($groupId == null, function ($query) use ($request) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids($request ?? request()));
            })
            ->when($groupId, function ($query) use ($groupId) {
                return $query->where('cart_group_id', $groupId);
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })->get();

            foreach ($cartItems as $item) {
                $item->discount = self::discountOfTheProduct(line: $item);
            }
        return app(BundleDiscount::class)->addTo(lines: $cartItems);
    }

    public static function getCartListGroupQuery($groupId = null, $type = null): Collection|array
    {
        $cartItems =  Cart::with(['product' => function ($query) {
            return $query->active()->with(['clearanceSale' => function ($query) {
                    return $query->active();
                }]);
            }])
            ->whereHas('product', function ($query) {
                return $query->active();
            })
            ->when($groupId == null, function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids());
            })
            ->when($groupId, function ($query) use ($groupId) {
                return $query->where('cart_group_id', $groupId);
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })
            ->get();

        foreach ($cartItems as $item) {
            $item->discount = self::discountOfTheProduct(line: $item);
        }
        return app(BundleDiscount::class)->addTo(lines: $cartItems)->groupBy('cart_group_id');
    }

    public static function get_cart_group_ids($request = null, $type = null)
    {
        $user = Helpers::getCustomerInformation(!is_null($request) ? $request : request());

        return Cart::whereHas('product', function ($query) {
                return $query->active();
            })->when($user == 'offline', function ($query) use ($request) {
                return $query->where(['customer_id' => session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller(request('guest_id')), 'is_guest' => 1]);
            })->when($user != 'offline', function ($query) use ($user) {
                return $query->where(['customer_id' => $user['id'], 'is_guest' => '0']);
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })
            ->groupBy('cart_group_id')
            ->pluck('cart_group_id')
            ->toArray();
    }

    /**
     * Which rule produced the shipping charge this cart group was quoted (H1-08).
     *
     * The charge alone cannot be explained afterwards, because three different things can produce it and they all land in the same column:
     *
     *   `zone:{id}`      a destination zone's rate decided it
     *   `method:{id}`    the shipping method the customer chose decided it
     *   `product_wise`   the lines decided it, each product carrying its own cost
     *   `category_wise`  the same, by category
     *
     * The first two are recorded on the cart when the method is chosen. The last two are not recorded there at all and cannot be: a shop
     * that charges per product or per category keeps NO cart-shipping row, because the cost lives on each line -- the same code that
     * computes those line costs deletes the group's row and writes the type onto the lines, which is what this reads.
     *
     * Null for a group quoted before any of this existed, and null on a shop whose column has not been created.
     */
    public static function getShippingRateSource(string|int|null $groupId): ?string
    {
        if ($groupId === null) {
            return null;
        }

        if (Schema::hasTable('cart_shippings') && Schema::hasColumn('cart_shippings', 'rate_source')) {
            $source = DB::table('cart_shippings')->where('cart_group_id', $groupId)->value('rate_source');

            if (is_string($source) && $source !== '') {
                return $source;
            }
        }

        if (!Schema::hasTable('carts') || !Schema::hasColumn('carts', 'shipping_type')) {
            return null;
        }

        $type = (string) DB::table('carts')->where('cart_group_id', $groupId)->value('shipping_type');

        return in_array($type, ['product_wise', 'category_wise'], true) ? $type : null;
    }

    public static function get_shipping_cost($groupId = null, $type = null)
    {
        self::updateOrderSummaryShippingCost($groupId, $type);
        $cartShippingCost = Cart::where(['product_type' => 'physical'])
            ->whereHas('product', function ($query) {
                return $query->active();
            })->when(($groupId == null && $type != 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids());
            })
            ->when(($groupId == null && $type == 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids(type: 'checked'));
            })
            ->when($groupId != null, function ($query) use ($groupId) {
                return $query->where(['cart_group_id' => $groupId]);
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })->sum('shipping_cost');

        $orderWiseShippingCostData = CartShipping::whereHas('cart', function ($query) use ($type) {
                return $query->where(['product_type' => 'physical'])->whereHas('product', function ($query) {
                    return $query->active();
                })->when($type == 'checked', function ($query) {
                    return $query->where(['is_checked' => 1]);
                });
            })->when(($groupId == null && $type != 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids());
            })
            ->when(($groupId == null && $type == 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids(type: 'checked'));
            })
            ->when(($groupId != null), function ($query) use ($groupId) {
                return $query->where('cart_group_id', $groupId);
            });

        if ($groupId == null) {
            $orderWiseShippingCost = $orderWiseShippingCostData->sum('shipping_cost');
        } else {
            $data = $orderWiseShippingCostData->first();
            $orderWiseShippingCost = isset($data) ? $data->shipping_cost : 0;
        }
        return ($orderWiseShippingCost + $cartShippingCost);
    }

    public static function updateOrderSummaryShippingCost($groupId = null, $type = null): void
    {
        $user = Helpers::getCustomerInformation(request());

        $cartItems = Cart::where(['product_type' => 'physical'])
            ->with(['product'])
            ->whereHas('product', function ($query) {
                return $query->active();
            })->when(($groupId == null && $type != 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids());
            })
            ->when(($groupId == null && $type == 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids(type: 'checked'));
            })
            ->when($groupId != null, function ($query) use ($groupId) {
                return $query->where(['cart_group_id' => $groupId]);
            })
            ->when($user == 'offline', function ($query) {
                // The session first, as `get_cart_group_ids()` two methods above asks it, and for the two reasons that expression
                // exists. The website sends no `guest_id`: a visitor's id is in their session, so asking the request alone made this
                // method select `customer_id = null` for every signed-out visitor and write nothing -- the per-product shipping cost of
                // a guest's lines was never refreshed, while a signed-in customer's was. And this method WRITES (updateProductShippingCost
                // updates `carts.shipping_cost` and `shipping_type` and deletes the group's `cart_shippings` row), so with a group named --
                // `Helpers::sales_commission_before_order()` and `cart_grand_total(groupId:)` pass one straight through -- the owner filter
                // was the only thing between the write and the rows of whichever guest the caller named.
                return $query->where(['customer_id' => session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller(request('guest_id')), 'is_guest' => 1]);
            })
            ->when($user != 'offline', function ($query) use ($user) {
                return $query->where(['customer_id' => $user['id'], 'is_guest' => '0']);
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })->get();

        self::updateProductShippingCost($cartItems);
    }

    public static function updateProductShippingCost($cartList): void
    {
        $shippingMethod = getWebConfig(name: 'shipping_method');
        $adminShipping = ShippingType::where('seller_id', 0)->first();
        $cartListGroup = $cartList?->groupBy('cart_group_id');

        foreach($cartListGroup as $cartGroupItems) {
            // Deliberately not 'order_wise'. A shop whose `shipping_method` setting is missing, or holds any other value, falls through
            // both branches and is then treated as NOT order-wise: its cart-shipping row is dropped and each line is given the product's
            // or the category's own shipping cost, which is a real and working path -- `products.shipping_cost` is what such a shop
            // charges. Defaulting this to 'order_wise' makes the charge ZERO for those shops instead, because nothing has written a
            // cart-shipping row; 39 tests across the address and storefront groups say so. The order's `shipping_type` column is resolved
            // separately and records 'order_wise' in that state, so the two disagree about the LABEL -- but the money comes from the lines,
            // and it is right.
            $shippingType = '';
            if ($shippingMethod == 'inhouse_shipping') {
                $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
            } else if ($shippingMethod == 'sellerwise_shipping') {
                if ($cartGroupItems?->first()?->seller_is == 'admin') {
                    $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
                } else {
                    $sellerShipping = ShippingType::where('seller_id', $cartGroupItems?->first()?->seller_id)->first();
                    $shippingType = isset($sellerShipping) ? $sellerShipping->shipping_type : 'order_wise';
                }
            }

            foreach($cartGroupItems as $cartItem) {
                if ($shippingType != 'order_wise') {
                    CartShipping::where('cart_group_id', $cartItem?->cart_group_id)->delete();

                    if ($cartItem?->product) {
                        Cart::where(['id' =>  $cartItem->id])->update([
                            'shipping_cost' => $cartItem['product_type'] == 'physical' ? CartManager::get_shipping_cost_for_product_category_wise($cartItem->product, $cartItem['quantity']) : 0,
                            'shipping_type' => $shippingType,
                        ]);
                    }
                }

                if ($shippingType == 'order_wise') {
                    Cart::where(['id' =>  $cartItem->id])->update(['shipping_cost' => 0, 'shipping_type' => $shippingType]);
                }
            }
        }
    }

    /** What comes off one unit now: the product's own discount worked out again, never the one the row was saved with, and the unit's share of what a set takes off. */
    public static function discountOfAUnit(Cart $line): float
    {
        $ofTheProduct = self::discountOfTheProduct(line: $line);

        return $line->bundleDiscount > 0 ? $ofTheProduct + $line->bundleDiscount / $line->quantity : $ofTheProduct;
    }

    /** What comes off one unit without any set: the discount of the product, or the price of the group the customer buys in, whichever is lower to pay. */
    public static function discountOfTheProduct(Cart $line): float
    {
        return (float) getProductPriceByType(
            product: $line->product, type: 'discounted_amount', result: 'value', price: $line->price, variant: $line->variant, quantity: (int) $line->quantity,
        );
    }

    /** What a line comes to, with what is taken off it counted in whole coins. */
    public static function costOfALine(Cart $line): float
    {
        return $line->price * $line->quantity - WholeCoins::of(amount: self::discountOfAUnit(line: $line) * $line->quantity);
    }

    public static function getCartListTotalAppliedDiscount($cart): float|int
    {
        $total = 0;
        if (!empty($cart)) {
            foreach ($cart as $item) {
                $productSubtotal = self::costOfALine(line: $item);
                $total += $productSubtotal;
            }
        }
        return $total;
    }

    public static function cart_grand_total($cartGroupId = null, $type = null)
    {
        if ($type == 'checked') {
            $cart = CartManager::getCartListQuery(groupId: $cartGroupId, type: 'checked');
            $shippingCost = CartManager::get_shipping_cost(groupId: $cartGroupId, type: 'checked');
        } else {
            $cart = CartManager::getCartListQuery(groupId: $cartGroupId);
            $shippingCost = CartManager::get_shipping_cost(groupId: $cartGroupId);
        }
        $total = 0;
        if (!empty($cart)) {
            foreach ($cart as $item) {
                $productSubtotal = self::costOfALine(line: $item);
                $total += $productSubtotal;
            }
            $total += $shippingCost;
        }
        return $total;
    }

    public static function getOnlyCartProductPriceGrandTotal($cartGroupId = null, $type = null): float|int
    {
        if ($type == 'checked') {
            $cart = CartManager::getCartListQuery(groupId: $cartGroupId, type: 'checked');
        } else {
            $cart = CartManager::getCartListQuery(groupId: $cartGroupId);
        }
        $total = 0;
        if (!empty($cart)) {
            foreach ($cart as $item) {
                $productSubtotal = self::costOfALine(line: $item);
                $total += $productSubtotal;
            }
        }
        return $total;
    }

    public static function getCartGrandTotalWithoutShippingCharge($cartGroupId = null, $type = null): float|int
    {
        if ($type) {
            $cart = CartManager::getCartListQuery(groupId: $cartGroupId, type: 'checked');
        } else {
            $cart = CartManager::getCartListQuery(groupId: $cartGroupId);
        }
        $total = 0;
        if (!empty($cart)) {
            foreach ($cart as $item) {
                $productSubtotal = ($item['price'] * $item['quantity']) - $item['discount'] * $item['quantity'];
                $total += $productSubtotal;
            }
        }
        return $total;
    }

    public static function cartCleanByCartGroupIds($cartGroupIDs): void
    {
        // Attribute the recovery before the rows go: this is the exact moment a reminded cart turns
        // into an order, and once the cart rows are deleted the link cannot be made again.
        self::markAbandonedCartsRecovered($cartGroupIDs);

        CartShipping::whereIn('cart_group_id', $cartGroupIDs)->whereNotIn('cart_group_id', self::cartGroupsSharedWithOtherStorefronts($cartGroupIDs))->delete();
        Cart::whereIn('cart_group_id', $cartGroupIDs)->where(['is_checked' => 1])->delete();

        session()->forget('coupon_code');
        session()->forget('coupon_type');
        session()->forget('coupon_bearer');
        session()->forget('coupon_discount');
        session()->forget('payment_method');
        session()->forget('shipping_method_id');
        session()->forget('billing_address_id');
        session()->forget('order_id');
        session()->forget('cart_group_id');
        session()->forget('order_note');
    }

    /**
     * A legacy cart group can hold the rows of two countries. The checkout of one storefront leaves the rows of the other, so the group keeps
     * the shipping choice they were given.
     *
     * @return list<string>
     */
    private static function cartGroupsSharedWithOtherStorefronts(array $cartGroupIDs): array
    {
        if (StorefrontCatalog::storefront() === null) {
            return [];
        }

        return Cart::withoutGlobalScope(StorefrontCartScope::class)
            ->whereIn('cart_group_id', $cartGroupIDs)
            ->whereNotIn('id', Cart::whereIn('cart_group_id', $cartGroupIDs)->select('id'))
            ->distinct()
            ->pluck('cart_group_id')
            ->all();
    }

    /** Whether the caller's own cart, in the storefront of the request, holds this cart group: a group id in a request names no owner. */
    public static function holdsCartGroup(mixed $cartGroupId, $request = null): bool
    {
        return in_array((string) $cartGroupId, array_map('strval', self::get_cart_group_ids(request: $request)), true);
    }

    /**
     * Record that a reminded cart converted (Phase 2.4).
     *
     * Wrapped whole: abandoned-cart reporting must never be able to fail an order. If the table is
     * absent because the migration has not run yet, or anything else goes wrong, the order still
     * completes — the worst outcome is a recovery that goes unreported.
     */
    private static function markAbandonedCartsRecovered($cartGroupIDs): void
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('abandoned_cart_reminders')) {
                return;
            }

            \App\Models\AbandonedCartReminder::whereIn('cart_group_id', (array) $cartGroupIDs)
                ->whereNull('recovered_at')
                ->update([
                    'recovered_at' => now(),
                    'recovered_order_id' => session('order_id'),
                    'updated_at' => now(),
                ]);
        } catch (\Throwable) {
            // Reporting is not worth an order.
        }
    }


    public static function addToCartPhysicalProduct($request, $product, $shippingType, $sellerShippingList): array
    {
        $price = 0;
        $string = '';
        $variations = [];

        $user = Helpers::getCustomerInformation($request);
        $guestId = session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller($request->guest_id);

        if (($product['product_type'] == 'physical') && ($product['current_stock'] < $request['quantity'])) {
            return ['status' => 0, 'message' => translate('Out_Of_Stock')];
        }

        if ($product['minimum_order_qty'] > $request['quantity']) {
            return ['status' => 0, 'message' => translate('Minimum_Order_Quantity').' '. $product['minimum_order_qty']];
        }

        if ($user == 'offline') {
            $customerId = $guestId;
            $isGuest = 1;
        } else {
            $customerId = $user['id'];
            $isGuest = 0;
        }

        if ($request->has('color')) {
            $string .= Color::where(['code' => $request['color']])->first()->name;
            $variations['color'] = $string;
        }

        $choices = [];
        foreach (json_decode($product->choice_options) as $choice) {
            $choices[$choice->name] = $request[$choice->name];
            $variations[$choice->title] = $request[$choice->name];
            if ($string != null) {
                $string .= '-' . str_replace(' ', '', $request[$choice->name]);
            } else {
                $string .= str_replace(' ', '', $request[$choice->name]);
            }
        }

        if (!($request['buy_now'])) {
            if ($request['shipping_method_exist'] && $request->has('product_variation_code') && $request['product_variation_code']) {
                $string = str_replace(' ', '', $request['product_variation_code']);
            }
        }

        $cartArray = [
            'color' => $request['color'] ?? null,
            'product_id' => $product['id'],
            'product_type' => $product['product_type'],
            'choices' => json_encode($choices),
            'variations' => json_encode($variations),
            'variant' => $string,
        ];

        if ($string != null) {
            // A variant string that matches no variation used to fall through with
            // $price unset and no stock check at all - a stale or crafted variant
            // could 500 or insert a zero-price cart row. Unmatched now refuses.
            $price = null;
            foreach (json_decode($product->variation) ?? [] as $productVariation) {
                if ($productVariation->type == $string) {
                    if ($productVariation->qty < $request['quantity']) {
                        return ['status' => 0, 'message' => translate('Out_Of_Stock')];
                    }
                    $price = $productVariation->price;
                    break;
                }
            }
            if ($price === null) {
                return ['status' => 0, 'message' => translate('please_select_valid_product_options')];
            }
        } else {
            $price = $product->unit_price;
        }


        $getProductDiscount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price, variant: $string, quantity: (int) $request['quantity']);

        $cartArray += [
            'customer_id' => ($user == 'offline' ? $guestId : $user['id']),
            'product_id' => $request['id'],
            'product_type' => $product['product_type'],
            'quantity' => $request['quantity'],
            'price' => $price,
            'discount' => $getProductDiscount,
            'is_checked' => 1,
            'slug' => $product['slug'],
            'name' => $product['name'],
            'thumbnail' => $product['thumbnail'],
            'seller_id' => ($product->added_by == 'admin') ? 1 : $product->user_id,
            'seller_is' => $product['added_by'],
            'created_at' => now(),
            'updated_at' => now(),
            'shop_info' => $product->added_by == 'admin' ? getInHouseShopConfig(key: 'name') : Shop::where(['seller_id' => $product->user_id])->first()->name,
            'shipping_cost' => $product->product_type == 'physical' ? CartManager::get_shipping_cost_for_product_category_wise($product, $request['quantity']) : 0,
            'shipping_type' => $shippingType,
            'is_guest' => ($user == 'offline' ? 1 : 0),
        ];

        $cartCheck = Cart::where(['customer_id' => $customerId, 'is_guest' => $isGuest, 'seller_id' => ($product->added_by == 'admin') ? 1 : $product->user_id, 'seller_is' => $product->added_by])->first();
        if ($cartCheck) {
            $cartArray['cart_group_id'] = $cartCheck['cart_group_id'];
        } else {
            $cartArray['cart_group_id'] = ($user == 'offline' ? 'guest' : $user['id']) . '-' . Str::random(5) . '-' . time();
        }

        $cartArray += app(WayToTheBasket::class)->ofProduct(request: request(), productId: (int) $product['id'], slug: $product['slug']);
        $cart = Cart::where(['product_id' => $request['id'], 'customer_id' => $customerId, 'is_guest' => $isGuest, 'variant' => $string])->first();
        if ($cart) {
            $cartArray['cart_group_id'] = $cart['cart_group_id'];
            Cart::where(['id' => $cart['id']])->update($cartArray);
        } else {
            $cartID = Cart::insertGetId($cartArray);
            $cart = Cart::where(['id' => $cartID])->first();
        }

        // Analytics. Recorded here rather than in the controllers because the storefront, both API
        // versions and the two POS screens all add to the cart through this one function — an event
        // added to a controller would be missing from the other four callers the day it shipped.
        // Cart rows are written with insertGetId, which is a query-builder call and fires no model
        // event, so the hook has to be explicit.
        try {
            app(Analytics::class)->cartAdded(
                productId: (int) $cartArray['product_id'],
                quantity: (int) ($cartArray['quantity'] ?? 1),
                value: (float) ($cartArray['price'] ?? 0) * (int) ($cartArray['quantity'] ?? 1),
                vendorId: ($cartArray['seller_is'] ?? null) === 'seller' ? (int) $cartArray['seller_id'] : null,
                from: WayToTheBasket::parts($cartArray[WayToTheBasket::COLUMN] ?? null) ?? [],
            );
            app(AdEvents::class)->putInTheBasket(row: $cartArray);
        } catch (\Throwable) {
            // Recording an event is never allowed to be the reason an item does not reach a cart.
            // The recorder already swallows its own failures; this covers the container itself,
            // which on a partial deployment can be asked for a class that is not there yet.
        }

        if ($request['buy_now'] == 1) {
            $productTotalPrice = ($price * $request['quantity']) - ($getProductDiscount * $request['quantity']);
            $verifyStatus = OrderManager::checkSingleProductMinimumOrderAmountVerify(request: $request, product: $product, totalAmount: $productTotalPrice);
            if ($verifyStatus['status'] == 0) {
                return ['status' => 0, 'message' => $verifyStatus['message']];
            }

            Cart::where(['customer_id' => ($user == 'offline' ? $guestId : $user['id']), 'is_guest' => ($user == 'offline' ? 1 : 0)])
                ->update(['is_checked' => 0]);

            Cart::where(['id' => $cart['id']])->update(['is_checked' => 1]);

            if ($product['product_type'] == 'digital') {
                return [
                    'status' => 1,
                    'redirect_to' => 'checkout',
                    'cart' => $cart,
                    'message' => translate('successfully_added') . '!',
                ];
            }

            if ($product['product_type'] == 'physical' && $shippingType == 'order_wise') {
                if ($request['shipping_method_exist'] && $request['shipping_method_id'] && count($sellerShippingList) > 0) {
                    $cart->update(['is_checked' => 1]);
                    $cartGroupIds = Cart::where(['customer_id' => ($user == 'offline' ? $guestId : $user['id']), 'is_guest' => ($user == 'offline' ? 1 : 0)])
                        ->pluck('cart_group_id');
                    if (count($cartGroupIds) > 0) {
                        CartShipping::whereIn('cart_group_id', $cartGroupIds)->delete();
                    }

                    $shipping = CartShipping::where(['cart_group_id' => $cart['cart_group_id']])->first();
                    if (!isset($shipping)) {
                        $shipping = new CartShipping();
                    }
                    // The third write of a cart-shipping row, and the same question the two shipping steps ask: whether the id the
                    // device sent names a method THIS cart group may be charged (H1-14). `$sellerShippingList` above is that list, and
                    // this used to look the id up with `ShippingMethod::find()` beside it.
                    $chosenMethod = app(ChosenShippingMethod::class)->offeredFor(
                        cartGroupId: $cart['cart_group_id'],
                        methodId: $request['shipping_method_id'],
                    );
                    if (!$chosenMethod) {
                        return ['status' => 0, 'message' => translate('Selected_shipping_method_not_found')];
                    }
                    // And the same destination rate, so a charge banked here and one banked at the shipping step are one rule. No address
                    // has been chosen at this point in most baskets, and the quote then falls back to the method's own cost, as before.
                    $quote = app(DestinationShippingCost::class)->quoteFor(
                        cartGroupId: $cart['cart_group_id'],
                        methodCost: (float) $chosenMethod->cost,
                        addressId: session('address_id'),
                        methodId: $chosenMethod->id,
                    );
                    $shipping['cart_group_id'] = $cart['cart_group_id'];
                    $shipping['shipping_method_id'] = $chosenMethod->id;
                    $shipping['shipping_cost'] = $quote['cost'];
                    if (Schema::hasColumn('cart_shippings', 'rate_source')) {
                        $shipping['rate_source'] = $quote['source'];
                    }
                    $shipping->save();

                    $cart['free_delivery_order_amount'] = OrderManager::getFreeDeliveryOrderAmountArray($cart['cart_group_id']);

                    return [
                        'status' => 1,
                        'redirect_to' => 'checkout',
                        'cart' => $cart,
                        'cart_shipping_cost' => $quote['cost'],
                        'message' => translate('successfully_added') . '!',
                    ];
                }
                return [
                    'status' => $sellerShippingList && count($sellerShippingList) > 0 ? 2 : 0,
                    'message' => $sellerShippingList && count($sellerShippingList) > 0 ? translate('Please_select_shipping_method') : translate('Shipping_Not_Available_for_this_Shop'),
                    'shipping_method_list' => $sellerShippingList,
                ];
            } elseif ($product['product_type'] == 'physical' && ($shippingType == 'category_wise' || $shippingType == 'product_wise')) {
                $cart->update([
                    'is_checked' => 1,
                    'shipping_cost' => CartManager::get_shipping_cost_for_product_category_wise($product, $request->quantity) ?? 0,
                ]);

                $cart['free_delivery_order_amount'] = OrderManager::getFreeDeliveryOrderAmountArray($cart['cart_group_id']);

                return [
                    'status' => 1,
                    'redirect_to' => 'checkout',
                    'cart' => $cart,
                    'cart_shipping_cost' => $getShippingCost->cost ?? 0,
                    'message' => translate('successfully_added') . '!',
                ];
            }
            $cart->update(['is_checked' => 1]);
        }

        if ($product->product_type == 'physical') {
            $cart['free_delivery_order_amount'] = OrderManager::getFreeDeliveryOrderAmountArray($cart['cart_group_id']);
        }

        return [
            'status' => 1,
            'in_cart_key' => $cart['id'],
            'cart' => $cart,
            'message' => translate('successfully_added') . '!',
            'product_variant_type' => count(json_decode($product['variation'], true)) > 0 ? 'multi_variant' : 'single_variant',
        ];
    }

    public static function addToCartDigitalProduct($request, $product, $shippingType, $sellerShippingList): array
    {
        if ($product['minimum_order_qty'] > $request['quantity']) {
            return ['status' => 0, 'message' => translate('Minimum_Order_Quantity').' '. $product['minimum_order_qty']];
        }

        $price = $product->unit_price;
        $digitalVariation = DigitalProductVariation::where(['product_id' => $product['id'], 'variant_key' => $request['variant_key']])->first();
        if ($request['variant_key'] && $digitalVariation) {
            $price = $digitalVariation['price'];
        }
        $user = Helpers::getCustomerInformation($request);
        $guestId = session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller($request->guest_id);

        if ($user == 'offline') {
            $customerId = $guestId;
            $isGuest = 1;
        } else {
            $customerId = $user['id'];
            $isGuest = 0;
        }


        $getProductDiscount = getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price, variant: $request['variant_key'], quantity: (int) $request['quantity']);
        $cartArray = [
            'customer_id' => $customerId,
            'product_id' => $request['id'],
            'product_type' => $product['product_type'],
            'digital_product_type' => $product['digital_product_type'],
            'choices' => json_encode([]),
            'variations' => json_encode([]),
            'variant' => $request['variant_key'],
            'quantity' => $request['quantity'],
            'price' => $price,
            'discount' => $getProductDiscount,
            'is_checked' => 1,
            'slug' => $product['slug'],
            'name' => $product['name'],
            'thumbnail' => $product['thumbnail'],
            'seller_id' => ($product->added_by == 'admin') ? 1 : $product->user_id,
            'seller_is' => $product['added_by'],
            'created_at' => now(),
            'updated_at' => now(),
            'shop_info' => $product->added_by == 'admin' ? getInHouseShopConfig(key: 'name') : Shop::where(['seller_id' => $product->user_id])->first()->name,
            'shipping_cost' => $product['product_type'] == 'physical' ? CartManager::get_shipping_cost_for_product_category_wise($product, $request['quantity']) : 0,
            'shipping_type' => $shippingType,
            'is_guest' => $isGuest,
        ];

        $cartCheck = Cart::where(['customer_id' => $customerId, 'is_guest' => $isGuest, 'seller_id' => ($product->added_by == 'admin') ? 1 : $product->user_id, 'seller_is' => $product->added_by])->first();
        if ($cartCheck) {
            $cartArray['cart_group_id'] = $cartCheck['cart_group_id'];
        } else {
            $cartArray['cart_group_id'] = ($user == 'offline' ? 'guest' : $user['id']) . '-' . Str::random(5) . '-' . time();
        }

        $cartArray += app(WayToTheBasket::class)->ofProduct(request: request(), productId: (int) $product['id'], slug: $product['slug']);
        $cart = Cart::where(['product_id' => $request->id, 'customer_id' => $customerId, 'is_guest' => $isGuest, 'variant' => $request['variant_key']])->first();
        if ($cart) {
            Cart::where(['id' => $cart['id']])->update($cartArray);
        } else {
            $cartID = Cart::insertGetId($cartArray);
            $cart = Cart::where(['id' => $cartID])->first();
        }

        // Analytics. Recorded here rather than in the controllers because the storefront, both API
        // versions and the two POS screens all add to the cart through this one function — an event
        // added to a controller would be missing from the other four callers the day it shipped.
        // Cart rows are written with insertGetId, which is a query-builder call and fires no model
        // event, so the hook has to be explicit.
        try {
            app(Analytics::class)->cartAdded(
                productId: (int) $cartArray['product_id'],
                quantity: (int) ($cartArray['quantity'] ?? 1),
                value: (float) ($cartArray['price'] ?? 0) * (int) ($cartArray['quantity'] ?? 1),
                vendorId: ($cartArray['seller_is'] ?? null) === 'seller' ? (int) $cartArray['seller_id'] : null,
                from: WayToTheBasket::parts($cartArray[WayToTheBasket::COLUMN] ?? null) ?? [],
            );
            app(AdEvents::class)->putInTheBasket(row: $cartArray);
        } catch (\Throwable) {
            // Recording an event is never allowed to be the reason an item does not reach a cart.
            // The recorder already swallows its own failures; this covers the container itself,
            // which on a partial deployment can be asked for a class that is not there yet.
        }

        if ($request['buy_now'] == 1) {
            $productTotalPrice = ($price * $request['quantity']) - ($getProductDiscount * $request['quantity']);
            $verifyStatus = OrderManager::checkSingleProductMinimumOrderAmountVerify(request: $request, product: $product, totalAmount: $productTotalPrice);
            if ($verifyStatus['status'] == 0) {
                return ['status' => 0, 'message' => $verifyStatus['message']];
            }

            Cart::where(['customer_id' => ($user == 'offline' ? $guestId : $user['id']), 'is_guest' => ($user == 'offline' ? 1 : 0)])
                ->update(['is_checked' => 0]);

            Cart::where(['id' => $cart['id']])->update(['is_checked' => 1]);

            if ($product['product_type'] == 'digital') {
                return [
                    'status' => 1,
                    'redirect_to' => 'checkout',
                    'cart' => $cart,
                    'message' => translate('successfully_added') . '!',
                ];
            }
        }

        return [
            'status' => 1,
            'in_cart_key' => $cart['id'],
            'cart' => $cart,
            'message' => translate('successfully_added') . '!',
            'product_variant_type' => count(json_decode($product['variation'], true)) > 0 ? 'multi_variant' : 'single_variant',
        ];
    }

    /**
     * The whole number of units a customer is asking for, or null when what was posted is not one.
     *
     * The add path had no such question. It had two checks that happened to refuse SOME non-quantities, and both are string
     * comparisons: `$product['current_stock'] < $request['quantity']` and `$product['minimum_order_qty'] > $request['quantity']`.
     * PHP 8 compares an integer with a non-numeric string as TEXT, so whether a word was refused depended on how the shelf
     * figure's digits sorted against the word's. Measured against one in-house product, quantity `'1abc'`: a shelf of 10
     * answered "Out of stock!", a shelf of 2 and a shelf of 4 accepted the line. A shelf of 40 accepted `'3abc'`, a shelf of 7
     * accepted `'5abc'`. The digital add path has no stock check at all, so `'abc'` was accepted there whatever the shelf said.
     *
     * The row that reaches the carts table is then a quantity nobody can act on. `carts.quantity` is an integer column, so on
     * MySQL and MariaDB in strict mode the INSERT is refused outright; on SQLite the string is stored as it stands, the cast on
     * `Cart` reads it back as 0, and `cart_grand_total()` prices the line at nothing. A fraction is worse because it is accepted
     * everywhere: `2.5` was stored as 2.5, read back as 2, and priced at 200.0 against a unit price of 100 -- the money and the
     * units disagree, and the engine decides by how much.
     *
     * `update_cart_qty()` has asked this question since the round that found a line edited to -50 (two items totalling 6,100
     * became -276,950). Its comment reasoned that `add_to_cart()` was safe because `1 > -50` refuses a negative, which is true
     * of a NEGATIVE and not of a word or a fraction. Both paths now ask the same question of the same figure, in the same place:
     * before anything is compared, stored or multiplied.
     */
    public static function wholeUnitsACustomerMayOrder(mixed $quantity): ?int
    {
        $units = filter_var($quantity, FILTER_VALIDATE_INT);

        return $units === false || $units < 1 ? null : $units;
    }

    /** The refusal all three cart writers make when the posted quantity is not a number of units, in the shape each already answers in. */
    public static function theQuantityIsNotUnits(?Product $product): string
    {
        return translate('Minimum_Order_Quantity') . ' ' . max(1, (int) $product?->minimum_order_qty);
    }

    public static function add_to_cart($request, $from_api = false): array
    {
        $product = Product::active()->with(['digitalVariation', 'clearanceSale' => function ($query) {
            return $query->active();
        }])->where(['id' => $request['id']])->first();

        if (!$product || !StorefrontCatalog::offers(product: $product)) {
            return ['status' => 0, 'message' => translate('Product_is_unavailable')];
        }

        if (self::wholeUnitsACustomerMayOrder($request['quantity']) === null) {
            return ['status' => 0, 'message' => self::theQuantityIsNotUnits($product)];
        }

        $authorType = $product['added_by'] == 'admin' ? 'inhouse' : ($product['added_by'] == 'seller' ? 'vendor' : null);
        if ($authorType === 'vendor' && isset($product->seller->shop)) {
            $isTemporaryClose = (bool) checkVendorAbility(type: $authorType, status: 'temporary_close', vendor: $product->seller->shop);
            $isVacationMode = (bool) checkVendorAbility(type: $authorType, status: 'vacation_status', vendor: $product->seller->shop);
        } else{
            $isTemporaryClose =(bool) checkVendorAbility(type: $authorType, status: 'temporary_close');
            $isVacationMode =(bool) checkVendorAbility(type: $authorType, status: 'vacation_status');
        }
        if ($isTemporaryClose || $isVacationMode) {
            return ['status' => 0, 'message' => translate('Shop_is_unavailable')];
        }
        $shippingMethod = getWebConfig(name: 'shipping_method');
        $adminShipping = ShippingType::where('seller_id', 0)->first();
        $sellerShippingList = null;
        if ($shippingMethod == 'inhouse_shipping') {
            $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
            $sellerShippingList = $shippingType == 'order_wise' ? ShippingMethod::where(['status' => 1])->where(['creator_type' => 'admin'])->forStorefront()->with('translations')->get()->map->forItsReader() : null;
        } else {
            if ($product['added_by'] == 'admin') {
                $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
                $sellerShippingList = $shippingType == 'order_wise' ? ShippingMethod::where(['status' => 1])->where(['creator_type' => 'admin'])->forStorefront()->with('translations')->get()->map->forItsReader() : null;
            } else {
                $sellerShipping = ShippingType::where('seller_id', $product['user_id'])->first();
                $shippingType = isset($sellerShipping) ? $sellerShipping->shipping_type : 'order_wise';
                $sellerShippingList = ShippingMethod::where(['status' => 1])->where(['creator_id' => $product['user_id'], 'creator_type' => 'seller'])->forStorefront()->with('translations')->get()->map->forItsReader();
            }
        }

        if ($product['product_type'] == 'digital') {
            return self::addToCartDigitalProduct($request, $product, $shippingType, $sellerShippingList);
        } else {
            return self::addToCartPhysicalProduct($request, $product, $shippingType, $sellerShippingList);
        }
    }

    public static function update_cart_qty($request): array
    {
        $user = Helpers::getCustomerInformation($request);
        $guest_id = session('guest_id') ?? app(GuestIdentifier::class)->idNamedByTheCaller($request->guest_id);
        $status = 1;
        $qty = 0;
        // Guests and customers count their ids separately, so a number alone names no owner.
        $ownCarts = ['customer_id' => ($user == 'offline' ? $guest_id : $user['id']), 'is_guest' => ($user == 'offline' ? 1 : 0)];
        $cart = Cart::where($ownCarts + ['id' => $request->key])->first();

        if (!$cart) {
            return [
                'status' => 0,
                'qty' => $request['quantity'],
                'message' => translate('Product_not_found_in_cart'),
            ];
        }

        $product = Product::find($cart['product_id']);

        // Reject anything that is not a positive whole number BEFORE the stock checks below.
        //
        // Those checks only ask "is the requested quantity larger than stock?", which a negative
        // number passes trivially — so a quantity of -50 was stored as-is and cart_grand_total()
        // multiplied it by the unit price. Measured on a real cart: two items totalling 6,100
        // became -276,950 once one line was set to -50. The customer controls the sign, and
        // therefore the total.
        //
        // add_to_cart() asks the same question now, through the same judge: its own minimum_order_qty
        // check refused a negative by accident of PHP's string comparison and let a word through.
        $requestedQuantity = self::wholeUnitsACustomerMayOrder($request->quantity);
        if ($requestedQuantity === null) {
            return [
                'status' => 0,
                'qty' => $cart['quantity'],
                'message' => self::theQuantityIsNotUnits($product),
            ];
        }

        // The minimum is enforced when adding to the cart; without it here, a customer could add the
        // required 5 and then edit the line down to 1.
        $minimumOrderQty = max(1, (int) ($product->minimum_order_qty ?? 1));
        if ($requestedQuantity < $minimumOrderQty) {
            return [
                'status' => 0,
                'qty' => $cart['quantity'],
                'message' => translate('Minimum_Order_Quantity') . ' ' . $minimumOrderQty,
            ];
        }

        // json_decode(null) returns null, and count(null) is a TypeError on PHP 8 — the same shape
        // as the product-save crash fixed in Phase 1. A product row with a null variation would
        // take down the cart page rather than update a quantity.
        $variations = json_decode($product->variation ?? '[]') ?: [];
        $count = count($variations);
        if ($count) {
            foreach ($variations as $variation) {
                if (($variation->type ?? null) == $cart['variant'] && ($variation->qty ?? 0) < $requestedQuantity) {
                    $status = 0;
                    $qty = $cart['quantity'];
                }
            }
        } else if (($product['product_type'] == 'physical') && $product['current_stock'] < $requestedQuantity) {
            $status = 0;
            $qty = $cart['quantity'];
        }

        if ($status) {
            // The validated integer, not the raw request value — otherwise "3abc" would pass the
            // checks as 3 and then be stored verbatim.
            $qty = $requestedQuantity;
            $cart['quantity'] = $requestedQuantity;
            $cart['shipping_cost'] = $product->product_type == 'physical' ? CartManager::get_shipping_cost_for_product_category_wise($product, $requestedQuantity) : 0;
        }

        $cart->save();

        if ($request['buy_now'] == 1) {
            Cart::where($ownCarts)->update(['is_checked' => 0]);
            Cart::where($ownCarts + ['id' => $request->key])->update(['is_checked' => 1]);
        }

        // Analytics: recorded here rather than in the two controllers that call this, because web
        // and API both come through it and an event added to one of them would be missing from the
        // other. Only an update that actually took — a rejected quantity changed nothing.
        if ($status) {
            app(Analytics::class)->cartUpdated(
                productId: (int) $cart['product_id'],
                quantity: $qty,
                value: (float) $cart['price'] * $qty,
            );
        }

        return [
            'status' => $status,
            'qty' => $qty,
            'message' => $status == 1 ? translate('successfully_updated') : translate('sorry_stock_is_limited')
        ];
    }

    public static function get_shipping_cost_for_product_category_wise($product, $qty)
    {
        $shippingMethod = getWebConfig(name: 'shipping_method');
        $cost = 0;

        if ($shippingMethod == 'inhouse_shipping') {
            $adminShipping = ShippingType::where('seller_id', 0)->first();
            $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
        } else {
            if ($product['added_by'] == 'admin') {
                $adminShipping = ShippingType::where('seller_id', 0)->first();
                $shippingType = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
            } else {
                $sellerShipping = ShippingType::where('seller_id', $product['user_id'])->first();
                $shippingType = isset($sellerShipping) ? $sellerShipping->shipping_type : 'order_wise';
            }
        }

        if ($shippingType == 'category_wise') {
            $categoryID = 0;;
            foreach (json_decode($product['category_ids'] ?? '') as $ct) {
                if ($ct->position == 1) {
                    $categoryID = $ct->id;
                }
            }

            if ($shippingMethod == 'inhouse_shipping') {
                $categoryShippingCost = CategoryShippingCost::where('seller_id', 0)->where('category_id', $categoryID)->forStorefront()->first();
            } else {
                if ($product['added_by'] == 'admin') {
                    $categoryShippingCost = CategoryShippingCost::where('seller_id', 0)->where('category_id', $categoryID)->forStorefront()->first();
                } else {
                    $categoryShippingCost = CategoryShippingCost::where('seller_id', $product['user_id'])->where('category_id', $categoryID)->forStorefront()->first();
                }
            }

            if (isset($categoryShippingCost->multiply_qty) && $categoryShippingCost->multiply_qty == 1) {
                $cost = $qty * $categoryShippingCost->cost;
            } else {
                $cost = $categoryShippingCost->cost ?? 0;
            }

        } else if ($shippingType == 'product_wise') {
            if ($product['multiply_qty'] == 1) {
                $cost = $qty * $product['shipping_cost'];
            } else {
                $cost = $product['shipping_cost'];
            }
        }

        return $cost;
    }

    public static function getShippingCostSavedForFreeDelivery($groupId = null, $type = null)
    {
        $costSaved = 0;

        $cartGroup = Cart::where(['product_type' => 'physical'])
            ->whereHas('product', function ($query) {
                return $query->active();
            })->when($groupId != null, function ($query) use ($groupId) {
                return $query->where('cart_group_id', $groupId);
            })
            ->when(($groupId == null && $type != 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids());
            })
            ->when(($groupId == null && $type == 'checked'), function ($query) {
                return $query->whereIn('cart_group_id', CartManager::get_cart_group_ids(type: 'checked'));
            })
            ->when($type == 'checked', function ($query) {
                return $query->where(['is_checked' => 1]);
            })->get()->groupBy('cart_group_id');

        foreach ($cartGroup as $cart) {
            if ($cart->count() > 0) {
                $freeDeliveryCheck = OrderManager::getFreeDeliveryOrderAmountArray($cart[0]->cart_group_id);
                $costSaved += $freeDeliveryCheck['shipping_cost_saved'];
            }
        }

        return $costSaved;
    }

    public static function product_stock_check($carts): bool
    {
        $status = true;

        foreach ($carts as $cart) {
            if ($cart->product) {
                $product = $cart->product;

                // json_decode(null) returns null and count(null) is a TypeError on PHP 8. This runs
                // immediately before an order is placed, so a product row with a null variation
                // did not block the checkout — it crashed it, leaving the customer on a 500 at the
                // last step with no way through.
                $variations = json_decode($product->variation ?? '[]') ?: [];

                if (count($variations)) {
                    foreach ($variations as $variation) {
                        if (($variation->type ?? null) == $cart['variant'] && ($variation->qty ?? 0) < $cart->quantity) {
                            $status = false;
                        }
                    }
                } else if (($product['product_type'] == 'physical') && $product['current_stock'] < $cart->quantity) {
                    $status = false;
                }
                if ($status && app(UnitsHeldWhilePaying::class)->areHeldFromThis(line: $cart, product: $product)) {
                    $status = false;
                }
                if ($status && app(StopsTheSale::class)->of(product: $product, variantKey: (string) $cart['variant'], units: (int) $cart->quantity)) {
                    $status = false;
                }
            } else {
                $status = false;
            }
        }
        return $status;
    }

    /**
     * Whether there is a tax setup for the figures below to be worked out from.
     *
     * `getTaxModuleSystemTypesConfig()` answers `SystemTaxVat => null` on every installation where the tax add-on is not published -- the
     * module absent, switched off in `modules_statuses.json`, or its `Addon/info.php` unpublished -- and pairs that null with the
     * `order_wise` type and `is_included => 0`. Every order-wise reader below then reaches into the null for its rate list, PHP warns on the
     * offset, Laravel's handler turns the warning into an `ErrorException`, and a cart calculation dies. There is no tax to charge without a
     * setup, so each entry answers that instead of raising. A null setup is always `order_wise` (the type is read off the same null object),
     * so this can never suppress a product-wise or category-wise rate that comes from the product rather than from the setup.
     *
     * @param array<string, mixed> $taxConfig
     */
    private static function hasATaxSetup(array $taxConfig): bool
    {
        return ($taxConfig['SystemTaxVat'] ?? null) !== null;
    }

    public static function getAppliedTaxIds($product = null, $taxConfig = []): array
    {
        if (!isset($taxConfig['is_included']) || $taxConfig['is_included'] || !self::hasATaxSetup($taxConfig)) {
            return [];
        }

        return self::taxesOfALine(product: $product, taxConfig: $taxConfig);
    }

    /**
     * The taxes the setup in force puts on one line, whether they are added to its price or already inside it.
     *
     * @param array<string, mixed> $taxConfig
     * @return array<array-key, array<string, mixed>|null>
     */
    public static function taxesOfALine($product, array $taxConfig): array
    {
        if (!self::hasATaxSetup($taxConfig)) {
            return [];
        }
        $taxType = $taxConfig['SystemTaxVatType'] ?? 'order_wise';

        if ($taxType == 'product_wise') {
            $taxIds = $product['taxVats']?->pluck('tax')->toArray() ?? [];
        } elseif ($taxType == 'category_wise') {
            $taxIds = $product?->category?->taxVats?->pluck('tax')->toArray() ?? [];
        } else {
            if (is_array($taxConfig['taxVats'])) {
                $taxIds = collect($taxConfig['taxVats'])->whereIn('id', $taxConfig['SystemTaxVat']['tax_ids'])->toArray();
            } else {
                $taxIds = $taxConfig['taxVats']->whereIn('id', $taxConfig['SystemTaxVat']['tax_ids'])->toArray();
            }
        }

        return $taxIds ?? [];
    }

    /**
     * The taxes the setup in force puts on the shipping charge.
     *
     * @param array<string, mixed> $taxConfig
     * @return array<int, array<string, mixed>>
     */
    public static function taxesOfTheShipping(array $taxConfig): array
    {
        if (!self::hasATaxSetup($taxConfig)) {
            return [];
        }
        $taxIds = collect($taxConfig['SystemTaxVat']['additionalData'])->pluck('tax_ids')->flatten()->all();

        return collect($taxConfig['taxVats'])->whereIn('id', $taxIds)->values()->toArray();
    }

    public static function getAppliedShippingTaxIds($taxConfig = []): array
    {
        if (!isset($taxConfig['is_included']) || $taxConfig['is_included'] || !self::hasATaxSetup($taxConfig)) {
            return [];
        }

        return collect($taxConfig['SystemTaxVat']['additionalData'])->toArray();
    }

    public static function getAppliedTaxAmount($product = null, $taxConfig = [], $totalDiscountedPrice = 0, $appliedDiscountedAmount = 0): float|int
    {
        if (!isset($taxConfig['is_included']) || $taxConfig['is_included'] || !self::hasATaxSetup($taxConfig)) {
            return 0;
        }

        $taxPercent = self::applicableTaxPercent(product: $product, taxConfig: $taxConfig);

        return (($totalDiscountedPrice - $appliedDiscountedAmount) * $taxPercent) / 100;
    }

    public static function getAppliedShippingTaxAmount($taxConfig = [], $totalShippingCost = 0, $totalDiscountedPrice = 0, $applicableShippingAmount = 0): float|int
    {
        if (!isset($taxConfig['is_included']) || $taxConfig['is_included'] || !self::hasATaxSetup($taxConfig)) {
            return 0;
        }

        $taxRate = self::applicableShippingTaxPercent(taxConfig: $taxConfig);

        if ($totalShippingCost <= 0 || $applicableShippingAmount <= 0) {
            return 0;
        }

        return ((($totalShippingCost * $totalDiscountedPrice) / $applicableShippingAmount) * $taxRate) / 100;
    }

    /**
     * The tax inside one line of a TAX-INCLUDED order (D1-07): zero on every other order, and zero until
     * `gcc.tax.record_included_amount` is on.
     *
     * The rates come from `applicableTaxPercent`, the same resolver the charged tax uses, so there is one answer to "which rates apply
     * to this line" and not a second one written for included prices. What differs is only the arithmetic: the rate was already applied
     * to a smaller number, so the tax is a share of the gross rather than an addition to it (App\Services\Tax\IncludedTax).
     *
     * Nothing the customer pays changes: the caller records this in a column of its own.
     */
    public static function getIncludedTaxAmount($product = null, $taxConfig = [], $totalDiscountedPrice = 0, $appliedDiscountedAmount = 0): float|int
    {
        if (empty($taxConfig['is_included']) || !self::hasATaxSetup($taxConfig)) {
            return 0;
        }

        return app(IncludedTax::class)->withinGross(
            gross: $totalDiscountedPrice - $appliedDiscountedAmount,
            percent: self::applicableTaxPercent(product: $product, taxConfig: $taxConfig),
        );
    }

    /** The tax inside the share of the shipping charge this line carries, on a tax-included order (D1-07). */
    public static function getIncludedShippingTaxAmount($taxConfig = [], $totalShippingCost = 0, $totalDiscountedPrice = 0, $applicableShippingAmount = 0): float|int
    {
        if (empty($taxConfig['is_included']) || !self::hasATaxSetup($taxConfig) || $totalShippingCost <= 0 || $applicableShippingAmount <= 0) {
            return 0;
        }

        return app(IncludedTax::class)->withinGross(
            gross: ($totalShippingCost * $totalDiscountedPrice) / $applicableShippingAmount,
            percent: self::applicableShippingTaxPercent(taxConfig: $taxConfig),
        );
    }

    /**
     * Which rates apply to one line, added up, by the type of the setup in force. Extracted from `getAppliedTaxAmount` unchanged so that
     * the included-tax figure is worked out from the same rates as the charged one.
     *
     * @param array<string, mixed> $taxConfig
     */
    private static function applicableTaxPercent($product, array $taxConfig): float|int
    {
        $taxType = $taxConfig['SystemTaxVatType'] ?? 'order_wise';

        if ($taxType == 'product_wise') {
            $taxPercent = 0;
            if (isset($product['taxVats']) && count($product['taxVats']) > 0) {
                foreach ($product['taxVats'] as $taxVat) {
                    if ($taxVat?->tax?->tax_rate) {
                        $taxPercent += $taxVat?->tax?->tax_rate;
                    }
                }
            }

            return $taxPercent;
        }

        if ($taxType == 'category_wise') {
            $taxPercent = 0;
            if (isset($product['category']['taxVats']) && count($product['category']['taxVats']) > 0) {
                foreach ($product['category']['taxVats'] as $taxVat) {
                    if ($taxVat?->tax?->tax_rate) {
                        $taxPercent += $taxVat?->tax?->tax_rate;
                    }
                }
            }

            return $taxPercent;
        }

        if (is_array($taxConfig['taxVats'])) {
            return collect($taxConfig['taxVats'])->whereIn('id', $taxConfig['SystemTaxVat']['tax_ids'])->sum('tax_rate');
        }

        return $taxConfig['taxVats']->whereIn('id', $taxConfig['SystemTaxVat']['tax_ids'])->sum('tax_rate');
    }

    /**
     * The rates charged on shipping, added up. Extracted from `getAppliedShippingTaxAmount` unchanged, for the same reason.
     *
     * @param array<string, mixed> $taxConfig
     */
    private static function applicableShippingTaxPercent(array $taxConfig): float|int
    {
        $allTaxIds = collect($taxConfig['SystemTaxVat']['additionalData'])
            ->pluck('tax_ids')->flatten()->toArray();

        if (is_array($taxConfig['taxVats'])) {
            return collect($taxConfig['taxVats'])->whereIn('id', $allTaxIds)->sum('tax_rate');
        }

        return $taxConfig['taxVats']->whereIn('id', $allTaxIds)->sum('tax_rate');
    }

    public static function getCartListTaxAmount(array $data  = [], ?string $cartGroupId = null): array
    {
        $vendorWiseCartList = OrderManager::processOrderGenerateData(data: [
            'coupon_code' => $data['coupon_code'] ?? (session('coupon_code') ?? ''),
            'requestObj' => $data['requestObj'] ?? null,
        ]);

        $totalTaxAmount = 0;
        $totalShippingTaxAmount = 0;
        foreach ($vendorWiseCartList as $vendorWiseCart) {
            foreach ($vendorWiseCart['applied_tax_cart_list'] as $cartItem) {
                $totalTaxAmount += $cartItem['applied_tax_amount'];
                $totalShippingTaxAmount += $cartItem['applied_shipping_cost_tax'];
            }
        }

        return [
            'item_tax' => $totalTaxAmount,
            'shipping_cost_tax' => $totalShippingTaxAmount,
        ];
    }
}
