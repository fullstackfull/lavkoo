{{-- What the scripts of the pictures ask about the product that is being changed. --}}
<input type="hidden" id="color_image" value="{{ json_encode($product->color_images_full_url) }}">
<input type="hidden" id="color_image_json" value="{{ json_encode($product->color_images_full_url) }}">
<input type="hidden" id="images" value="{{ json_encode($product->images_full_url) }}">
<input type="hidden" id="images_json" value="{{ json_encode($product->images_full_url) }}">
<input type="hidden" id="product_id" name="product_id" value="{{ $product->id }}">
<input type="hidden" id="remove_url" value="{{ route('vendor.products.delete-image') }}">
@if (request('product-gallery'))
    <input type="hidden" id="clone-product-gallery" value="1">
    <input type="hidden" name="existing_thumbnail" value="{{ $product->thumbnail_full_url['key'] }}">
    <input type="hidden" name="existing_meta_image" value="{{ $product?->seoInfo?->image_full_url['key'] ?? $product->meta_image_full_url['key'] }}">
@endif
