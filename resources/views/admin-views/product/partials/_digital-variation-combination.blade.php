{{-- What a digital product hands over: one line for each kind of the file, or, when it comes in no kinds, the one file itself. --}}
@php
    use App\Services\Catalog\ProductFormPrefill;
    use Illuminate\Support\Str;

    // A digital variant's price stays with its product as a physical one's does: see ProductFormPrefill and _edit-sku-combinations.
    $prefill = app(ProductFormPrefill::class);
    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
@endphp
@if(count($generateCombination) > 0)
    <ol class="k-kinds-of-file">
        @foreach ($generateCombination as $combinationKey => $combination)
            <li>
                <span class="k-file__paper" aria-hidden="true"><b>{{ strtoupper(Str::afterLast($combination['variant_key'], '-')) }}</b></span>
                <strong>{{ translate(Str::beforeLast($combination['variant_key'], '-')) }} <bdi>{{ Str::afterLast($combination['variant_key'], '-') }}</bdi></strong>
                <input type="hidden" name="digital_product_variant_key[{{ $combination['unique_key'] }}]" value="{{ $combination['variant_key'] }}">
                <div class="k-kinds-of-file__fields">
                    <label class="k-field"><span class="k-field__label">{{ translate('Price') }}</span>
                        <span class="k-unit">
                            <input type="number" name="digital_product_price[{{ $combination['unique_key'] }}]" value="{{ $prefill->amount($combination['price']) }}" min="0" step="{{ smallestUnitOfTheDefaultCurrency() }}"
                                   class="form-control variation-price-input remove-symbol" inputmode="decimal" required placeholder="{{ translate('ex').': 100' }}">
                            <span class="k-unit__of" data-k-sign>{{ $sign }}</span>
                        </span>
                    </label>
                    <label class="k-field"><span class="k-field__label">{{ translate('SKU') }}</span>
                        <input type="text" name="digital_product_sku[{{ $combination['unique_key'] }}]" value="{{ strtoupper($combination['sku']) }}" class="form-control store-keeping-unit" dir="ltr" required>
                    </label>
                </div>
                @if($digitalProductType == 'ready_product')
                    <div class="variation-upload-item k-kinds-of-file__file">
                        <label class="variation-upload-file {{ $combination['file'] ? 'collapse' : '' }}">
                            <input type="file" data-picture="digital_product" class="visually-hidden" data-max-size="{{ getFileUploadMaxSize(type: 'file') }}" accept="" name="digital_files[{{ $combination['unique_key'] }}]">
                            <x-k.icon name="upload" :size="17" /><span>{{ translate('Upload_File') }}</span>
                        </label>
                        <div class="variation-upload-file uploading-item collapse"><i class="k-kinds-of-file__runs" aria-hidden="true"></i><span>{{ translate('Uploading') }}</span></div>
                        <div class="variation-upload-file uploaded-item {{ $combination['file'] ? '' : 'collapse' }}">
                            <x-k.icon name="check" :size="16" /><span class="file-name" dir="ltr">{{ $combination['file'] }}</span>
                            @if($combination['file'])
                                <button class="k-round k-round--small cancel-upload digital-variation-file-delete-button" type="button" data-product="{{ $combination['product_id'] }}" data-variant="{{ $combination['variant_key'] }}"
                                        aria-label="{{ translate('remove_the_file') }}"><x-k.icon name="close" :size="15" /></button>
                            @else
                                <button class="k-round k-round--small cancel-upload" type="button" aria-label="{{ translate('remove_the_file') }}"><x-k.icon name="close" :size="15" /></button>
                            @endif
                        </div>
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
    @if($digitalProductType == 'ready_product')
        <p class="k-field__hint">{{ translate('it_can_be_possible_to_upload_all_types_of_audio,_video_and_documentation_and_software_files.') }}</p>
        <x-media-guide for="digital_product" />
    @endif
@elseif($digitalProductType == 'ready_product' && (!isset($request['extensions_type']) || count($request['extensions_type']) <= 0))
    @php
        $ready = $product?->digital_file_ready_full_url;
        $nameOfReady = $ready['key'] ?? '';
        $kindOfReady = match (strtolower(pathinfo($nameOfReady, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg', 'png', 'gif' => 'image',
            'pdf' => 'pdf',
            'zip' => 'zip',
            default => 'file',
        };
    @endphp
    <div class="k-field">
        <span class="k-field__label">{{ translate('the_file_the_customer_receives') }}<span class="k-field__required" aria-hidden="true">*</span></span>
        <div class="document-upload-container k-handed-over">
            <div class="document-file-assets" data-picture-icon="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/picture.svg') }}" data-document-icon="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/document.svg') }}"
                 data-blank-thumbnail="{{ dynamicAsset(path: 'public/assets/back-end/img/file-placeholder.png') }}"></div>
            <div class="document-existing-file" data-file-url="{{ $ready['path'] ?? '' }}" data-file-name="{{ $nameOfReady }}" data-file-type="{{ $kindOfReady }}"></div>
            <div class="after_upload_buttons d-none">
                <button type="button" class="k-round k-round--small doc_edit_btn" aria-label="{{ translate('choose_another_file') }}"><x-k.icon name="edit" :size="16" /></button>
                <a type="button" class="k-round k-round--small doc_download_btn" aria-label="{{ translate('download') }}"><x-k.icon name="download" :size="16" /></a>
            </div>
            <div class="document-upload-wrapper doc-upload-wrapper">
                <input type="file" data-picture="digital_product" class="document_input" name="digital_file_ready" aria-label="{{ translate('the_file_the_customer_receives') }}" data-max-size="{{ getFileUploadMaxSize(type: 'file') }}"
                       data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_').' '.getFileUploadMaxSize(type: 'file').' '.'MB' }}" accept=".jpg,.jpeg,.png,.gif,.zip,.pdf,.xlsx"/>
                <span class="k-file__paper" aria-hidden="true"><x-k.icon name="upload" :size="20" /></span>
                <span class="k-file__said"><b>{{ translate('put_the_file_here') }}</b><span>{{ translate('without_it_the_product_does_not_appear_in_the_shop') }}</span></span>
            </div>
        </div>
        <x-media-guide for="digital_product" />
    </div>
@endif
