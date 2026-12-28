{{-- What the scripts of the two pages say and where they ask. Where the gallery's copy leaves its source's market, the variation requests carry the flag too: they re-render the price of
     every variant, and without it they would answer in the source product's money for a form that is saved in another market's. --}}
@php
    use App\Services\Catalog\ProductFormPrefill;

    $carried = !$product || ProductFormPrefill::ofASellersForm(source: $product)->carriesTheSourcesFigures() ? [] : ['product-gallery' => 1];
@endphp
<span id="route-vendor-products-sku-combination" data-url="{{ route('vendor.products.sku-combination', $carried) }}"></span>
<span id="route-vendor-products-digital-variation-combination" data-url="{{ route('vendor.products.digital-variation-combination', $carried) }}"></span>
<span id="route-vendor-products-digital-variation-file-delete" data-url="{{ route('vendor.products.digital-variation-file-delete') }}"></span>
<span id="image-path-of-product-upload-icon" data-path="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/product-upload-icon.svg') }}"></span>
<span id="message-enter-choice-values" data-text="{{ translate('enter_choice_values') }}"></span>
<span id="message-upload-image" data-text="{{ translate('upload_Image') }}"></span>
<span id="message-photo-of-a-colour" data-text="{{ translate('photo_of_a_colour') }}"></span>
<span id="message-file-size-too-big" data-text="{{ translate('file_size_too_big') }}"></span>
<span id="message-want-to-add-or-update-this-product" data-text="{{ translate($product && !request('product-gallery') ? 'want_to_update_this_product' : 'want_to_add_this_product') }}"></span>
<span id="message-please-only-input-png-or-jpg" data-text="{{ translate('please_only_input_png_or_jpg_type_file') }}"></span>
<span id="message-click-to-upload" data-text="{{ translate('choose_a_picture') }}"></span>
<span id="message-drag-and-drop" data-text="{{ translate('or_drop_it_here') }}"></span>
<span id="system-currency-code" data-value="{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}"></span>
<span id="system-session-direction" data-value="{{ Session::get('direction') }}"></span>
<span id="product-gallery-page" data-page="{{ request('product-gallery') ? 'product-gallery' : '' }}"></span>
