{{-- The pictures on one contact sheet: the first is large, the others lie round it, and the next place is always free. --}}
@php
    $product ??= null;
    $isCopied = (bool) request('product-gallery');
    $first = $product ? getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') : null;
    // A product that comes in colours keeps the picture of a colour with the colour; only those that belong to none lie here.
    $others = collect();
    if ($product && count($product->colors) > 0 && $product->color_image) {
        $others = collect($product->color_images_full_url)->filter(static fn ($photo): bool => $photo['color'] == null)->map(static fn ($photo) => $photo['image_name'])->values();
    } elseif ($product) {
        $others = collect($product->images_full_url);
    }
@endphp
<x-k.part :title="translate('pictures')" :lead="translate('the_first_picture_is_the_one_in_the_lists_the_others_are_turned_on_its_page')">
    <div class="k-contact-sheet" id="additional_Image_Section">
        <x-k.field class="k-contact-sheet__first" :label="translate('the_first_picture')" for="product-thumbnail" :required="!$product">
            <x-k.drop shape="1/1" :src="$first" for="product-thumbnail">
                <input type="file" data-picture="product" name="image" id="product-thumbnail" class="upload-file__input single_file_input action-upload-color-image"
                       accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-max-size="{{ getFileUploadMaxSize() }}" data-imgpreview="pre_img_viewer" data-k-counts>
            </x-k.drop>
        </x-k.field>
        <div class="k-contact-sheet__others" @unless ($product) data-k-needs="{{ translate('Product_Additional_Images') }}" @endunless>
            <span class="k-field__label">{{ translate('the_other_pictures') }}@unless ($product)<span class="k-field__required" aria-hidden="true">*</span>@endunless</span>
            <div data-picture="product" class="multi_image_picker" data-ratio="1/1" data-field-name="images[]" data-max-filesize="{{ getFileUploadMaxSize() }}"
                 @unless ($product) data-required="true" data-required-msg="{{ translate('additional_image_is_required') }}" @endunless
                 data-allowed-formats="{{ getFileUploadFormats(skip: '.svg,.gif') }}"
                 data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_') . ' ' . getFileUploadMaxSize() . ' MB' }}">
                @foreach ($others as $key => $photo)
                    <div class="upload-file k-print" id="addition-image-section-{{ $key }}">
                        <div class="upload-file__wrapper">
                            <img class="upload-file-img" loading="lazy" src="{{ getStorageImages(path: $photo, type: 'backend-product') }}" data-default-src="{{ getStorageImages(path: $photo, type: 'backend-product') }}" alt="">
                        </div>
                        @if ($isCopied)
                            <input type="hidden" name="existing_images[]" value="{{ $photo['key'] }}">
                        @endif
                        <div class="overlay k-print__ways">
                            <button type="button" class="k-round k-round--small view_btn" aria-label="{{ translate('look_at_the_picture') }}"><x-k.icon name="eye" :size="16" /></button>
                            @if ($isCopied)
                                <button type="button" class="k-round k-round--small remove-addition-image-for-product-gallery" aria-label="{{ translate('leave_this_picture_out') }}"><x-k.icon name="close" :size="16" /></button>
                            @else
                                <a class="k-round k-round--small" data-by-post href="{{ route('admin.products.delete-image', ['id' => $product['id'], 'name' => $photo['key']]) }}" aria-label="{{ translate('remove_the_picture') }}"><x-k.icon name="trash" :size="16" /></a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <x-media-guide for="product" />

    <div class="k-fields k-making__film">
        <x-k.field class="is-whole" :label="translate('Product_Video')" for="video-url" :hint="translate('please_provide_embed_link_not_direct_link.')">
            <div class="k-film">
                <x-k.icon name="play" :size="17" />
                <input type="text" name="video_url" id="video-url" value="{{ $product['video_url'] ?? '' }}" dir="ltr" placeholder="https://www.youtube.com/embed/5R06LRdUCSE" class="form-control">
            </div>
        </x-k.field>
    </div>
</x-k.part>
