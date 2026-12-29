{{-- What the scripts of the two pages say and where they ask. The gallery flag travels with the variation request too (B-02): that endpoint re-renders the price and quantity of every
     variant, so without it an admin who touches the variation controls on a gallery-add form would be handed the SOURCE product's variant figures back. `ProductFormPrefill` reads the same
     flag there as it does here. --}}
@php $carried = request()->boolean('product-gallery') ? ['product-gallery' => 1] : []; @endphp
<span id="product-add-update-messages" data-are-you-sure="{{ asked(translate('are_you_sure')) }}" data-want-to-add="{{ asked(translate($product ? 'want_to_update_this_product' : 'want_to_add_this_product')) }}"
      data-yes-word="{{ translate('yes') }}" data-no-word="{{ translate('no') }}"></span>
<span id="message-product-added-successfully" data-text="{{ translate($product ? 'product_update_successfully' : 'product_added_successfully') }}"></span>
<span id="message-enter-choice-values" data-text="{{ translate('enter_choice_values') }}"></span>
<span id="message-photo-of-a-colour" data-text="{{ translate('photo_of_a_colour') }}"></span>
<span id="message-click-to-upload" data-text="{{ translate('choose_a_picture') }}"></span>
<span id="message-drag-and-drop" data-text="{{ translate('or_drop_it_here') }}"></span>
<span id="route-admin-products-sku-combination" data-url="{{ route('admin.products.sku-combination', $carried) }}"></span>
<span id="route-admin-products-digital-variation-combination" data-url="{{ route('admin.products.digital-variation-combination', $carried) }}"></span>
<span id="image-path-of-product-upload-icon" data-path="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/product-upload-icon.svg') }}"></span>
@if ($product)
    <span id="route-admin-products-digital-variation-file-delete" data-url="{{ route('admin.products.digital-variation-file-delete') }}"></span>
    <span id="product-gallery-page" data-page="{{ request('product-gallery') ? 'product-gallery' : '' }}"></span>
@endif
