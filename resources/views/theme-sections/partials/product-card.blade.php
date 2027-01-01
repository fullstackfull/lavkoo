{{-- The one card of a product: on every shelf of a composed page and, through <x-k.product-card>, in every list of the shop.

     Everything on it is real store data: the price and the saving come from the catalogue's own helper, the stars are the product's approved reviews, and the heart
     and the basket use the storefront's own flows — `.product-action-add-wishlist` and `.product-add-to-cart-button`, which custom.js listens for. A product that
     needs a choice (colour, size, any variation) opens the quick view instead of guessing a variant.

     $product, $addToCart, $wishlisted; a list adds $inList (its own words for the page and its class), $quickView, $aboveTheFold and $nameThePicture. --}}
@use('App\Services\Theme\Studio\PictureSizes')
@inject('__card', 'App\Services\Theme\ProductCard')
@inject('__glance', 'App\Services\ProductCards\CardsAtAGlance')
@php
    $__inList = $inList ?? false;
    $__first = $aboveTheFold ?? false;
    $__further = $__card->furtherPictures(product: $product);
    $__liked = in_array($product->id, $wishlisted ?? [], true);
    // In the small shop of somebody a product has its page in there.
    $__address = $product->address_inside ?? route('product', $product->slug);

    $__unitPrice = (float) $product->unit_price;
    $__price = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value');
    $__saved = max(0, $__unitPrice - (float) $__price);
    // Told as a share, computed from the two prices, so that a saving of a fixed amount reads the same way.
    $__off = $__unitPrice > 0 && $__saved > 0 ? (int) round($__saved / $__unitPrice * 100) : 0;
    $__shownPrice = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string');

    // Of a card with offers of several sellers the stars are those of all its offers.
    $__sellers = $__glance->of(productId: (int) $product->id);
    $__rating = $__sellers ? [$__sellers['rating'], $__sellers['reviews']] : getOverallRating($product->reviews);
    // A list that did not ask for the brands of its products does not ask for them one by one.
    $__brand = !$__inList || $product->relationLoaded('brand') ? $product->brand?->name : null;
    $__soldOut = $__card::isSoldOut(product: $product);
    $__photograph = getStorageImages(path: $product->thumbnail_full_url, type: 'product');
    $__drawn = '(max-width: 767.98px) 46vw, 300px';
@endphp
<article class="ml-card product-cart-option-container{{ $__inList ? ' product-single-hover' : '' }}">
    <div class="ml-card__media">
        @if ($__off > 0)
            <span class="ml-off"><bdi dir="ltr">-{{ $__off }}%</bdi></span>
        @endif
        @include('theme-sections.partials.product-signs', ['product' => $product])
        @if ($__soldOut)
            <span class="ml-soldout">{{ translate('out_of_stock') }}</span>
        @endif

        <button type="button" class="ml-fav product-action-add-wishlist {{ $__liked ? 'is-on' : '' }}"
                data-product-id="{{ $product->id }}" aria-pressed="{{ $__liked ? 'true' : 'false' }}"
                aria-label="{{ translate('add_to_wishlist') }}" data-lk-tip="{{ translate('add_to_wishlist') }}">
            <i class="fa {{ $__liked ? 'fa-heart' : 'fa-heart-o' }} wishlist_icon_{{ $product->id }}"></i>
        </button>
        @if ($quickView ?? false)
            <button type="button" class="ml-look stopPropagation action-product-quick-view" data-product-id="{{ $product->id }}"
                    aria-label="{{ translate('quick_view') }}" data-lk-tip="{{ translate('quick_view') }}"><x-lk.icon name="eye" /></button>
        @endif

        @if ($__first)
            @push('first_pictures')
                <link rel="preload" as="image" fetchpriority="high" href="{{ $__photograph }}" @if ($__choice = PictureSizes::of($__photograph)['srcset'] ?? '') imagesrcset="{{ $__choice }}" imagesizes="{{ $__drawn }}" @endif>
            @endpush
        @endif
        <a href="{{ $__address }}" class="ml-card__thumb{{ $__further ? ' lk-pictures' : '' }}" tabindex="-1" aria-hidden="true">
            <img {{ sizedPicture($__photograph, sizes: $__drawn) }} alt="{{ $product->name }}" width="300" height="300"
                 @if ($__first) fetchpriority="high" @else loading="lazy" @endif decoding="async">
            @include('theme-sections.partials.more-pictures', ['further' => $__further, 'drawn' => $__drawn])
        </a>
        @if ($__further)<span class="lk-pictures__line" style="--lk-of:{{ count($__further) + 1 }}" aria-hidden="true"></span>@endif
        @include('theme-sections.partials.shades', ['product' => $product])
    </div>

    <div class="ml-card__body{{ $__inList ? ' single-product-details' : '' }}">
        {{-- The line stands there without a word too: the round button reaches down beside it, and the names of a row begin on one height. --}}
        <div class="ml-card__line">
            @if ($__brand)<span class="ml-brandline">{{ $__brand }}</span>@endif
            @if ($__rating[0] > 0)
                <span class="ml-stars"><span class="visually-hidden sr-only">{{ translate('rating') }}:</span><x-lk.icon name="star" size="14" /> {{ $__rating[0] }} <small>({{ $__sellers ? $__sellers['reviews'] : count($product->reviews ?? []) }})</small></span>
            @endif
        </div>

        <h3 class="ml-name"><a href="{{ $__address }}">{{ $product->name }}</a></h3>

        @include('theme-sections.partials.shade-picker', ['product' => $product])

        <x-lk.price :now="$__shownPrice" :before="$__saved > 0 ? webCurrencyConverter(amount: $__unitPrice) : null" :class="mb_strlen($__shownPrice) > 12 ? 'ml-price is-long' : 'ml-price'" />

        @if ($__sellers)
            <a class="ml-sellers" href="{{ $__address }}#other-sellers" data-lk-sellers="{{ $__sellers['sellers'] }}">{{ strtr(translate('sold_by_:sellers'), [':sellers' => countOf(of: 'seller', count: $__sellers['sellers'])]) }}</a>
        @endif

        @if ($addToCart ?? false)
            @include('theme-sections.partials.cart-button', ['product' => $product])
        @endif
    </div>
</article>
