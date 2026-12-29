@php($loved = collect($topRatedProducts ?? [])->filter(static fn (mixed $product): bool => isset($product['id'])))
<section class="k-pane k-loved">
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('Most_Rated_Products') }}</h2>
        @if ($loved->isNotEmpty())<a class="k-round k-pane__more" href="{{ route('vendor.products.list', ['type' => 'all', 'filter_sort_by' => 'most-favorite']) }}" aria-label="{{ translate('View_All') }}" data-k-tip="{{ translate('View_All') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>@endif
    </header>
    @if ($loved->isEmpty())
        <x-k.empty scene="star" :title="translate('no_stars_yet')" />
    @else
        <ol class="k-loved__goods">
            @foreach ($loved as $product)
                <li><a href="{{ route('vendor.products.view', [$product['id']]) }}">
                    <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="56" loading="lazy">
                    <span><bdi>{{ $product['name'] ?? translate('not_exist') }}</bdi><small>{{ translate('reviews') }}: <span class="k-num">{{ (int) $product['reviews_count'] }}</span></small></span>
                    <span class="k-stars" style="--k-part: {{ round(min(5, (float) $product['ratings_average']) * 20) }}%" role="img" aria-label="{{ round($product['ratings_average'], 2) }} / 5"></span>
                    <b class="k-num" aria-hidden="true">{{ round($product['ratings_average'], 2) }}</b>
                </a></li>
            @endforeach
        </ol>
    @endif
</section>
