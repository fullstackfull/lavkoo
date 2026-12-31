@php
    $overallRating = getOverallRating($product?->reviews);
    $shades = json_decode($product->colors ?? '[]') ?: [];
    $chosenColor = in_array(request('color'), $shades, true) ? request('color') : ($shades[0] ?? null);
@endphp
<x-lk.area name="product" here />
{{-- The page of the product in small: the same stage, the same sheet. --}}
<div class="modal-body lk-quick product-cart-option-container">
    <button class="lk-window__shut close-quick-view-modal" type="button" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
    <div class="lk-item__pictures" data-lk-scheme="dark">
        @include('web-views.products.partials._gallery', ['at' => 'quick-', 'isKept' => $wishlist_status == 1])
    </div>
    <div class="lk-item__buy">
        @include('web-views.products.partials._about', ['at' => 'quick-'])
        <form class="addToCartDynamicForm add-to-cart-details-form lk-buy">
            @csrf
            <input type="hidden" name="id" value="{{ $product->id }}">
            @include('web-views.products.partials._cost')
            @include('web-views.products.partials._kinds', ['at' => 'quick-', 'listsShades' => false, 'pricesOptions' => false])
            <script type="application/json" data-lk-told>@json(app(\App\Services\Theme\ProductChoices::class)->toTell(product: $product))</script>
            <div class="lk-buy__many">
                @include('web-views.products.partials._quantity')
                <p class="product-details-chosen-price-section"><span>{{ translate('total_price') }}</span> <x-lk.price written="product-details-chosen-price-amount" :now="webCurrencyConverter(amount: $initialProductConfig['total_quantity_price'])" /></p>
            </div>
            @include('web-views.products.partials._take', [
                'form' => '#quick-view .add-to-cart-details-form',
                'isShut' => ($product->added_by == 'admin' && (checkVendorAbility(type: 'inhouse', status: 'temporary_close') || checkVendorAbility(type: 'inhouse', status: 'vacation_status'))) || ($product->added_by == 'seller' && (checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $product->seller->shop) || checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $product->seller->shop))),
            ])
            @include('web-views.products.partials._shut-shop')
        </form>
        <a class="lk-btn is-text" href="{{ route('product', $product->slug) }}">{{ translate('view_details') }}</a>
    </div>
    @include('web-views.products.partials._share', ['at' => 'quick-'])
</div>

<script>
    "use strict";
    productQuickViewFunctionalityInitialize();

    function initSliderWithZoom() {
        showPhotographs("#quick-view .quickviewSlider2", "#quick-view .quickviewSliderThumb2", "#quick-view .swiper-quickview-button-next", "#quick-view .swiper-quickview-button-prev");
    }

    (document.querySelector('#quick-view .lk-show.has-many') ? window.lkNeeds('swiper') : Promise.resolve()).then(initSliderWithZoom);
</script>
