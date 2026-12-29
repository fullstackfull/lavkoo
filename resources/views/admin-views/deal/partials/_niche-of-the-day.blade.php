{{-- The niche a deal of the day is made for: it takes the product and the title as they are chosen. Pass $deal, null for a new one. --}}
@php $product = $deal?->product; @endphp
<x-k.look :note="translate('the_product_shows_the_price_it_has_in_the_shop')">
    <div class="k-altar k-altar--made" data-k-niche>
        <span class="k-altar__arch"><img data-k-niche-picture src="{{ $product ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : '' }}" alt="" @if (!$product) hidden @endif></span>
        <span class="k-altar__told">{{ translate('deal_of_the_day') }}</span>
        <b class="k-altar__name" dir="auto" data-k-mirror="title" data-k-empty="{{ translate('the_name_of_the_deal') }}"></b>
        <span dir="auto" data-k-niche-name>{{ $product?->nameForItsReader() ?? translate($deal ? 'product_not_found' : 'no_product_chosen_yet') }}</span>
    </div>
</x-k.look>
