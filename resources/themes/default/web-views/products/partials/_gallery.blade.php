{{-- The stage of a product: its photograph in a lit niche on a plinth, the others in small niches beside it. The page and the small window over a list show the same one. `at` tells them apart. --}}
@php
    $images = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0) ? $product->color_images_full_url : $product->images_full_url;
    $photographs = array_map(static fn (array $photo): array => [
        'path' => getStorageImages(path: $photo['image_name'] ?? $photo, type: 'backend-product'),
        'shade' => $photo['color'] ?? '',
    ], array_values($images));
    $opening = (int) array_search(ltrim((string) ($chosenColor ?? ''), '#'), array_column($photographs, 'shade'), true);
    $isGone = $product->product_type === 'physical' && $product->current_stock <= 0;
    $isPage = $at === '';
    $many = count($photographs) > 1;
@endphp
<div @class(['lk-show', 'is-gone' => $isGone, 'has-many' => $many]) data-lk-show data-opening="{{ $opening }}">
    <span class="lk-show__light" aria-hidden="true"></span>
    <div class="lk-show__niche">
        <div class="swiper-container quickviewSlider2">
            <div class="swiper-wrapper">
                @foreach ($photographs as $photograph)
                    <div class="swiper-slide" data-color="{{ $photograph['shade'] }}">
                        <div class="easyzoom easyzoom--overlay">
                            <a href="{{ $photograph['path'] }}" aria-label="{{ translate($isPage ? 'enlarge_the_photo' : 'photo') }} {{ $loop->iteration }}">
                                <img src="{{ $photograph['path'] }}" alt="{{ $product->name }}" width="800" height="800" @if ($loop->first) fetchpriority="high" @else loading="lazy" @endif>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
            <span class="lk-show__off"><bdi dir="ltr">-{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</bdi></span>
        @endif
        @if ($isPage && $product?->preview_file_full_url['path'])
            <button type="button" class="lk-show__preview product-preview-modal-text" data-toggle="modal" data-target="#product-preview-modal"><x-lk.icon name="play" size="18" />{{ translate('See_Preview') }}</button>
        @endif
        @if ($many)
            <span class="lk-show__count"><bdi dir="ltr"><b data-lk-photo-now>{{ $opening + 1 }}</b> / {{ count($photographs) }}</bdi></span>
        @endif
        <button type="button" class="lk-show__way is-before swiper-button-prev swiper-quickview-button-prev" aria-label="{{ translate('previous_photo') }}" @if (!$many) hidden @endif><x-lk.icon name="chevron-start" directional /></button>
        <button type="button" class="lk-show__way is-after swiper-button-next swiper-quickview-button-next" aria-label="{{ translate('next_photo') }}" @if (!$many) hidden @endif><x-lk.icon name="chevron-end" directional /></button>
    </div>
    <span class="lk-show__plinth" aria-hidden="true"></span>
    <div class="lk-show__row" @if (!$many) hidden @endif>
        <div class="quickviewSliderThumb2 swiper-container">
            <div class="swiper-wrapper">
                @foreach ($photographs as $photograph)
                    <div class="swiper-slide">
                        <button type="button" data-lk-photo="{{ $loop->index }}" aria-label="{{ translate('photo') }} {{ $loop->iteration }}"><img src="{{ $photograph['path'] }}" alt="" width="84" height="100" loading="lazy"></button>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <div class="lk-show__tools">
        @include('web-views.products.partials._heart', ['product' => $product, 'isKept' => $isKept])
        <x-lk.button kind="round" icon="external" :label="translate('share')" data-lk-open="{{ $at }}lk-share" aria-haspopup="dialog" />
        @if ($isPage)
            <x-lk.button kind="round" icon="expand" :label="translate('enlarge_the_photo')" data-lk-photos aria-haspopup="dialog" />
        @endif
    </div>
</div>
