@use('App\Services\Fulfillment\Support\HtmlSanitizer')
{{-- One product of the wall, taken out of its niche and read before another is made like it. --}}
@php
    $imageSources = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0)
        ? $product->color_images_full_url
        : $product->images_full_url;
    $photographs = array_map(static fn ($photo): string => getStorageImages(path: $photo['image_name'] ?? $photo, type: 'backend-product'), array_values((array) $imageSources));
    $photographs = $photographs ?: [getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')];

    $colorNames = array_map(static fn ($code) => getColorNameByCode(code: $code) ?: $code, json_decode($product->colors ?? '[]', true) ?: []);
    $choiceOptions = ($product->product_type === 'physical' && $product->choice_options)
        ? json_decode($product->choice_options)
        : [];
    $digitalExtensions = ($product->product_type === 'digital' && !empty($product->digital_product_extensions))
        ? $product->digital_product_extensions
        : [];
@endphp
<div class="offcanvas-sidebar k-asks k-pattern" id="offcanvasProductGalleryDetails{{ $product->id }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasProductGalleryDetails{{ $product->id }}Label">
        <div class="offcanvas-header">
            <h3 id="offcanvasProductGalleryDetails{{ $product->id }}Label" dir="auto">{{ $product->nameForItsReader() }}</h3>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body" id="product-gallery-offcanvas-item-{{ $product->id }}">
            <div class="k-pattern__seen">
                @foreach ($photographs as $photograph)
                    <a href="{{ $photograph }}" data-lightbox="gallery-of-{{ $product->id }}"><img src="{{ $photograph }}" alt="" width="220" height="264" loading="lazy"></a>
                @endforeach
            </div>

            <strong class="k-pattern__price k-num">{{ productMoney(product: $product, amount: $product->unit_price) }}</strong>

            @if (trim(strip_tags((string) $product['details'])) !== '')
                <details class="k-pattern__words"><summary>{{ translate('description') }} <x-k.icon name="chevron-down" :size="16" /></summary><div class="rich-editor-html-content" dir="auto">{!! HtmlSanitizer::ofAnEditor($product['details']) !!}</div></details>
            @endif

            <x-k.facts lines>
                <div><dt>{{ translate('product_Type') }}</dt><dd>{{ translate($product->product_type) }}</dd></div>
                @if (!empty($product->category?->default_name))
                    <div><dt>{{ translate('Category') }}</dt><dd>{{ $product->category->default_name }}</dd></div>
                @endif
                @if (!empty($product->subCategory?->default_name))
                    <div><dt>{{ translate('Sub_category') }}</dt><dd>{{ $product->subCategory->default_name }}</dd></div>
                @endif
                @if ($product->product_type == 'physical' && !empty($product->brand?->default_name))
                    <div><dt>{{ translate('Brand') }}</dt><dd>{{ $product->brand->default_name }}</dd></div>
                @endif
                @if ($product->product_type == 'physical')
                    <div><dt>{{ translate('Unit') }}</dt><dd>{{ $product->unit }}</dd></div>
                    @if( $product->current_stock > 0)
                        <div><dt>{{ translate('Current_Stock') }}</dt><dd class="k-num">{{ number_format($product->current_stock) }}</dd></div>
                    @endif
                @endif
                <div><dt>{{ translate('Product_SKU') }}</dt><dd class="k-num">{{ $product->code }}</dd></div>
                @if ($product->barcode)
                    <div><dt>{{ translate('product_barcode') }}</dt><dd class="k-num">{{ $product->barcode }}</dd></div>
                @endif
                @if ($product->product_type == 'physical')
                    <div><dt>{{ translate('Shipping_Cost') }}</dt><dd><span class="k-num">{{ productMoney(product: $product, amount: $product->shipping_cost) }}</span>@if ($product->multiply_qty == 1) <small>{{ translate('multiply_with_quantity') }}</small>@endif</dd></div>
                @endif
                @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
                    <div><dt>{{ translate('Discount') }}</dt><dd class="k-num">{{ withinTheMarketOfProduct(
                        product: $product,
                        callback: fn () => getProductPriceByType(product: $product, type: 'discount', result: 'string'),
                    ) }}</dd></div>
                @endif
                @if (count($colorNames) > 0)
                    <div><dt>{{ translate('Color') }}</dt><dd>{{ implode(', ', $colorNames) }}</dd></div>
                @endif
                @foreach ($choiceOptions as $choice)
                    <div><dt>{{ $choice->title }}</dt><dd>{{ implode(', ', $choice->options) }}</dd></div>
                @endforeach
                @foreach ($digitalExtensions as $extensionKey => $extensionGroup)
                    <div><dt>{{ translate($extensionKey) }}</dt><dd>{{ implode(', ', $extensionGroup) }}</dd></div>
                @endforeach
            </x-k.facts>

            @if (!empty($product['variation']) && count(json_decode($product['variation'])) > 0)
                @include('admin-views.product.partials.file._kinds')
            @endif
            @if (!empty($product->digitalVariation) && count($product->digitalVariation) > 0)
                @include('admin-views.product.partials.file._files')
            @endif

            @if ($product?->tags->count() > 0)
                <h4 class="k-file__tags">{{ translate('tags') }}</h4>
                <p class="k-file__tags">@foreach ($product->tags as $tag)<bdi>{{ $tag->tag }}</bdi>@endforeach</p>
            @endif
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <button type="reset" class="k-btn k-btn--secondary" data-dismiss="offcanvas">{{ translate('close') }}</button>
            <a href="{{ route('vendor.products.update', ['id' => $product['id'], 'product-gallery' => 1])}}" class="k-btn k-btn--primary">{{ translate('make_one_like_it') }}</a>
        </div>
    </div>
</div>
