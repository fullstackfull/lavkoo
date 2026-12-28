{{-- The products of a featured deal on their board. Pass $deal (loaded by DealsByTheirDays::withWhatStandsInThem), null for a new one. --}}
<span class="k-board">
    @if ($deal?->active_products_count)
        @foreach ($deal->activeProducts as $member)
            <img src="{{ getStorageImages(path: $member->product->thumbnail_full_url, type: 'backend-product') }}" alt="{{ $member->product['name'] }}" title="{{ $member->product['name'] }}" loading="lazy">
        @endforeach
        @if ($deal->active_products_count > $deal->activeProducts->count())<span class="k-num">+{{ $deal->active_products_count - $deal->activeProducts->count() }}</span>@endif
    @else
        <i aria-hidden="true"></i><i aria-hidden="true"></i><i aria-hidden="true"></i>
        <small>{{ translate($deal ? 'no_product_stands_in_it_yet' : 'the_products_come_after_it_is_made') }}</small>
    @endif
</span>
