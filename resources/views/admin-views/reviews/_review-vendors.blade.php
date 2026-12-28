{{-- The shops a filter offers, each with what its goods are given. A press on one is read by search-product.js. --}}
@if(count($shopList) > 0)
    @foreach($shopList as $shop)
        <button type="button" class="select-vendor-item k-seek__shop" data-id="{{ $shop['seller_id'] }}">
            <img src="{{ getStorageImages(path: $shop?->image_full_url , type: 'backend-basic') }}" alt="" width="40" height="40" loading="lazy">
            <span class="vendor-id" hidden>{{ $shop['seller_id'] }}</span>
            <b class="vendor-name" dir="auto">{{ $shop?->name }}</b>
            <span class="k-seek__given">
                @include('admin-views.reviews.partials._stars', ['rating' => $shop->average_rating ?? 0])
                <small><span class="k-num">{{ number_format($shop->review_count ?? 0) }}</span> {{ translate('reviews') }}</small>
            </span>
        </button>
    @endforeach
@else
    <p class="k-seek__none">{{ translate('no_vendor_found') }}</p>
@endif
