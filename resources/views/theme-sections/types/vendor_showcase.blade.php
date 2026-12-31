{{-- One shop, featured: its window over the whole width, its sign and what its buyers rate it, and what it sells right now. --}}
@php
    $shop = $vendorShowcase['shop'];
    $shopProducts = $vendorShowcase['products'];
    $shopRail = ($s['style'] ?? 'rail') !== 'grid';
    $shopRailId = 'ml-shop-' . ($__section['id'] ?? $loop->index);
    $shopUrl = \Illuminate\Support\Facades\Route::has('vendor-shop') && $shop->slug
        ? route('vendor-shop', ['slug' => $shop->slug])
        : route('products', ['seller_id' => $shop->seller_id]);
@endphp
<div class="ml-shop {{ ($s['cover'] ?? true) ? '' : 'has-no-window' }} ml-reveal">
    @if ($s['cover'] ?? true)
        <a class="ml-shop__cover" href="{{ $shopUrl }}" tabindex="-1" aria-hidden="true"><img {{ sizedPicture(getStorageImages(path: $shop->banner_full_url, type: 'shop-banner'), sizes: 'auto, (max-width: 767.98px) 100vw, 1280px') }} alt="" width="1280" height="360" loading="lazy" decoding="async"></a>
    @endif
    <div class="ml-shop__bar">
        <a class="ml-shop__logo" href="{{ $shopUrl }}" tabindex="-1" aria-hidden="true"><img {{ sizedPicture(getStorageImages(path: $shop->image_full_url, type: 'shop'), sizes: '120px') }} alt="" width="120" height="120" loading="lazy" decoding="async"></a>
        <div class="ml-shop__id">
            @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            <h3><bdi>{{ $s['title'] ?: $shop->name }}</bdi></h3>
            @if ($s['stats'] ?? true)
                <div class="ml-vendor__stats">
                    @if ($shop->average_rating > 0)
                        <span class="ml-stars"><span class="sr-only">{{ translate('rating') }}:</span><x-lk.icon name="star" size="15" /> {{ number_format($shop->average_rating, 1) }} <small>({{ $shop->review_count }})</small></span>
                    @endif
                    <span>{{ translate('products') }}: {{ $shop->products_count }}</span>
                    @if ($shop->is_vacation_mode_now ?? false)<span class="ml-vendor__closed">{{ translate('closed_now') }}</span>@endif
                </div>
            @endif
        </div>
        @if ($s['view_all'] ?? true)<a class="ml-btn ml-shop__visit" href="{{ $shopUrl }}">{{ translate('visit_store') }}</a>@endif
        @if ($shopRail && $shopProducts->isNotEmpty())
            <div class="ml-rail-btns">
                <button type="button" class="ml-rail-btn" data-ml-rail="{{ $shopRailId }}" data-dir="-1" aria-label="{{ translate('previous') }}"><x-lk.icon name="chevron-start" /></button>
                <button type="button" class="ml-rail-btn" data-ml-rail="{{ $shopRailId }}" data-dir="1" aria-label="{{ translate('next') }}"><x-lk.icon name="chevron-end" /></button>
            </div>
        @endif
    </div>
</div>
@if ($shopProducts->isNotEmpty())
    @include('theme-sections.partials.shelf', ['rail' => $shopRail, 'id' => $shopRailId, 'products' => $shopProducts])
@endif
