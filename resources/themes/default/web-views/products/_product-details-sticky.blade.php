{{-- The bar at the foot while the two buttons of the page are out of sight: what is chosen, what it comes to, and into the basket. What it comes in opens above it. --}}
@php
    $__kindsOf = app(\App\Services\Theme\ProductChoices::class);
    $__hasKinds = $productDetails->variation && count(json_decode($productDetails->variation)) > 0;
@endphp
<div @class(['product-details-sticky product-details-sticky-section', 'multi-variation-product' => $__hasKinds])>
    <div class="container product-cart-option-container">
        <form class="add-to-cart-sticky-form addToCartDynamicForm">
            @csrf
            <input type="hidden" name="id" value="{{ $productDetails->id }}">
            <input type="hidden" name="position" value="bottom">
            <div class="product-details-sticky-top" id="lk-bar-kinds">
                @include('web-views.products.partials._kinds', ['product' => $productDetails, 'at' => 'sticky-', 'listsShades' => $__kindsOf->listsShades(product: $productDetails), 'pricesOptions' => false])
            </div>

            <div class="product-details-sticky-bottom">
                <img class="lk-bar__picture" {{ sizedPicture(getStorageImages(path: $productDetails->thumbnail_full_url, type: 'product'), sizes: '54px') }} alt="" width="54" height="54" loading="lazy">
                <div class="lk-bar__what">
                    <b class="lk-bar__name" dir="auto">{{ $productDetails->name }}</b>
                    @if ($__hasKinds)
                        <button type="button" class="product-details-sticky-collapse-btn" aria-controls="lk-bar-kinds" aria-expanded="false" aria-label="{{ translate('choose_options') }}"><bdi class="product-generated-variation-text"></bdi><x-lk.icon name="chevron-up" size="16" /></button>
                    @endif
                    <span class="lk-bar__each">
                        {!! getPriceRangeWithDiscount(product: $productDetails) !!}
                        <span class="discounted-badge-element {{ getProductPriceByType(product: $productDetails, type: 'discount', result: 'value') > 0 ? '' : 'd-none' }}"><bdi dir="ltr" class="discounted_badge">- {{ $initialProductConfig['discount'] }}</bdi></span>
                    </span>
                </div>
                <x-lk.price class="lk-bar__sum" written="product-bottom-section-price" :now="webCurrencyConverter(amount: $initialProductConfig['price'])" />
                @include('web-views.products.partials._quantity', ['product' => $productDetails])

                @if (($product->added_by == 'admin' && (checkVendorAbility(type: 'inhouse', status: 'temporary_close') || checkVendorAbility(type: 'inhouse', status: 'vacation_status'))) || ($product->added_by == 'seller' && (checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $product->seller->shop) || checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $product->seller->shop))))
                    <p class="lk-bar__shut" role="alert">{{ translate('you_cannot_add_product_to_cart_from_this_shop_for_now') }}</p>
                @else
                    @include('web-views.products.partials._take', ['product' => $productDetails, 'form' => '.add-to-cart-sticky-form', 'isShut' => false])
                @endif
            </div>
        </form>
    </div>
</div>
