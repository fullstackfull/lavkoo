<form action="{{ route('vendor.products.update-product-images', ['id' => $product['id']]) }}" method="post"
      enctype="multipart/form-data" class="form-advance-validation form-advance-file-validation non-ajax-form-validate"
      novalidate="novalidate">
    @csrf
    <div class="offcanvas-sidebar k-asks k-photos" id="offcanvasEditImages">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasEditImagesLabel">
        <div class="offcanvas-header">
            <h3 id="offcanvasEditImagesLabel">{{ translate('Edit_Images') }}</h3>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>

        <div class="offcanvas-body">
            <section class="k-photos__part">
                <h4>{{ translate('the_first_picture') }} <span class="k-field__required" aria-hidden="true">*</span></h4>
                    <div class="upload-file">
                        <input type="file" data-picture="product"
                               name="image"
                               class="upload-file__input single_file_input action-upload-color-image"
                               accept="{{ getFileUploadFormats(skip: '.svg') }}"
                               data-imgpreview="static_thumb_preview"
                               data-max-size="{{ getFileUploadMaxSize() }}">
                        <label class="upload-file__wrapper">
                            <div class="upload-file-textbox text-center">
                                <img width="34" height="34" class="svg"
                                     src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/svg/image-upload.svg') }}"
                                     alt="">
                                <p class="mt-1 fs-12 text-body text-center mb-0">
                                    {{ translate('Add') }}
                                </p>
                            </div>
                            <img class="upload-file-img"
                                 id="static_thumb_preview"
                                 loading="lazy"
                                 src="{{ getStorageImages(path:$product->thumbnail_full_url, type:'backend-product') }}"
                                 data-default-src="{{ getStorageImages(path:$product->thumbnail_full_url, type:'backend-product') }}"
                                 alt="">
                        </label>
                        <div class="overlay">
                            <div class="d-flex gap-10 justify-content-center align-items-center h-100">
                                <button type="button" class="k-round edit_btn" aria-label="{{ translate('Edit_Images') }}"><x-k.icon name="camera" :size="17" /></button>
                            </div>
                        </div>

                    </div>
                    <x-media-guide for="product" />
            </section>
            <section class="k-photos__part">
                <h4>{{ translate('the_other_pictures') }}</h4>

                    <div class="position-relative">

                        <div data-picture="product" class="multi_image_picker space-need d-flex gap-4 pt-4 flex-wrap design_two"
                             data-ratio="1/1" data-add-label="{{ translate('Add') }}"
                             data-field-name="images[]"
                             data-max-count=""
                             data-allowed-formats="{{ getFileUploadFormats(skip: '.svg,.gif') }}"
                             data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_').' '.getFileUploadMaxSize().' '.'MB' }}"
                        >

                            @php
                                $finalImages = \App\Utils\ProductManager::getProductDetailsEditImages(product: $product);
                            @endphp


                        @foreach($finalImages as $key => $photo)
                                @php
                                    $uid = rand(1111, 9999);
                                    $imagePath = isset($photo['key'])
                                        ? getStorageImages(path: $photo, type: 'backend-product')
                                        : getStorageImages(path: '', type: 'backend-product');
                                    $fileKey = $photo['key'] ?? $photo;
                                @endphp

                                <div class="upload-file m-0 position-relative" id="additional-section-{{ $key }}">
                                    @if(request('product-gallery'))
                                        <button type="button"
                                                class="remove_btn k-photos__off remove-existing-gallery"
                                                data-section-remove-id="additional-section-{{ $key }}">
                                            <x-k.icon name="close" :size="12" />
                                        </button>
                                    @else
                                        <a class="remove_btn k-photos__off"
                                           data-by-post href="{{ route('vendor.products.delete-image', [
                                            'id' => $product->id,
                                            'name' => $fileKey,
                                            'color' => $photo['color'] ?? null
                                        ]) }}">
                                            <x-k.icon name="close" :size="12" />
                                        </a>
                                    @endif
                                    <label class="upload-file__wrapper">
                                        <img class="upload-file-img"
                                             loading="lazy"
                                             id="additional_Image_{{ $uid }}"
                                             src="{{ $imagePath }}"
                                             data-default-src="{{ $imagePath }}"
                                             alt="">
                                    </label>
                                    @if(request('product-gallery'))
                                        <input type="hidden" name="existing_images[]" value="{{ $fileKey }}">
                                    @endif
                                </div>
                            @endforeach
                        </div>
                </div>
                <x-media-guide for="product" />
            </section>
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <button type="button" data-dismiss="offcanvas" class="k-btn k-btn--secondary">{{ translate('Cancel') }}</button>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
        </div>
        </div>
    </div>
</form>
