{{-- What the order comes to, beside each of the three pages on the way to it. Every sum is counted here exactly once and written by the server; `data-lk-sum` lets the page roll from the old sum to the new one. --}}
@php($systemTaxConfig = getTaxModuleSystemTypesConfig())
@php($shippingMethod = getWebConfig(name: 'shipping_method'))
@php($subTotal = 0)
@php($totalTax = \App\Utils\CartManager::getCartListTaxAmount())
@php($totalAmount = 0)
@php($totalShippingCost = 0)
@php($referralAmount = 0)
@php($totalDiscountOnProduct = 0)
@php($cart = \App\Utils\CartManager::getCartListQuery(type: 'checked'))
@php($getShippingCost = \App\Utils\CartManager::get_shipping_cost(type: 'checked'))
@php($getShippingCostSavedForFreeDelivery = \App\Utils\CartManager::getShippingCostSavedForFreeDelivery(type: 'checked'))
@if ($cart->count() > 0)
    @foreach ($cart as $key => $cartItem)
        @php($subTotal += $cartItem['price'] * $cartItem['quantity'])
        @php($totalDiscountOnProduct += \App\Services\Checkout\WholeCoins::of(amount: $cartItem['discount'] * $cartItem['quantity']))
    @endforeach

    @if (session()->missing('coupon_type') || session('coupon_type') != 'free_delivery')
        @php($totalShippingCost = $getShippingCost - $getShippingCostSavedForFreeDelivery)
    @else
        @php($totalShippingCost = $getShippingCost)
    @endif
@endif

@php($totalSavedAmount = $totalDiscountOnProduct)

@if (session()->has('coupon_discount') && session('coupon_discount') > 0 && session('coupon_type') != 'free_delivery')
    @php($totalSavedAmount += session('coupon_discount'))
@endif

@if ($getShippingCostSavedForFreeDelivery > 0)
    @php($totalSavedAmount += $getShippingCostSavedForFreeDelivery)
@endif

<?php
$coupon_dis = session()->has('coupon_discount') ? session('coupon_discount') : 0;
$totalAmount = $subTotal + ($totalTax['item_tax'] + $totalTax['shipping_cost_tax']) + $totalShippingCost - $coupon_dis - $totalDiscountOnProduct;
$referralAmount = \App\Utils\CustomerManager::getReferralDiscountAmount(
    user: (auth('customer')->check() ? auth('customer')->user() : null),
    couponDiscount: $coupon_dis
);

