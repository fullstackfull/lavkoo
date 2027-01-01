@extends('layouts.front-end.app')

@php
    $titleInASearch = \App\Services\Seo\WrittenForAPage::titleOf(shown: $product, row: $productDetailsMeta, inColumn: 'name');
    $titleInASearch = isset($smallShop) ? $titleInASearch . ' | ' . $smallShop['card']['name'] : $titleInASearch;
@endphp

@section('title', $titleInASearch)

@push('begins_at_night')
1
@endpush

@push('css_or_js')
    @include(VIEW_FILE_NAMES['product_seo_meta_content_partials'], ['metaContentData' => $productDetailsMeta, 'productDetails' => $product])

    {{-- Adds the canonical, hreflang and Product structured data the partial above does not emit.
         Separate include so nothing already written there is duplicated. --}}
    @include('seo.product-supplement', ['productDetails' => $product])
@endpush

@section('content')
    <x-lk.area name="product" script />
@isset($smallShop)
    <x-lk.area name="people" />
    <x-lk.area name="storefront" script />
@endisset
    @php
        $__choices = app(\App\Services\Theme\ProductChoices::class);
        $__arrangement = app(\App\Services\Theme\ShopScreenFrame::class)->arrangementOf(request: request());
        $__listsShades = $__choices->listsShades(product: $product);
        $__pricesOptions = $__choices->pricesOptions(product: $product);
        $__category = $product?->category;
    @endphp
    <div class="lk-product">
        <div class="lk-product__night" data-lk-scheme="dark" data-lk-begins-at-night aria-hidden="true"></div>
        <div class="container">
@isset($smallShop)
            <p class="lk-product__way lk-own-back" data-lk-scheme="dark"><a href="{{ $smallShop['home'] }}"><x-lk.icon name="chevron-start" size="18" directional />{{ translate('back_to_the_shop_of') }} <bdi>{{ $smallShop['card']['name'] }}</bdi></a></p>
@else
            <x-lk.trail class="lk-product__way" data-lk-scheme="dark" :to="($__category?->slug ? [$__category->name => route('category-products', ['slug' => $__category->slug])] : []) + [$product->name => null]" />
@endisset
            <div class="lk-item">
                <div class="lk-item__pictures" data-lk-scheme="dark">
                    @include('web-views.products.partials._gallery', ['at' => '', 'isKept' => $wishlistStatus == 1])
                </div>

                <div class="lk-item__buy product-cart-option-container">
                    @include('web-views.products.partials._buy')
                </div>

                <div class="lk-item__read">
@isset($smallShop['says'])
                    <figure class="lk-own-says">@include('web-views.profiles._picture', ['class' => 'lk-pc__face', 'width' => 64, 'height' => 64, 'card' => $smallShop['card']])<div><figcaption><bdi>{{ $smallShop['card']['name'] }}</bdi></figcaption><blockquote dir="auto">{{ $smallShop['says'] }}</blockquote></div></figure>
