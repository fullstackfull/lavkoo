@use('App\Services\Catalog\FilmOfAProduct')
{{-- How it looks where people search, and what is still missing for it to be found and sold. --}}
@php
    $metaTitle = $product?->seoInfo?->title ?? $product->meta_title;
    $metaWords = $product?->seoInfo?->description ?? $product->meta_description;
    $hasMetaImage = $product?->seoInfo?->image_full_url['path'] || $product->meta_image_full_url['path'];
    $steps = [
        [translate('more_than_one_photograph'), count($photographs) > 1],
        [translate('words_about_the_product'), trim(strip_tags((string) $product['details'])) !== ''],
        [translate('a_name_in_every_language'), collect($languages)->every(static fn (string $language): bool => $language === $defaultLanguage || filled($written[$language]['name'] ?? null))],
        [translate('meta_Title'), filled($metaTitle)],
        [translate('meta_description'), filled($metaWords)],
        [translate('meta_image'), (bool) $hasMetaImage],
        [translate('product_video'), filled($product['video_url'])],
    ];
    $film = FilmOfAProduct::addressOf($product['video_url']);
    $missing = count(array_filter($steps, static fn (array $step): bool => !$step[1]));
@endphp
<section class="k-found" aria-label="{{ translate('to_be_found_and_sold') }}">
    <h2 class="k-title">{{ translate('to_be_found_and_sold') }}@if ($missing > 0) <span>{{ translate('still_missing') }}: <b class="k-num">{{ $missing }}</b></span>@endif</h2>

    <div class="k-found__card">
        <div>
            <strong dir="auto">{{ $metaTitle ?? translate('meta_title_not_found') }}</strong>
            <p dir="auto">{{ $metaWords ?? translate('meta_description_not_found') }}</p>
        </div>
        @if ($product?->seoInfo?->image_full_url['path'] || $product->meta_image_full_url['path'])
            @php $metaImage = getStorageImages(path: $product?->seoInfo?->image_full_url['path'] ? $product?->seoInfo?->image_full_url : $product->meta_image_full_url, type: 'backend-product'); @endphp
            <a href="{{ $metaImage }}" data-lightbox="meta-thumbnail"><img src="{{ $metaImage }}" alt="{{ translate('meta_image') }}" width="92" height="76" loading="lazy"></a>
        @endif
    </div>

    <ul class="k-found__steps">
        @foreach ($steps as [$step, $isThere])
            <li @class(['is-there' => $isThere])><i aria-hidden="true">@if ($isThere)<x-k.icon name="check" :size="13" />@endif</i>{{ $step }}</li>
        @endforeach
    </ul>

    @if ($film)
        <a class="k-found__film" href="#video-view-modal" data-bs-toggle="modal"><span class="k-round"><x-k.icon name="play" :size="17" /></span><span>{{ $product['video_provider'] . ' ' . translate('video_link') }}</span></a>
        <a class="k-found__link" dir="ltr" href="{{ $film }}" target="_blank" rel="noopener">{{ $film }}</a>
    @elseif ($product['video_url'])
        <p class="k-note">{{ translate('the_address_of_the_film_is_no_youtube_film') }}: <bdi dir="ltr">{{ $product['video_url'] }}</bdi></p>
    @endif
</section>
