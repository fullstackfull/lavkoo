{{-- The shops that may still get a stall. A touch gives it to them. --}}
@forelse($allVendorList as $vendor)
    <div class="select-clearance-vendor-item select-product-item" data-id="{{ $vendor['id'] }}" role="button" tabindex="0">
        <img src="{{ getStorageImages(path:$vendor?->shop?->image_full_url , type: 'backend-basic') }}" alt="">
        <div class="media-body">
            <input type="hidden" id="shop-id{{ $vendor['id'] }}" value="{{ $vendor?->shop?->id }}">
            <b class="product-name" dir="auto">{{$vendor?->shop?->name}}</b>
            <span class="k-offered__said">
                <span>{{ translate('last_pieces') }}: <span class="k-num">{{$vendor->products_count}}</span></span>
                <span>{{ translate('rating') }}: <span class="k-num">{{round($vendor->average_rating,1)}}</span></span>
                <span>{{ translate('reviews') }}: <span class="k-num">{{$vendor->review_count}}</span></span>
            </span>
        </div>
    </div>
@empty
    <p class="k-offered__none">{{ translate('no_shop_is_waiting_for_a_place') }}</p>
@endforelse
