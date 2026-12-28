{{-- What is sold as a file: when it is handed over, a sample to look into, its kinds with their endings, and the file itself. --}}
@php
    $product ??= null;
    $kinds = $product?->digital_product_file_types ?: [];
    $sample = $product?->preview_file_full_url['path'] ?? null;
    $isCopied = (bool) request('product-gallery');
    $icons = collect(['pdf' => 'file', 'mp3' => 'mp3', 'mp4' => 'mp4', 'default' => 'cloud'])->map(static fn (string $file): string => dynamicAsset(path: "public/assets/back-end/img/icons/product-upload-$file.svg"));
@endphp
<x-k.part class="variation_wrapper show-for-digital-product {{ $product?->product_type == 'digital' ? '' : 'd--none' }}" :title="translate('the_file')">
    <x-slot:beside><x-k.writes class="variation_setup_auto_fill" id="file_setup_auto_fill" :asks="route('admin.product.variation-setup-auto-fill')" /></x-slot:beside>
    <div class="outline-wrapper"><div class="bg-animate k-making__fields">
        <x-k.field :label="translate('delivery_type')" for="digital-product-type-input">
            <x-k.choose for="digital-product-type-input" :label="translate('delivery_type')">
                <x-k.choice value="ready_product" :more="translate('for_Ready_Product_deliveries,_customers_can_pay_&_instantly_download_pre-uploaded_digital_products')">{{ translate('ready_Product') }}</x-k.choice>
                <x-k.choice value="ready_after_sell" :more="translate('For_Ready_After_Sale_deliveries,_customers_pay_first_then_admin_uploads_the_digital_products_that_become_available_to_customers_for_download')">{{ translate('ready_After_Sell') }}</x-k.choice>
            </x-k.choose>
            <div class="select-wrapper">
                <select name="digital_product_type" id="digital-product-type-input" class="form-select" required>
                    <option value="ready_after_sell" @selected($product?->digital_product_type !== 'ready_product')>{{ translate('ready_After_Sell') }}</option>
                    <option value="ready_product" @selected($product?->digital_product_type === 'ready_product')>{{ translate('ready_Product') }}</option>
                </select>
            </div>
        </x-k.field>

        <div id="digital-product-single-file-upload-section"></div>

        <x-k.line :label="translate('the_file_comes_in_kinds')" for="file-kinds" kind="switch" :hint="translate('as_a_book_to_read_and_to_hear_each_with_its_own_price')">
            <label class="switcher"><input type="checkbox" class="switcher_input product_variation_toggle" id="file-kinds" @checked($kinds !== [])><span class="switcher_control"></span></label>
        </x-k.line>
        <div class="product_variation_content d--none"><div class="k-making__fields">
            <div class="k-fields" id="digital-product-type-choice-section">
                <div class="k-field is-whole k-kinds" data-k-markets>
                    <span class="k-field__label">{{ translate('File_Type') }}</span>
                    <select class="custom-select" name="file-type" multiple id="digital-product-type-select">
                        @foreach($digitalProductFileTypes as $FileType)
                            <option value="{{ $FileType }}" @selected(in_array($FileType, $kinds))>{{ translate($FileType) }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach($kinds as $digitalProductFileTypes)
                    <div class="k-field extension-choice-section">
                        <input type="hidden" name="extensions_type[]" value="{{ $digitalProductFileTypes }}">
                        <input type="hidden" name="extensions[]" value="{{ $digitalProductFileTypes }}">
                        <label class="k-field__label" for="extensions-{{ $digitalProductFileTypes }}">{{ translate($digitalProductFileTypes) }}</label>
                        <input type="text" class="form-control" name="extensions_options_{{ $digitalProductFileTypes }}[]" id="extensions-{{ $digitalProductFileTypes }}" placeholder="{{ translate('enter_choice_values') }}" data-role="tagsinput"
                               value="{{ implode(',', $product->digital_product_extensions[$digitalProductFileTypes] ?? []) }}" onchange="getUpdateDigitalVariationFunctionality()">
                    </div>
                @endforeach
            </div>
            <div id="digital-product-variation-section"></div>
        </div></div>

        <div class="k-field">
            <label class="k-field__label" for="input-file">{{ translate('a_sample_to_look_into') }}</label>
            <div class="image-uploader k-file {{ $sample ? 'is-there' : '' }}" data-k-file data-pdf-icon="{{ $icons['pdf'] }}" data-mp3-icon="{{ $icons['mp3'] }}" data-mp4-icon="{{ $icons['mp4'] }}" data-default-icon="{{ $icons['default'] }}">
                <input type="file" data-picture="digital_preview" name="preview_file" class="image-uploader__zip k-file__field" id="input-file" accept=".pdf,.mp3,.mp4" data-max-size="{{ getFileUploadMaxSize(type: 'file') }}">
                <span class="k-file__paper" aria-hidden="true"><img src="{{ $icons[strtolower(pathinfo((string) $product?->preview_file, PATHINFO_EXTENSION))] ?? $icons['default'] }}" class="upload-preview-icon" alt=""></span>
                <span class="k-file__said">
                    <b class="image-uploader__title" dir="auto" data-default="{{ translate('Upload_File') }}">{{ $sample ? $product->preview_file : translate('Upload_File') }}</b>
                    <span>{{ translate('Upload_a_short_preview') }}</span>
                </span>
                @if ($sample)
                    <button type="button" class="k-round k-round--small zip-remove-btn delete_preview_file_input" data-route="{{ route('admin.products.delete-preview-file') }}" aria-label="{{ translate('remove_the_file') }}"><x-k.icon name="close" :size="16" /></button>
                @else
                    <button type="button" class="k-round k-round--small zip-remove-btn collapse" aria-label="{{ translate('remove_the_file') }}"><x-k.icon name="close" :size="16" /></button>
                @endif
            </div>
            @if ($isCopied)
                <input type="hidden" name="existing_preview_file" value="{{ $product?->preview_file }}">
                <input type="hidden" name="existing_preview_file_storage_type" value="{{ $product?->preview_file_storage_type }}">
            @endif
            <x-media-guide for="digital_preview" />
        </div>
    </div></div>
</x-k.part>
