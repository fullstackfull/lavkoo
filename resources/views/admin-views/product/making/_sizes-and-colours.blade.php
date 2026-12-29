{{-- What a thing comes in: its colours, each with its own photograph, its sizes and the like, and every pair of them with its price, code and stock. --}}
@php
    use App\Services\Storefront\ProductCountry;
    $product ??= null;
    $colorsOfIt = $product['colors'] ?? [];
    $attributesOfIt = array_map(intval(...), json_decode($product['attributes'] ?? '[]', true) ?: []);
    $combinations = json_decode($product['variation'] ?? '[]', true) ?: [];
    // A new product begins in the first market; the values of another one are not offered for it.
    $marketOfIt = $product?->storefront_country ?: ProductCountry::defaultCountry();
@endphp
<x-k.part class="variation_wrapper physical_product_show show-for-physical-product {{ $product?->product_type == 'digital' ? 'd--none' : '' }}" :title="translate('sizes_and_colours')" :lead="translate('only_for_a_product_that_comes_in_more_than_one_kind')">
    <x-slot:beside>
        <x-k.writes class="variation_setup_auto_fill" id="variation_setup_auto_fill" :asks="route('admin.product.variation-setup-auto-fill')" />
        <label class="switcher"><input type="checkbox" class="switcher_input product_variation_toggle" aria-label="{{ translate('sizes_and_colours') }}" @checked($combinations !== [])><span class="switcher_control"></span></label>
    </x-slot:beside>
    <div class="product_variation_content d--none"><div class="outline-wrapper"><div class="bg-animate k-making__fields">
        <x-k.line :label="translate('it_comes_in_colours')" for="product-color-switcher" kind="switch" :hint="translate('every_colour_gets_a_picture_of_its_own')">
            <label class="switcher"><input type="checkbox" class="switcher_input" id="product-color-switcher" value="1" name="colors_active" @checked(count($colorsOfIt) > 0)><span class="switcher_control"></span></label>
        </x-k.line>
        <div class="k-swatches" data-k-swatches data-k-when="product-color-switcher" data-k-none="{{ translate('no_colour_by_this_name') }}" data-k-find="{{ translate('search_a_colour') }}">
            <select class="custom-select color-var-select" name="colors[]" multiple="multiple" id="colors-selector-input" aria-label="{{ translate('colors') }}" data-k-name="{{ translate('colors') }}" @disabled(count($colorsOfIt) === 0)>
                @foreach ($colors as $color)
                    <option value="{{ $color->code }}" data-color="{{ $color->code }}" @selected(in_array($color->code, $colorsOfIt))>{{ $color['name'] }}</option>
                @endforeach
            </select>
            <div class="color_image_column">
                <div id="color-wise-image-section" class="k-swatches__pictures"></div>
                <x-media-guide for="product_color" />
            </div>
        </div>

        <div class="k-field k-kinds" data-k-markets>
            <span class="k-field__label">{{ translate('it_also_differs_in') }}</span>
            <select class="custom-select" name="choice_attributes[]" id="product-choice-attributes" multiple="multiple" data-placeholder="{{ translate('choose_attributes') }}">
                @foreach ($attributes as $attribute)
                    <option value="{{ $attribute['id'] }}" @selected(in_array((int) $attribute['id'], $attributesOfIt, true))>{{ $attribute['name'] }}</option>
                @endforeach
            </select>
        </div>
        @foreach ($attributes as $attribute)
            <template data-k-known="{{ $attribute['id'] }}" data-market="{{ $marketOfIt }}">@include('admin-views.product.making._known-values', ['attributeId' => $attribute['id'], 'market' => $marketOfIt])</template>
        @endforeach
        <div class="k-kinds__values customer-choice-options-container" id="customer-choice-options-container">
            @if ($product)
                @include('admin-views.product.partials._choices', ['choice_no' => json_decode($product['attributes'] ?? '[]'), 'choice_options' => json_decode($product['choice_options'], true) ?: []])
            @endif
        </div>
        @unless ($product)<input type="hidden" id="generated_combinations" name="generated_combinations" value="">@endunless
        <div class="sku_combination" id="sku_combination">
            @if ($product)
                @include('admin-views.product.partials._edit-sku-combinations', ['combinations' => $combinations])
            @endif
        </div>
    </div></div></div>
</x-k.part>