@endisset
                    @includeUnless(isset($smallShop), 'web-views.products._bought-together', ['product' => $product, 'arrangement' => $__arrangement])
                    @if (count($relatedProducts) > 0 && ($__arrangement['related_products'] ?? 'theme') === 'compact' && empty($smallShop))
                        @include('web-views.products.partials._related-low', ['products' => $relatedProducts])
                    @endif
                    @includeWhen(empty($smallShop) && app(\App\Services\Profiles\ProfileSystem::class)->isShownOn('web'), 'web-views.profiles._chosen-by')
                    @include('web-views.products.partials._shop')
                    @includeWhen(isset($otherSellers) && empty($smallShop), 'web-views.products.partials._other-sellers', ['card' => $otherSellers ?? null])
                    @include('web-views.products.partials._words')
                </div>
            </div>

            @if (count($moreProductFromSeller) > 0)
                <section class="lk-item__more" aria-labelledby="more-from-the-store">
                    <header class="lk-row-head">
                        <h2 id="more-from-the-store">@if (getWebConfig(name: 'business_mode') == 'multi') {{ translate('more_from_the_store') }} @else {{ translate('you_may_also_like') }} @endif</h2>
                        @if ($product->added_by == 'seller' && isset($product->seller->shop))
                            <a href="{{ route('vendor-shop', ['slug' => $product->seller->shop->slug]) }}">{{ translate('view_all') }}</a>
                        @else
                            <a href="{{ route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]) }}">{{ translate('view_all') }}</a>
                        @endif
                    </header>
                    <div class="lk-low-line" tabindex="0" role="group" aria-labelledby="more-from-the-store">
                        @foreach ($moreProductFromSeller as $item)
                            @include('web-views.partials._seller-products-product-details', ['product' => $item, 'decimal_point_settings' => $decimalPointSettings])
                        @endforeach
                    </div>
                </section>
            @endif

            @if (count($relatedProducts) > 0 && (isset($smallShop) || ($__arrangement['related_products'] ?? 'theme') !== 'compact'))
                <section class="lk-item__like" @includeUnless(isset($smallShop), 'system-partials._counted-part', ['part' => 'similar-products']) aria-labelledby="similar-products">
                    <header class="lk-row-head">
                        <h2 id="similar-products">{{ isset($smallShop) ? translate('more_from_this_small_shop') : translate('similar_products') }}</h2>
                        @if (isset($smallShop))
                            <a href="{{ $smallShop['home'] }}">{{ translate('view_all') }}</a>
                        @elseif (!empty($product?->category?->slug))
                            <a href="{{ route('category-products', ['slug' => $product?->category?->slug]) }}">{{ translate('view_all') }}</a>
                        @endif
                    </header>
                    <div class="lk-item__cards">
                        @foreach ($relatedProducts as $relatedProduct)
                            <div>@include('web-views.partials._inline-single-product-without-eye', ['product' => $relatedProduct, 'decimal_point_settings' => $decimalPointSettings])</div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </div>

    @include('web-views.products._product-details-sticky', ['productDetails' => $product])
    @if ($__listsShades)
        @include('web-views.products.partials._shades-to-choose', ['shades' => $__choices->shades(product: $product)])
    @endif
    @if ($__listsShades || $__pricesOptions)
        <script type="application/json" id="lk-choices">@json($__choices->toTell(product: $product))</script>
    @endif

    <dialog class="lk-photos" id="lk-photos" data-lk-scheme="dark" aria-label="{{ $product->name }}">
        <p class="lk-photos__count"><bdi dir="ltr"></bdi></p>
        <x-lk.button kind="round" icon="close" :label="translate('close')" data-lk-shut />
        <div class="lk-photos__line"><div class="swiper-wrapper"></div></div>
        <button type="button" class="lk-show__way is-before" aria-label="{{ translate('previous_photo') }}"><x-lk.icon name="chevron-start" directional /></button>
        <button type="button" class="lk-show__way is-after" aria-label="{{ translate('next_photo') }}"><x-lk.icon name="chevron-end" directional /></button>
    </dialog>
    @include('web-views.products.partials._share', ['at' => ''])
    <div class="modal fade" id="show-modal-view" tabindex="-1" role="dialog" aria-label="{{ translate('photo') }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content lk-instant">
                <button type="button" class="lk-window__shut" data-dismiss="modal" aria-label="{{ translate('close') }}"><x-lk.icon name="close" /></button>
                <img id="attachment-view" src="" alt="{{ translate('photo') }}">
            </div>
        </div>
    </div>

    @if ($product?->preview_file_full_url['path'])
        @include('web-views.partials._product-preview-modal', ['previewFileInfo' => $previewFileInfo])
    @endif

    @include('layouts.front-end.partials.modal._chatting', ['seller' => $product->seller, 'user_type' => $product->added_by])

    <span id="route-review-list-product" data-url="{{ route('review-list-product') }}"></span>
    <span id="products-details-page-data" data-id="{{ $product['id'] }}"></span>
    <span id="all-msg-container" data-afterextend="{{ translate('see_less') }}" data-seemore="{{ translate('see_more') }}"></span>
@endsection

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/product-details.js') }}"></script>
    @php($shareThisPropertyId = getWebConfig(name: 'sharethis_property_id'))
    @if ($shareThisPropertyId && !app(\App\Services\Analytics\Support\PrivacyGate::class)->keepsTagsBack(request()))
        {{-- Loaded only when the store configured its own ShareThis property —
             the stock template shipped the demo property id, sending every
             store's share analytics to the demo account. A company that learns
             who looked: it waits for the yes like every other tag. --}}
        <template data-consent-tags><script type="text/javascript" async="async"
                src="https://platform-api.sharethis.com/js/sharethis.js#property={{ $shareThisPropertyId }}&product=sticky-share-buttons"></script></template>
    @endif
@endpush
