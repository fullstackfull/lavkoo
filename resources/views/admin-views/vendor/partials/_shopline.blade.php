{{-- Whose file this is, at the head of every part but the first, and the way to the other parts. Expects `seller`, `part`. --}}
@php use App\Services\Vendor\ShopsByTheirDoor; @endphp
<header class="k-shopline">
    <a class="k-round" href="{{ route('admin.vendors.vendor-list') }}" aria-label="{{ translate('vendor_List') }}" data-k-tip="{{ translate('vendor_List') }}"><x-k.icon name="chevron-start" :directional="true" /></a>
    <a class="k-shopline__who" href="{{ route('admin.vendors.view', $seller['id']) }}">
        <x-k.avatar class="k-arch" :name="$seller->shop?->name" :src="data_get($seller->shop?->image_full_url, 'status') == 200 ? getStorageImages(path: $seller->shop->image_full_url, type: 'backend-basic') : null" />
        <span><bdi>{{ $seller->shop?->name ?? translate('shop_not_found') }}</bdi><i class="k-door is-{{ ShopsByTheirDoor::of(seller: $seller) }}">@include('admin-views.vendor.partials._door')</i></span>
    </a>
    @include('admin-views.vendor.partials._ways')
    @if ($seller->status=="pending")
        <div class="k-shopline__do">@include('admin-views.vendor.partials._decide')</div>
    @endif
</header>
