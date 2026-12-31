@php($shippingMethod = getWebConfig(name: 'shipping_method'))
@php($cart = \App\Utils\CartManager::getCartListGroupQuery())
@php($adminShipping = \App\Models\ShippingType::where('seller_id', 0)->first())
@php($pieces = $cart->sum(static fn ($group) => $group->count()))

<x-lk.page-head :title="translate('my_cart')" :text="$pieces ? translate('products') . ': ' . $pieces : null">
    @if ($pieces)
        @include('web-views.partials._checkout-steps', ['step' => 1])
    @endif
</x-lk.page-head>

@if ($cart->count() == 0)
    <x-lk.empty scene="bag_empty" class="k-basket-is-empty" :height="190" :title="translate('nothing_lies_in_your_bag_yet')" :text="translate('what_you_choose_waits_here_until_you_order_it')">
        <x-lk.button kind="main" :href="route('products')" icon="arrow-end" :directional="true">{{ translate('shop_now') }}</x-lk.button>
    </x-lk.empty>
@else
    <div class="lk-buying">
        <div class="lk-basket">
            @foreach ($cart as $group_key => $group)
                <?php
                $isPhysicalProductExist = false;
                $total_shipping_cost = 0;
                foreach ($group as $row) {
                    if ($row->product_type == 'physical' && $row->is_checked) {
                        $isPhysicalProductExist = true;
                    }
                    if ($row->product_type == 'physical' && $row->is_checked && $row->shipping_type != "order_wise") {
                        $total_shipping_cost += $row->shipping_cost;
                    }
                }

                $first = $group[0];
                $isOfTheHouse = $first->seller_is == 'admin';
                if ($shippingMethod == 'inhouse_shipping' || $isOfTheHouse) {
                    $shipping_type = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise';
                } else {
                    $vendorShipping = \App\Models\ShippingType::where('seller_id', $first->seller_id)->first();
                    $shipping_type = isset($vendorShipping) ? $vendorShipping->shipping_type : 'order_wise';
                }

                $isChosenInTheShop = $shippingMethod == 'sellerwise_shipping' && $shipping_type == 'order_wise';

                $verify_status = \App\Utils\OrderManager::verifyCartListMinimumOrderAmount($request, $group_key);
                $shop = $isOfTheHouse ? getInHouseShopConfig() : \App\Models\Shop::where(['seller_id' => $first['seller_id']])->first();
                $chosenShipping = \App\Models\CartShipping::where(['cart_group_id' => $first['cart_group_id']])->first();
                ?>
                <section class="lk-basket__shop cart_information" aria-label="{{ $shop?->name ?? translate('vendor_not_available') }}">
                    <header class="lk-basket__of">
                        @if ($shop)
                            <label class="lk-tick"><input type="checkbox" class="shop-head-check" autocomplete="off" aria-label="{{ translate('select_all') }}: {{ $shop->name }}"><span class="lk-tick__mark" aria-hidden="true"><x-lk.icon name="check" /></span></label>
                            <a class="lk-basket__name" href="{{ route('vendor-shop', ['slug' => $shop->slug]) }}">
                                <img {{ sizedPicture(getStorageImages(path: $shop->image_full_url, type: 'shop'), sizes: '40px') }} alt="" width="40" height="40" loading="lazy" decoding="async"><b>{{ $shop->name }}</b><x-lk.icon name="arrow-end" size="16" :directional="true" />
                            </a>
                        @else
                            <span class="lk-basket__name is-gone"><x-lk.icon name="store" /><b>{{ translate('vendor_not_available') }}</b></span>
                        @endif
                        @if ($isChosenInTheShop)
                        @elseif ($isPhysicalProductExist && $shipping_type != 'order_wise')
                            <span class="lk-basket__sending"><x-lk.icon name="truck" size="18" />{{ translate('total_shipping_cost') }}: <bdi>{{ webCurrencyConverter(amount: $total_shipping_cost) }}</bdi></span>
                        @elseif ($isPhysicalProductExist && $shipping_type == 'order_wise' && $chosenShipping)
                            <span class="lk-basket__sending"><x-lk.icon name="truck" size="18" />{{ translate('shipping_cost') }}: <bdi>{{ webCurrencyConverter(amount: $chosenShipping->shipping_cost) }}</bdi></span>
                        @endif
                    </header>

                    @if ($verify_status['minimum_order_amount'] > $verify_status['amount'])
                        <x-lk.notice kind="warning" class="minimum-order-amount-message">{{ translate('minimum_Order_Amount') }}: <bdi>{{ webCurrencyConverter(amount: $verify_status['minimum_order_amount']) }}</bdi></x-lk.notice>
                    @endif

                    <ul class="lk-basket__goods">
                        @foreach ($group as $cartItem)
                            <?php
                            $product = $cartItem->allProducts;
                            $getProductCurrentStock = $product->current_stock;
                            foreach (json_decode($product->variation ?? '', true) ?: [] as $productVariantSingle) {
                                if ($productVariantSingle['type'] == $cartItem->variant) {
                                    $getProductCurrentStock = $productVariantSingle['qty'];
                                }
                            }

                            $checkProductStatus = $product?->status ?? 0;
                            if ($cartItem->seller_is == 'admin' && (checkVendorAbility(type: 'inhouse', status: 'temporary_close') || checkVendorAbility(type: 'inhouse', status: 'vacation_status'))) {
                                $checkProductStatus = 0;
                            } elseif ($cartItem->seller_is == 'seller' && (checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $product->seller->shop) || checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $product->seller->shop))) {
                                $checkProductStatus = 0;
                            }
                            $least = $product->minimum_order_qty ?? 1;
                            $isTheLeast = $getProductCurrentStock < $cartItem['quantity'] || $cartItem['quantity'] == $least;
                            $again = ['id' => $cartItem['product_id'], 'color' => $cartItem['color'], 'variant_key' => $product->product_type === 'digital' ? $cartItem['variant'] : null] + (json_decode($cartItem['choices'] ?? '', true) ?: []);
                            ?>
                            <li class="lk-line {{ $checkProductStatus == 0 ? 'is-gone' : '' }}" data-lk-line="{{ $cartItem['id'] }}" data-product-id="{{ $cartItem['product_id'] }}" data-lk-again="{{ json_encode(array_filter($again)) }}">
                                <div class="lk-line__photo">
                                    <a @if ($checkProductStatus == 1) href="{{ route('product', $cartItem['slug']) }}" @endif tabindex="-1" aria-hidden="true"><x-lk.arch :src="getStorageImages(path: $cartItem?->product?->thumbnail_full_url, type: 'product')" :width="112" :height="140" :early="$loop->parent->first && $loop->index < 2" /></a>
                                    <label class="lk-tick"><input type="checkbox" class="shop-item-check" autocomplete="off" aria-label="{{ translate('select') }}: {{ $product->name ?: $cartItem['name'] }}" value="{{ $cartItem['id'] }}" @checked($cartItem['is_checked'])><span class="lk-tick__mark" aria-hidden="true"><x-lk.icon name="check" /></span></label>
                                </div>
                                <div class="lk-line__said">
                                    <a class="lk-line__name" @if ($checkProductStatus == 1) href="{{ route('product', $cartItem['slug']) }}" @endif>{{ $product->name ?: $cartItem['name'] }}</a>
                                    @if (!empty($cartItem['variant']))<span class="lk-line__kind"><bdi>{{ $cartItem['variant'] }}</bdi></span>@endif
                                    <span class="lk-line__each">{{ translate('unit_price') }}: <bdi>{{ webCurrencyConverter(amount: $cartItem['price'] - \App\Services\Checkout\WholeCoins::of(amount: $cartItem['discount'])) }}</bdi></span>
                                    @if ($product->product_type == 'physical' && $shipping_type != 'order_wise')
                                        <span class="lk-line__each">{{ translate('shipping_cost') }}: <bdi>{{ webCurrencyConverter(amount: $cartItem['shipping_cost']) }}</bdi></span>
                                    @endif
                                    @if ($cartItem->bundleDiscount > 0)
                                        <span class="lk-line__saved"><x-lk.icon name="gift" size="16" />{{ translate('bundle_discount') }}: <bdi dir="ltr">- {{ webCurrencyConverter(amount: $cartItem->bundleDiscount) }}</bdi></span>
                                    @endif
                                    @if ($checkProductStatus == 0)
                                        <span class="lk-line__wrong"><x-lk.icon name="alert" size="16" />{{ translate('product_not_available_right_now') }}</span>
                                    @elseif ($product->product_type == 'physical' && $getProductCurrentStock < $cartItem['quantity'])
                                        <span class="lk-line__wrong"><x-lk.icon name="alert" size="16" />{{ translate('Out_Of_Stock') }}</span>
                                    @endif
                                </div>
                                <div class="lk-line__many">
                                    @if ($cartItem?->product && $checkProductStatus == 1)
                                        <x-lk.stepper :label="translate('quantity')" class="{{ $isTheLeast ? 'is-the-least' : '' }}">
                                            <button type="button" class="qty_minus action-update-cart-quantity-list" aria-label="{{ translate('less') }}: {{ $product->name ?: $cartItem['name'] }}"
                                                    data-minimum-order="{{ $product->minimum_order_qty }}" data-cart-id="{{ $cartItem['id'] }}" data-increment="-1" data-event="{{ $cartItem['quantity'] == $product->minimum_order_qty ? 'delete' : 'minus' }}"><x-lk.icon name="minus" /><x-lk.icon name="trash" /></button>
                                            <input type="text" inputmode="numeric" class="lk-stepper__of qty_input cartQuantity{{ $cartItem['id'] }} action-change-update-cart-quantity-list" value="{{ $cartItem['quantity'] }}" name="quantity[{{ $cartItem['id'] }}]"
                                                   id="cart_quantity_web{{ $cartItem['id'] }}" aria-label="{{ translate('quantity') }}: {{ $product->name ?: $cartItem['name'] }}" data-current-stock="{{ $getProductCurrentStock }}" data-minimum-order="{{ $product->minimum_order_qty }}"
                                                   data-cart-id="{{ $cartItem['id'] }}" data-increment="0" data-min="{{ $least }}" autocomplete="off">
                                            <button type="button" class="qty_plus action-update-cart-quantity-list" aria-label="{{ translate('more') }}: {{ $product->name ?: $cartItem['name'] }}" data-minimum-order="{{ $product->minimum_order_qty }}" data-cart-id="{{ $cartItem['id'] }}" data-increment="1"><x-lk.icon name="plus" /></button>
                                        </x-lk.stepper>
                                    @else
                                        <x-lk.button kind="back" :small="true" icon="trash" class="action-update-cart-quantity-list" data-minimum-order="{{ $least }}" data-cart-id="{{ $cartItem['id'] }}" data-increment="-{{ $cartItem['quantity'] }}" data-event="delete">{{ translate('remove') }}</x-lk.button>
                                    @endif
                                </div>
                                <x-lk.price class="lk-line__sum" :now="webCurrencyConverter(amount: $cartItem['price'] * $cartItem['quantity'] - \App\Services\Checkout\WholeCoins::of(amount: $cartItem['discount'] * $cartItem['quantity']))" data-lk-sum="line-{{ $cartItem['id'] }}" />
                            </li>
                        @endforeach
                    </ul>

                    @if ($isPhysicalProductExist && $shippingMethod=='sellerwise_shipping' && $shipping_type == 'order_wise')
                        @php($shippings = \App\Utils\Helpers::getShippingMethods($first['seller_id'], $first['seller_is']))
                        @if (count($shippings) > 0)
                            @include('web-views.partials._ways-of-sending', ['shippings' => $shippings, 'chosen' => $chosenShipping?->shipping_method_id, 'group' => $first['cart_group_id']])
                        @else
                            <x-lk.notice kind="wrong" :title="translate('shipping_Not_Available')">{{ translate('No_shipping_options_available_at_this_shop') }}. {{ translate('please_remove_all_items_from_this_shop') }}.</x-lk.notice>
                        @endif
                    @endif

                    @php($free_delivery_status = \App\Utils\OrderManager::getFreeDeliveryOrderAmountArray($first->cart_group_id))
                    @if ($free_delivery_status['status'] && (session()->missing('coupon_type') || session('coupon_type') !='free_delivery'))
                        @include('web-views.partials._way-to-free-delivery', ['status' => $free_delivery_status])
                    @endif
                </section>
            @endforeach

            @if ($shippingMethod == 'inhouse_shipping')
                @php($isPhysicalProductExist = $cart->flatten(1)->contains(static fn ($row): bool => $row->product_type == 'physical' && $row->is_checked))
                @php($shipping_type = isset($adminShipping) ? $adminShipping->shipping_type : 'order_wise')
                @if ($shipping_type == 'order_wise' && $isPhysicalProductExist)
                    {{-- One way for all the shops at once: it counts as chosen when every shop with something ticked has it, because the checkout asks each of them. --}}
                    @php($shopsToSendFrom = $cart->flatten(1)->where('is_checked', 1)->pluck('cart_group_id')->unique())
                    @php($parcels = $cart->flatten(1)->where('is_checked', 1)->where('product_type', 'physical')->unique('cart_group_id')->count())
                    @php($waysChosen = \App\Models\CartShipping::whereIn('cart_group_id', $shopsToSendFrom)->get()->unique('cart_group_id'))
                    @php($wayForAll = $waysChosen->count() === $shopsToSendFrom->count() && $waysChosen->unique('shipping_method_id')->count() === 1 ? $waysChosen->first()->shipping_method_id : null)
                    <section class="lk-basket__way">
                        <h2>{{ translate('choose_shipping_method') }}</h2>
                        @include('web-views.partials._ways-of-sending', ['shippings' => \App\Utils\Helpers::getShippingMethods(1, 'admin'), 'chosen' => $wayForAll, 'group' => 'all_cart_group', 'parcels' => $parcels])
                    </section>
                @endif
            @endif

            <form method="get" class="lk-basket__note">
                <x-lk.field :label="translate('order_note')" for="order_note" :free="true">
                    <textarea id="order_note" name="order_note" rows="2">{{ session('order_note') }}</textarea>
                </x-lk.field>
            </form>
        </div>

        @include('web-views.partials._order-summary')
    </div>
@endif

<span id="route-customer-set-shipping-method" data-url="{{ url('/customer/set-shipping-method') }}"></span>
<span id="route-action-checkout-function" data-route="shop-cart"></span>

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/cart-details.js') }}"></script>
@endpush
