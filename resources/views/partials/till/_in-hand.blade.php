{{-- One product taken in the hand at the counter: its pictures in the niche, its colours as colours, its sizes as bottles, and the price of what is chosen.
     pos-script.js asks for that price and says how many are left; areas/till.js moves the figure when it changes. Its answer lights the button: until then nobody knows whether the good is on the receipt already. --}}
@php
    $imageSources = ($product->product_type === 'physical' && !empty($product->color_image) && count($product->color_images_full_url) > 0)
        ? $product->color_images_full_url
        : $product->images_full_url;
    $pictures = array_map(static fn ($photo): array => [getStorageImages(path: $photo['image_name'] ?? $photo, type: 'backend-product'), $photo['color'] ?? ''], [...$imageSources]);
    $namesOf = static fn ($people, $ids): string => implode(', ', collect($people)->whereIn('id', $ids)->pluck('name')->toArray());

    $isPhysical = $product->product_type === 'physical';
    $variations = json_decode($product->variation, true) ?: [];
    $isSoldOut = $variations !== [] && collect($variations)->every(static fn (array $variation): bool => ($variation['qty'] ?? 0) <= 0);
    $currentStock = $variations !== [] ? ($variations[0]['qty'] ?? 0) : max(0, $product->current_stock);
    $colours = json_decode($product->colors) ?: [];
    $choices = json_decode($product->choice_options) ?: [];
    // How many are left of one answer, whatever is answered beside it: a variation is named by its answers without their spaces, one after the other.
    $leftOf = static fn (string $option): int => (int) collect($variations)
        ->filter(static fn (array $variation): bool => in_array(str_replace(' ', '', $option), explode('-', $variation['type'] ?? ''), true))
        ->sum('qty');
    // A size that is measured is seen as a bottle of its height; every other answer is a word.
    $isMeasured = static fn (string $option): bool => preg_match('/^\s*[\d.,]+\s*(ml|l|cl|g|kg|oz|مل|لتر|غ|غرام|كغ)\s*$/iu', $option) === 1;
