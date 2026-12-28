{{-- One product taken in the hand before it goes into the order. order-edit.js turns its pictures and asks for the price of a choice. --}}
@php
    $imageSources = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0)
        ? $product->color_images_full_url
        : $product->images_full_url;
    $pictures = array_map(static fn ($photo): array => [getStorageImages(path: $photo['image_name'] ?? $photo, type: 'backend-product'), $photo['color'] ?? ''], [...$imageSources]);
    $namesOf = static fn ($people, $ids): string => implode(', ', collect($people)->whereIn('id', $ids)->pluck('name')->toArray());
@endphp
<div class="modal-body k-inhand">
    <button type="button" class="k-dialog__close" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
    <div class="k-inhand__seen">
        <div class="swiper-container quickviewSlider2 k-inhand__niche">
            <div class="swiper-wrapper">
                @foreach ($pictures as [$imagePath, $colorCode])
                    <div class="swiper-slide" data-color="{{ $colorCode }}">
                        <div class="easyzoom easyzoom--overlay is-ready"><a href="{{ $imagePath }}"><img alt="" src="{{ $imagePath }}"></a></div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="quickviewSliderThumb2 swiper-container k-inhand__others" @if (count($pictures) < 2) hidden @endif>
            <div class="swiper-wrapper">
                @foreach ($pictures as [$imagePath])
                    <div class="swiper-slide" role="group"><img alt="" src="{{ $imagePath }}"></div>
                @endforeach
            </div>
            <div class="swiper-button-next swiper-quickview-button-next"></div>
            <div class="swiper-button-prev swiper-quickview-button-prev"></div>
        </div>
    </div>
    <div class="k-inhand__said">
        <div id="product_quick_view_details">
            @include("admin-views.order.partials._quick-view-details", ['product' => $product, 'order' => $order])
        </div>
        <x-k.facts class="k-inhand__facts">
            <div><dt>{{ translate('SKU') }}</dt><dd dir="ltr">{{ $product->code }}</dd></div>
            @if ($product->barcode)<div><dt>{{ translate('barcode') }}</dt><dd dir="ltr">{{ $product->barcode }}</dd></div>@endif
            <div><dt>{{ translate('type') }}</dt><dd>{{ translate($product->product_type == 'digital' ? 'Digital_Product' : 'Physical_Product') }}</dd></div>
            <div><dt>{{ translate('categories') }}</dt><dd dir="auto">{{ $product->category->default_name ?? translate('not_found') }}</dd></div>
            @if ($product->product_type == 'physical' && $product?->brand)<div><dt>{{ translate('brand') }}</dt><dd dir="auto">{{ $product?->brand?->default_name ?? translate('not_found') }}</dd></div>@endif
            @if ($product->product_type == 'digital')
                @php([$selectedAuthorNames, $selectedPublisherNames] = [$namesOf($digitalProductAuthors, $productAuthorIds), $namesOf($publishingHouseRepo, $productPublishingHouseIds)])
                @if (!empty($selectedAuthorNames))<div><dt>{{ translate('Author') }}</dt><dd dir="auto">{{ $selectedAuthorNames }}</dd></div>@endif
                @if (!empty($selectedPublisherNames))<div><dt>{{ translate('Publisher') }}</dt><dd dir="auto">{{ $selectedPublisherNames }}</dd></div>@endif
            @endif
            @if (count($product->tags) > 0)<div><dt>{{ translate('tag') }}</dt><dd dir="auto">{{ sideBySide($product->tags->pluck('tag')->all()) }}</dd></div>@endif
        </x-k.facts>
    </div>
</div>
