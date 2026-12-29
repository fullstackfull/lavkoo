@php($cart=\App\Utils\CartManager::getCartListQuery())
@php($cartList=\App\Utils\CartManager::getCartListQuery(type: 'checked'))

<div class="lk-top__cart dropdown">
    @if($web_config['guest_checkout_status'] || auth('customer')->check())
        {{-- The link keeps its shop-cart href: without JS it still reaches the cart page; with it, the click opens the drawer instead. --}}
        <a class="lk-top__tool navbar-tool-icon-box action-open-cart-drawer" href="{{route('shop-cart') }}" aria-haspopup="dialog" aria-label="{{ translate('my_cart') }}">
            <x-lk.icon name="orders" size="21" />
            <span class="lk-top__lamp navbar-tool-label">{{ $cart->count() }}</span>
            <span class="lk-top__sum cart-total-price">{{ webCurrencyConverter(amount: \App\Utils\CartManager::getCartListTotalAppliedDiscount($cart)) }}</span>
        </a>
    @else
        <a class="lk-top__tool navbar-tool-icon-box" href="{{ route('customer.auth.login') }}" aria-label="{{ translate('my_cart') }}">
            <x-lk.icon name="orders" size="21" />
            <span class="lk-top__lamp navbar-tool-label">{{ $cart->count() }}</span>
            <span class="lk-top__sum cart-total-price">{{ webCurrencyConverter(amount: \App\Utils\CartManager::getCartListTotalAppliedDiscount($cartList)) }}</span>
        </a>
    @endif

    {{-- The bag, beside every page. updateNavCart() draws all of it anew after each change, so whether it is open is written on <body> and nothing in here holds a state. With guest checkout off the icon
         above still leads to signing in, and this stays closed. --}}
    <div class="k-cart-drawer lk-bag" role="dialog" aria-modal="true" aria-label="{{ translate('my_cart') }}">
        <header class="lk-bag__head">
            <h2>{{ translate('my_cart') }} @if ($cart->count() > 0)<small>{{ translate('products') }}: {{ $cart->count() }}</small>@endif</h2>
            <button type="button" class="lk-window__shut" id="cart_dropdown_close" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
        </header>
        @if ($cart->count() > 0)
            <?php
            $getShippingCostSavedForFreeDelivery = \App\Utils\CartManager::getShippingCostSavedForFreeDelivery();
            $sub_total = 0;
            $totalSavedAmount = 0;
            foreach ($cart as $cartItem) {
                $sub_total += $cartItem['price'] * $cartItem['quantity'] - \App\Services\Checkout\WholeCoins::of(amount: $cartItem['discount'] * $cartItem['quantity']);
                $totalSavedAmount += \App\Services\Checkout\WholeCoins::of(amount: $cartItem->discount * $cartItem->quantity);
            }
            if (session()->has('coupon_discount') && session('coupon_discount') > 0 && session('coupon_type') != 'free_delivery') {
                $totalSavedAmount += session('coupon_discount');
            }
            if ($getShippingCostSavedForFreeDelivery > 0) {
                $totalSavedAmount += $getShippingCostSavedForFreeDelivery;
            }
            ?>
            <div class="lk-bag__goods">
                @php($free_delivery_status = \App\Utils\OrderManager::getFreeDeliveryOrderAmountArray($cart[0]->cart_group_id))
                @if ($free_delivery_status['status'] && (session()->missing('coupon_type') || session('coupon_type') !='free_delivery'))
                    @include('web-views.partials._way-to-free-delivery', ['status' => $free_delivery_status, 'whose' => $cart->unique('cart_group_id')->count() > 1 ? $cart[0]['shop_info'] : null])
                @endif
                <ul>
                    @foreach ($cart as $cartItem)
                        <?php
                        $product = \App\Models\Product::where(['id' => $cartItem['product_id']])->with(['clearanceSale' => function ($query) {return $query->active();}])->first();
                        $getProductCurrentStock = $product?->current_stock ?? 0;
                        foreach (json_decode($product?->variation ?? '', true) ?: [] as $productVariantSingle) {
                            if ($productVariantSingle['type'] == $cartItem->variant) {
                                $getProductCurrentStock = $productVariantSingle['qty'];
                            }
                        }
                        $least = $product->minimum_order_qty ?? 1;
                        $isTheLeast = $getProductCurrentStock < $cartItem['quantity'] || $cartItem['quantity'] == $least;
                        $again = ['id' => $cartItem['product_id'], 'color' => $cartItem['color'], 'variant_key' => $cartItem['product_type'] === 'digital' ? $cartItem['variant'] : null] + (json_decode($cartItem['choices'] ?? '', true) ?: []);
                        ?>
                        <li class="lk-line {{ !$product || $product->status == 0 ? 'is-gone' : '' }}" data-lk-line="{{ $cartItem['id'] }}" data-lk-again="{{ json_encode(array_filter($again)) }}">
                            <a class="lk-line__photo" href="{{ route('product', $cartItem['slug']) }}" tabindex="-1" aria-hidden="true"><x-lk.arch :src="getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product')" :width="72" :height="90" /></a>
                            <div class="lk-line__said">
                                <a class="lk-line__name" href="{{ route('product', $cartItem['slug']) }}">{{ $product?->name ?: $cartItem['name'] }}</a>
                                @if (!empty($cartItem['variant']))<span class="lk-line__kind"><bdi>{{ $cartItem['variant'] }}</bdi></span>@endif
                                @if (!$product || $product->status == 0)<span class="lk-line__wrong"><x-lk.icon name="alert" size="16" />{{ translate('product_not_available_right_now') }}</span>@endif
                            </div>
                            <div class="lk-line__many">
                                @if (isset($product->status) && $product->status == 1)
                                    <x-lk.stepper :label="translate('quantity')" class="{{ $isTheLeast ? 'is-the-least' : '' }}">
                                        <button type="button" class="quantity__minus action-update-cart-quantity" aria-label="{{ translate('less') }}: {{ $product?->name ?: $cartItem['name'] }}" data-cart-id="{{ $cartItem['id'] }}" data-product-id="{{ $cartItem['product_id'] }}" data-action="-1" data-event="minus"><x-lk.icon name="minus" /><x-lk.icon name="trash" /></button>
                                        <input type="text" inputmode="numeric" class="lk-stepper__of cart-qty-input cartQuantity{{ $cartItem['id'] }} action-update-cart-quantity" value="{{ $cartItem['quantity'] }}" name="quantity" id="cartQuantity{{ $cartItem['id'] }}" aria-label="{{ translate('quantity') }}: {{ $product?->name ?: $cartItem['name'] }}"
                                               data-cart-id="{{ $cartItem['id'] }}" data-product-id="{{ $cartItem['product_id'] }}" data-action="0" data-event="" data-current-stock="{{ $getProductCurrentStock }}" data-min="{{ $least }}" autocomplete="off" required>
                                        <button type="button" class="quantity__plus action-update-cart-quantity" aria-label="{{ translate('more') }}: {{ $product?->name ?: $cartItem['name'] }}" data-cart-id="{{ $cartItem['id'] }}" data-product-id="{{ $cartItem['product_id'] }}" data-action="1" data-event=""><x-lk.icon name="plus" /></button>
                                    </x-lk.stepper>
                                @else
                                    <x-lk.button kind="back" :small="true" icon="trash" class="action-update-cart-quantity" data-cart-id="{{ $cartItem['id'] }}" data-product-id="{{ $cartItem['product_id'] }}" data-action="-1" data-event="minus">{{ translate('remove') }}</x-lk.button>
                                @endif
                            </div>
                            <x-lk.price class="lk-line__sum" :now="webCurrencyConverter(amount: $cartItem['price'] * $cartItem['quantity'] - \App\Services\Checkout\WholeCoins::of(amount: $cartItem['discount'] * $cartItem['quantity']))" written="discount_price_of_{{ $cartItem['id'] }}" />
                        </li>
                    @endforeach
                </ul>
            </div>
            <footer class="lk-bag__foot">
                <p class="lk-sums__saved" @if ($totalSavedAmount <= 0) hidden @endif><x-lk.icon name="tag" size="17" />{{ translate('you_have_saved') }}: <strong class="total_discount">{{ webCurrencyConverter(amount: $totalSavedAmount) }}</strong></p>
                <div class="lk-bag__sum"><span>{{ translate('subtotal') }}</span><x-lk.price :now="webCurrencyConverter(amount: $sub_total)" written="cart_total_amount" /></div>
                <x-lk.button kind="main" :wide="true" :href="route('checkout-details')">{{ translate('proceed_to_checkout') }}</x-lk.button>
                <x-lk.button kind="text" :wide="true" :href="route('shop-cart')">{{ translate('expand_cart') }}</x-lk.button>
            </footer>
        @else
            <x-lk.empty scene="bag_empty" :title="translate('nothing_lies_in_your_bag_yet')" :text="translate('what_you_choose_waits_here_until_you_order_it')">
                <x-lk.button kind="main" :href="route('products')">{{ translate('shop_now') }}</x-lk.button>
            </x-lk.empty>
        @endif
    </div>

    <div class="k-cart-drawer-backdrop"></div>
