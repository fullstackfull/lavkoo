{{-- One shop as it stands in the street: its name over an awning, its picture in the window, its mark on the sign. Expects $vendorItem. --}}
@php($vendorItemType = $vendorItem['id'] == 0 ? 'inhouse' : 'vendor')
@php($__hasPhoto = is_array($vendorItem->banner_full_url) && ($vendorItem->banner_full_url['status'] ?? null) == 200)
@php($__shut = match (true) {
    (bool) checkVendorAbility(type: $vendorItemType, status: 'temporary_close', vendor: $vendorItem) => translate('Temporary_OFF'),
    (bool) checkVendorAbility(type: $vendorItemType, status: 'vacation_status', vendor: $vendorItem) => translate('closed_now'),
    default => null,
})
<a href="{{ route('vendor-shop', ['slug' => $vendorItem['slug']]) }}" @class(['lk-front', 'is-shut' => $__shut])>
    <span class="lk-front__name" dir="auto">{{ $vendorItem['name'] }}</span>
    <span class="lk-front__awning" aria-hidden="true"></span>
    <span class="lk-front__window">
        @if ($__hasPhoto)<img {{ sizedPicture(getStorageImages(path: $vendorItem->banner_full_url, type: 'shop-banner'), sizes: 'auto, (max-width: 767.98px) 100vw, 600px') }} alt="" width="600" height="375" loading="lazy" decoding="async">
        @else<span class="lk-front__bare"><x-lk.scene name="shelf" :height="150" /></span>@endif
        @if ($__shut)<span class="lk-front__shut">{{ $__shut }}</span>@endif
    </span>
    <span class="lk-front__sign"><img {{ sizedPicture(getStorageImages(path: $vendorItem->image_full_url, type: 'shop'), sizes: '80px') }} alt="" width="80" height="80" loading="lazy" decoding="async"></span>
    <span class="lk-front__step">
        @if ($vendorItem['review_count'] > 0)<x-lk.stars :value="number_format($vendorItem['average_rating'],1)" :count="$vendorItem['review_count']" />@else<span>{{ translate('new_shop_without_reviews_yet') }}</span>@endif
        <span>{{ translate('products') }}: <bdi>{{ $vendorItem['products_count'] }}</bdi></span>
    </span>
</a>