@endphp
<div class="modal-body k-inhand k-inhand--till">
    <button type="button" class="k-dialog__close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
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

    <form id="add-to-cart-form" class="k-inhand__said add-to-cart-details-form">
        @csrf
        <input type="hidden" name="id" value="{{ $product->id }}">
        <div>
            <h2 class="k-inhand__name"><bdi>{{ $product->nameForItsReader() }}</bdi></h2>
            <p class="k-inhand__whose">
                @if ($isPhysical && $product?->brand)<bdi>{{ $product->brand->default_name }}</bdi>@endif
                @if ($product->category)<bdi>{{ $product->category->default_name }}</bdi>@endif
                <bdi>{{ $product->code }}</bdi>
                @if ($product->reviews_count > 0)<span><x-k.icon name="star" :size="14" /> {{ translate('reviews') }}: <span class="k-num">{{ number_format($product->reviews_count) }}</span></span>@endif
            </p>
        </div>
        <p class="k-inhand__price">
            <b class="discounted-unit-price k-num">{{ getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', from: 'panel') }}</b>
            @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)<del class="product-total-unit-price k-num">{{ productMoney(product: $product, amount: $product->unit_price) }}</del>@endif
            @if ($product->discount > 0)<span class="k-badge k-badge--warning k-badge--plain set-discount-wrapper d-none"><span class="set-discount-amount discounted_badge">{{ $product->discount_type === 'percent' ? '- ' . $product->discount . '%' : '' }}</span></span>@endif
        </p>

        <div class="k-inhand__choices variant-change">
            @if (count($colours) > 0)
                <fieldset>
                    <legend>{{ translate('color') }}</legend>
                    @foreach ($colours as $key => $color)
                        <label class="k-inhand__colour" style="--k-colour: {{ $color }}" id="label-{{ $product->id }}-color-{{ $key }}" for="{{ $product->id }}-color-{{ $key }}">
                            <input class="visually-hidden action-color-change" type="radio" id="{{ $product->id }}-color-{{ $key }}" name="color" value="{{ $color }}" data-color="{{ $color }}" aria-label="{{ translate('color') }} {{ $key + 1 }}" @checked($key == 0) autocomplete="off">
                        </label>
                    @endforeach
                </fieldset>
            @endif
            @foreach ($choices as $choice)
                @php $areMeasured = collect($choice->options)->every($isMeasured); @endphp
                <fieldset @class(['k-sizes' => $areMeasured])>
                    <legend>{{ ucfirst($choice->title) }}</legend>
                    @foreach ($choice->options as $index => $option)
                        @php $left = $leftOf($option); @endphp
                        <label for="{{ $choice->name }}-{{ $option }}" @class(['is-gone' => $variations !== [] && $left <= 0])>
                            <input class="visually-hidden" type="radio" id="{{ $choice->name }}-{{ $option }}" name="{{ $choice->name }}" value="{{ $option }}" @checked($index == 0) autocomplete="off">
                            <span>
                                @if ($areMeasured)<i data-k-bottle="{{ ['drop', 'square', 'round'][min($index, 2)] }}" data-k-state="{{ $left > 0 ? 'full' : 'gone' }}" data-k-level=".8" style="--k-tall: {{ round(.66 + .34 * ($index + 1) / count($choice->options), 2) }}" aria-hidden="true"></i>@endif
                                <bdi>{{ $option }}</bdi>
                                @if ($variations !== [] && $left <= 0)<small>{{ translate('out_of_stock') }}</small>@endif
                            </span>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
            @if (!$isPhysical && $product['digital_product_file_types'] && $product['digital_product_extensions'])
                @php $extensionIndex = 0; @endphp
                @foreach ($product['digital_product_extensions'] as $extensionKey => $extensionGroup)
                    @continue(count($extensionGroup) === 0)
                    <fieldset>
                        <legend>{{ translate($extensionKey) }}</legend>
                        @foreach ($extensionGroup as $extension)
                            <label for="extension_{{ str_replace(' ', '-', $extension) }}">
                                <input class="visually-hidden" type="radio" id="extension_{{ str_replace(' ', '-', $extension) }}" name="variant_key" value="{{ $extensionKey . '-' . preg_replace('/\s+/', '-', $extension) }}" @checked($extensionIndex === 0) autocomplete="off">
                                <span><bdi>{{ $extension }}</bdi></span>
                            </label>
                            @php $extensionIndex++; @endphp
                        @endforeach
                    </fieldset>
                @endforeach
            @endif
        </div>

        <p class="k-inhand__state">
            @if ($isPhysical)
                <span class="k-stands {{ $currentStock > 0 ? '' : 'is-gone' }} stock-status-in-quick-view">{{ translate($currentStock > 0 ? 'in_stock' : 'stock_out') }}</span>
                <span>{{ translate('left_on_the_shelf') }}: <b class="k-num current-stock-qty">{{ $currentStock }}</b></span>
            @else
                <span><x-k.icon name="file" :size="16" /> {{ translate('sent_as_a_file') }}</span>
            @endif
        </p>
        <p class="k-inhand__warns pos-alert-message d-none" role="alert"><x-k.icon name="alert" :size="18" /><span class="product-stock-message"></span><button type="button" class="k-round k-round--small close-alert-message" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="12" /></button></p>

        <div class="k-inhand__end price-section">
            <div class="default-quantity-system d-none">
                <span class="k-times k-times--large product-quantity-group">
                    <button type="button" class="btn-number" data-type="minus" data-field="quantity" disabled="disabled" aria-label="{{ translate('one_less') }}"><x-k.icon name="minus" :size="16" /></button>
                    <input type="text" inputmode="numeric" name="quantity" class="input-number cart-qty-field" placeholder="1" value="1" min="1" max="{{ $currentStock }}" aria-label="{{ translate('quantity') }}">
                    <button type="button" class="btn-number cart-qty-field-plus" data-type="plus" data-field="quantity" aria-label="{{ translate('one_more') }}"><x-k.icon name="plus" :size="16" /></button>
                </span>
            </div>
            <div class="in-cart-quantity-system d--none">
                <span class="k-times k-times--large product-quantity-group">
                    <button type="button" class="btn-number in-cart-quantity-minus action-get-variant-for-already-in-cart" data-action="minus" aria-label="{{ translate('one_less') }}"><x-k.icon name="minus" :size="16" /></button>
                    <input type="text" inputmode="numeric" name="quantity_in_cart" class="in-cart-quantity-field" placeholder="1" value="" maxlength="4" aria-label="{{ translate('quantity') }}"
                           oninput="this.value = this.value.replace(/[^0-9]/g, ''); if(this.value < 1) this.value = 1;">
                    <button type="button" class="btn-number in-cart-quantity-plus action-get-variant-for-already-in-cart" data-action="plus" aria-label="{{ translate('one_more') }}"><x-k.icon name="plus" :size="16" /></button>
                </span>
            </div>
            <p>{{ translate('total_Price') }} <b class="product-details-chosen-price-amount k-num"></b></p>
            <button type="button" class="k-btn k-btn--primary quick-view-modal-add-cart-button action-add-to-cart" disabled>{{ translate($isSoldOut || $currentStock < 1 ? 'Out_of_Stock' : 'add_to_the_receipt') }}</button>
        </div>

        @php
            $authors = $isPhysical ? '' : $namesOf($digitalProductAuthors, $productAuthorIds);
            $publishers = $isPhysical ? '' : $namesOf($publishingHouseRepo, $productPublishingHouseIds);
            $tags = $product->tags->pluck('tag')->implode(', ');
        @endphp
        @if ($authors || $publishers || $tags)
            <x-k.facts class="k-inhand__facts" :items="[[translate('Author'), $authors], [translate('Publisher'), $publishers], [translate('tag'), $tags]]" />
        @endif
    </form>
</div>