$isPaying = str_contains(request()->url(), 'checkout-payment');
$isInTheBasket = !$isPaying && !str_contains(request()->url(), 'checkout-details');
// Nothing is charged for sending while nobody has said how: that is an open question, not free delivery.
$cartGroupsThatWait = $isInTheBasket && $totalShippingCost == 0 ? $cart->where('product_type', 'physical')->where('shipping_type', 'order_wise')->pluck('cart_group_id')->unique() : collect();
$waitsForAWay = $cartGroupsThatWait->isNotEmpty() && \App\Models\CartShipping::whereIn('cart_group_id', $cartGroupsThatWait)->doesntExist();
$written = webCurrencyConverter(amount: $totalAmount - $referralAmount);
$goOn = match (true) {
    $isPaying => translate('place_order'),
    $isInTheBasket => translate('proceed_to_checkout'),
    default => translate('go_on_to_the_payment'),
};
?>
<aside class="lk-sums order-summery-aside" data-lk-sums aria-label="{{ translate('order_summary') }}">
    <div class="lk-sums__in __cart-total_sticky">
        <div class="lk-receipt cart_total">
            <h2 class="lk-sums__title">{{ translate('order_summary') }} @if ($cart->count() > 0)<small>{{ translate('products') }}: {{ $cart->count() }}</small>@endif</h2>

            @if (!$isInTheBasket && $cart->count() > 0)
                <ul class="lk-sums__goods">
                    @foreach ($cart as $cartItem)
                        <li><x-lk.arch :src="getStorageImages(path: $cartItem?->product?->thumbnail_full_url, type: 'product')" :width="44" :height="55" /><span class="lk-sums__name">{{ $cartItem->product?->name ?? $cartItem['name'] }}</span><bdi class="lk-sums__many">× {{ $cartItem['quantity'] }}</bdi></li>
                    @endforeach
                </ul>
            @endif

            <div class="lk-receipt__line"><span>{{ translate('item_price') }}</span><span class="cart_value" data-lk-sum="goods">{{ webCurrencyConverter(amount: $subTotal) }}</span></div>
            <div class="lk-receipt__line"><span>{{ translate('shipping') }}</span>@if ($waitsForAWay)<span class="lk-sums__open">{{ translate('once_you_choose_how_it_is_sent') }}</span>@else<span class="cart_value" data-lk-sum="shipping">{{ webCurrencyConverter(amount: $totalShippingCost) }}</span>@endif</div>
            @if ($totalDiscountOnProduct > 0)
                <div class="lk-receipt__line is-saving"><span>{{ translate('item_discount') }}</span><span class="cart_value" data-lk-sum="discount"><bdi dir="ltr">-{{ webCurrencyConverter(amount: $totalDiscountOnProduct) }}</bdi></span></div>
            @endif
            @if ($systemTaxConfig['SystemTaxVat']['is_active'] && !$systemTaxConfig['is_included'])
                <div class="lk-receipt__line"><span>{{ translate('tax') }}</span><span class="cart_value" data-lk-sum="tax">{{ webCurrencyConverter(amount: ($totalTax['item_tax'] + $totalTax['shipping_cost_tax'])) }}</span></div>
            @endif
            @if ($referralAmount > 0)
                <div class="lk-receipt__line is-saving"><span>{{ translate('referral_discount') }}</span><span class="cart_value" data-lk-sum="referral"><bdi dir="ltr">-{{ webCurrencyConverter(amount: $referralAmount) }}</bdi></span></div>
            @endif
            @if (auth('customer')->check() && session()->has('coupon_discount'))
                <div class="lk-receipt__line is-saving"><span>{{ translate('coupon_discount') }}</span><span class="cart_value" data-lk-sum="coupon"><bdi dir="ltr">-{{ webCurrencyConverter(amount: session('coupon_discount')) }}</bdi></span></div>
            @endif

            <div class="lk-receipt__sum">
                <span>{{ translate('total') }}@if ($systemTaxConfig['SystemTaxVat']['is_active'] && $systemTaxConfig['is_included'])<small>{{ translate('Tax_:_Inc.') }}</small>@endif</span>
                <span class="cart_value"><x-lk.price :now="$written" data-lk-sum="total" /></span>
            </div>
            @if ($totalSavedAmount > 0)
                <p class="lk-sums__saved"><x-lk.icon name="tag" size="17" />{{ translate('you_have_saved') }}: <strong data-lk-sum="saved">{{ webCurrencyConverter(amount: $totalSavedAmount) }}</strong></p>
            @endif
        </div>

        @if (auth('customer')->check() && session()->has('coupon_discount'))
            <x-lk.ticket class="lk-sums__coupon is-taken">
                <b><bdi>{{ session('coupon_code') }}</bdi></b><small>{{ session('coupon_type') == 'free_delivery' ? translate('free_delivery') : translate('coupon_discount') }}</small>
                <x-slot:stub><button type="button" class="lk-btn is-small" data-lk-uncoupon data-link="{{ route('coupon.remove') }}">{{ translate('remove') }}</button></x-slot:stub>
            </x-lk.ticket>
        @elseif (auth('customer')->check() && !session()->has('coupon_discount'))
            <form class="coupon-code-form" action="javascript:" method="post" novalidate id="coupon-code-ajax">
                <x-lk.ticket :quiet="true" class="lk-sums__coupon">
                    <label for="lk-coupon"><small>{{ translate('have_you_a_coupon') }}</small></label>
                    <input class="input_code" id="lk-coupon" type="text" name="code" placeholder="{{ translate('coupon_code') }}" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="lk-coupon-said" required>
                    <x-slot:stub><button class="lk-btn is-small" type="button" id="apply-coupon-code">{{ translate('apply') }}</button></x-slot:stub>
                </x-lk.ticket>
                <p class="lk-sums__refused" id="lk-coupon-said" role="alert" data-empty="{{ translate('please_provide_coupon_code') }}" hidden></p>
            </form>
        @endif

        @if (str_contains(request()->url(), 'checkout-payment'))
            @include('web-views.partials._mixed-provider-notice', ['cartProductIds' => $cart->where('is_checked', 1)->pluck('product_id')])
            <label class="lk-choice is-many is-plain lk-sums__terms">
                <input type="checkbox" class="payment-input-checkbox"><span class="lk-choice__mark" aria-hidden="true"></span>
                <span class="lk-choice__said"><span>{{ translate('i_agree_to_Your') }}
                    <a target="_blank" href="{{ businessPageUrl(slug: 'terms-and-conditions') }}">{{ translate('terms_and_condition') }}</a>
                    @foreach ($web_config['business_pages']->where('default_status', 1) as $businessPage)
                        @if ($businessPage['slug'] == 'privacy-policy' || $businessPage['slug'] == 'refund-policy')
                            <a target="_blank" href="{{ businessPageUrl(slug: $businessPage['slug']) }}">{{ translate(str_replace('-', '_', $businessPage['slug'])) }}</a>
                        @endif
                    @endforeach
                </span></span>
            </label>
        @endif

        <button type="button" class="lk-btn is-main is-wide proceed_to_next_button action-checkout-function {{ $cart->count() <= 0 ? 'custom-disabled' : '' }}" data-lk-say-what>{{ $goOn }}</button>
        <a class="lk-sums__on" href="{{ route('home') }}"><x-lk.icon name="chevron-start" size="17" :directional="true" />{{ translate('continue_shopping') }}</a>

        @php($company_reliability = getWebConfig(name: 'company_reliability'))
        {{-- Where the theme stands its own strip of promises around the basket, these would be the same words twice. --}}
        @if ($isInTheBasket && $company_reliability != null && !app(\App\Services\Theme\ShopScreenFrame::class)->stands(type: 'usp_strip', slug: 'shop-cart'))
            <ul class="lk-sums__promises">
                @foreach ($company_reliability as $key => $value)
                    @if ($value['status'] == 1 && !empty($value['title']))
                        <li><img alt="" width="26" height="26" loading="lazy" decoding="async" src="{{ getStorageImages(path: imagePathProcessing(imageData: $value['image'], path: 'company-reliability'), type: 'source', source: theme_asset(path: 'public/assets/front-end/img') . '/' . $value['item'] . '.png') }}">{{ translate($value['title']) }}</li>
                    @endif
                @endforeach
            </ul>
        @endif
    </div>
