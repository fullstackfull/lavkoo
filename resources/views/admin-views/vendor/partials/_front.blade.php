{{-- The front of a shop: its name on the sign, its banner in the window, its logo in the door. Expects `seller`; `href` makes it a link. --}}
@php
    use App\Services\Vendor\ShopsByTheirDoor;

    $shop = $seller->shop;
    $banner = data_get($shop?->banner_full_url, 'status') == 200 ? getStorageImages(path: $shop->banner_full_url, type: 'shop-banner') : null;
    $logo = data_get($shop?->image_full_url, 'status') == 200 ? getStorageImages(path: $shop->image_full_url, type: 'backend-basic') : null;
    $standsAs = ShopsByTheirDoor::of(seller: $seller) ?? 'open';
@endphp
<{{ isset($href) ? 'a' : 'div' }} class="k-front is-{{ $standsAs }}" data-k-cloth="{{ $seller->id % 4 }}" @isset($href) href="{{ $href }}" @endisset>
    <span class="k-front__sign" dir="auto">{{ $shop?->name ?? translate('shop_not_found') }}</span>
    <span class="k-front__cloth" aria-hidden="true"></span>
    <span class="k-front__house">
        <span class="k-front__window" aria-hidden="true">@if ($banner)<img src="{{ $banner }}" alt="" loading="lazy">@endif<i></i></span>
        <span class="k-front__door" aria-hidden="true">@if ($logo)<img src="{{ $logo }}" alt="" loading="lazy">@else<x-k.icon name="store" :size="22" />@endif</span>
        <span class="k-front__card">@include('admin-views.vendor.partials._door')</span>
    </span>
</{{ isset($href) ? 'a' : 'div' }}>
