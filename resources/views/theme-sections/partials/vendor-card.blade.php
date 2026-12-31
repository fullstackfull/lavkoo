{{-- The front of one shop for the vendor sections: its cover is the window, its mark the sign that hangs from it. Rating and product count come from the same ShopService the storefront's
     own /vendors page uses, so the two never disagree.
     Variants: `cards` and `rail` (window and sign), `compact` (a door plate, no window), `storefront` (larger, with the marketplace's own badge and a way in), `logos` (a sign and a name). --}}
@php
    $__variant = $variant ?? 'cards';
    $__shopUrl = \Illuminate\Support\Facades\Route::has('vendor-shop') && $shop->slug
        ? route('vendor-shop', ['slug' => $shop->slug])
        : route('products', ['seller_id' => $shop->seller_id]);
    $__closed = $closed ?? ($shop->is_vacation_mode_now ?? false) || ($shop->temporary_close ?? false);
    // The marketplace's own store is the one shop the platform vouches for. Nothing else earns a badge: an approved seller is one who may trade, not a verified one.
    $__official = ($shop->author_type ?? null) === 'admin';
@endphp
<a class="ml-vendor is-{{ $__variant }} {{ $__closed ? 'is-closed' : '' }}" href="{{ $__shopUrl }}">
    @if (!in_array($__variant, ['compact', 'logos'], true))
        <span class="ml-vendor__cover"><img {{ sizedPicture(getStorageImages(path: $shop->banner_full_url, type: 'shop-banner'), sizes: 'auto, (max-width: 767.98px) 100vw, 480px') }} alt="" width="480" height="240" loading="lazy" decoding="async"></span>
    @endif
    <span class="ml-vendor__logo"><img {{ sizedPicture(getStorageImages(path: $shop->image_full_url, type: 'shop'), sizes: '120px') }} alt="" width="120" height="120" loading="lazy" decoding="async"></span>
    <span class="ml-vendor__id">
        <b><bdi>{{ $shop->name }}</bdi></b>
        @if ($__official && $__variant === 'storefront')
            <span class="ml-vendor__badge"><x-lk.icon name="shield-check" size="16" /> {{ translate('official_store') }}</span>
        @endif
        @if (($stats ?? true) && $__variant !== 'logos')
            <span class="ml-vendor__stats">
                @if ($shop->average_rating > 0)
                    <span class="ml-stars"><span class="sr-only">{{ translate('rating') }}:</span><x-lk.icon name="star" size="14" /> {{ number_format($shop->average_rating, 1) }}</span>
                @endif
                <span>{{ translate('products') }}: {{ $shop->products_count }}</span>
            </span>
        @endif
        @if ($__closed)<span class="ml-vendor__closed">{{ translate('closed_now') }}</span>@endif
    </span>
    @if ($__variant === 'storefront')<span class="ml-vendor__visit">{{ translate('visit_store') }}</span>@endif
</a>