</aside>

{{-- On a phone the sum and the next step stay under the thumb until the button of the page itself is in sight. --}}
<div class="lk-thumb bottom-sticky3 d-lg-none" data-lk-thumb>
    @if (str_contains(request()->url(), 'checkout-payment'))
        <label class="lk-choice is-many is-plain">
            <input type="checkbox" class="payment-input-checkbox"><span class="lk-choice__mark" aria-hidden="true"></span>
            <span class="lk-choice__said"><span>{{ translate('i_agree_to_Your') }}
                <a target="_blank" href="{{ businessPageUrl(slug: 'terms-and-conditions') }}">{{ translate('terms_and_condition') }}</a>
                @foreach ($web_config['business_pages']->where('default_status', 1) as $businessPage)
                    @if ($businessPage['slug'] == 'privacy-policy' || $businessPage['slug'] == 'refund-policy')
                        <a target="_blank" href="{{ businessPageUrl(slug: $businessPage['slug']) }}">{{ translate(str_replace('-', '_', $businessPage['slug'])) }}</a>
                    @endif
                @endforeach
            </span></span>
        </label>
    @endif
    <div class="lk-thumb__row">
        <span class="lk-thumb__sum"><small>{{ translate('total') }}</small><x-lk.price :now="$written" data-lk-sum="total" /></span>
        <button type="button" data-route="{{ Route::currentRouteName() }}" class="lk-btn is-main proceed_to_next_button action-checkout-function {{ $cart->count() <= 0 ? 'custom-disabled' : '' }}" data-lk-say-what>{{ $goOn }}</button>
    </div>
</div>

@push('script')
    <script>
        "use strict";
        $(document).ready(function() {
            orderSummaryStickyFunction()
        });
    </script>
@endpush