</div>

@push('script')
    <script>
        "use strict";
        (function () {
            // updateNavCart() replaces this whole partial's DOM after every cart
            // mutation, so state lives on <body> and every handler is delegated —
            // nothing here may hold a reference to an element inside #cart_items.
            var OPEN_CLASS = 'k-cart-open';
            var lastTrigger = null;

            function openCartDrawer(trigger) {
                if (trigger) lastTrigger = trigger;
                document.body.classList.add(OPEN_CLASS);
                var close = document.getElementById('cart_dropdown_close');
                if (close) close.focus();
            }

            function closeCartDrawer() {
                if (!document.body.classList.contains(OPEN_CLASS)) return;
                document.body.classList.remove(OPEN_CLASS);
                if (lastTrigger && document.contains(lastTrigger)) lastTrigger.focus();
                lastTrigger = null;
            }

            // addToCart() in custom.js opens the drawer once the refreshed cart
            // has been injected, so the customer sees the item they just added.
            window.openCartDrawer = openCartDrawer;

            $(document).on('click', '.action-open-cart-drawer', function (event) {
                event.preventDefault();
                openCartDrawer(this);
            });

            $(document).on('click', '#cart_dropdown_close, .k-cart-drawer-backdrop', function (event) {
                event.preventDefault();
                closeCartDrawer();
            });

            $(document).on('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeCartDrawer();
                }
            });
        })();
    </script>
@endpush
