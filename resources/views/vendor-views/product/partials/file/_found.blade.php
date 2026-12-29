@use('App\Services\Catalog\FilmOfAProduct')
{{-- What would help it to be found and bought, as a short list for the shop to work off, and how it looks where people search. --}}
@php
    $metaTitle = $product?->seoInfo?->title ?? $product->meta_title;
    $metaWords = $product?->seoInfo?->description ?? $product->meta_description;
    $metaImageOfIt = $product?->seoInfo?->image_full_url['path'] ? $product?->seoInfo?->image_full_url : ($product->meta_image_full_url['path'] ? $product->meta_image_full_url : null);
    $film = FilmOfAProduct::addressOf($product['video_url']);
    $missing = array_keys(array_filter([
        translate('more_than_one_photograph') => count($photographs) < 2,
        translate('words_about_the_product') => trim(strip_tags((string) $product['details'])) === '',
        translate('a_name_in_every_language') => collect($languages)->contains(static fn (string $language): bool => $language !== $defaultLanguage && blank($written[$language]['name'] ?? null)),
        translate('meta_Title') => blank($metaTitle),
        translate('meta_description') => blank($metaWords),
        translate('meta_image') => $metaImageOfIt === null,
        translate('product_video') => blank($product['video_url']),
    ]));
@endphp
<section class="k-found" aria-label="{{ translate('what_would_help_it_sell') }}">
    <h2 class="k-title">{{ translate('what_would_help_it_sell') }}</h2>
    @if ($missing)
        <ul class="k-wants">
            @foreach ($missing as $step)<li><a href="{{ route('vendor.products.update', [$product['id']]) }}"><i aria-hidden="true"><x-k.icon name="plus" :size="13" /></i>{{ $step }}</a></li>@endforeach
        </ul>
    @else
        <p class="k-wants__none"><x-k.icon name="check" :size="17" /> {{ translate('nothing_is_missing_from_it') }}</p>
    @endif

    <h3 class="k-file__tags">{{ translate('as_it_is_found_in_a_search') }}</h3>
    <div class="k-found__card">
        <div>
            <strong dir="auto">{{ $metaTitle ?: $product['name'] }}</strong>
            <p dir="auto">{{ $metaWords ?: translate('meta_description_not_found') }}</p>
        </div>
        @if ($metaImageOfIt)
            <a href="{{ getStorageImages(path: $metaImageOfIt, type: 'backend-basic') }}" data-lightbox="meta-thumbnail"><img src="{{ getStorageImages(path: $metaImageOfIt, type: 'backend-basic') }}" alt="{{ translate('meta_image') }}" width="92" height="76" loading="lazy"></a>
        @endif
    </div>

    @if ($film)
        <a class="k-found__film" href="#video-view-modal" data-toggle="modal"><span class="k-round"><x-k.icon name="play" :size="17" /></span><span>{{ $product['video_provider'] . ' ' . translate('video_link') }}</span></a>
        <a class="k-found__link" dir="ltr" href="{{ $film }}" target="_blank" rel="noopener">{{ $film }}</a>
    @elseif ($product['video_url'])
        <p class="k-note">{{ translate('the_address_of_the_film_is_no_youtube_film') }}: <bdi dir="ltr">{{ $product['video_url'] }}</bdi></p>
    @endif
</section>
