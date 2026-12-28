{{-- The place the digital file of one line is laid down in. multiple-document-upload.js reads its classes. Expects $detail; $isSoldAtTheTill says that the platform lays the file down whoever sells. --}}
@php
    $soldProduct = json_decode($detail?->product_details, true);
    $kept = $detail?->digital_file_after_sell_full_url;
    $keptKey = $kept['key'] ?? '';
    $keptKind = ['jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image', 'pdf' => 'pdf', 'zip' => 'zip'][strtolower(pathinfo($keptKey, PATHINFO_EXTENSION))] ?? 'file';
    $isOurs = ($isSoldAtTheTill ?? false) || ($soldProduct['added_by'] == 'admin' && $detail->seller_id == 1);
@endphp
<x-k.dialog id="fileUploadModal-{{ $detail->id }}" :title="translate('File_Upload')" :lead="$isOurs ? translate('Upload_the_product_file_that_customers_will_receive.') : null">
    <form action="{{ route('admin.orders.digital-file-upload-after-sell') }}" method="post" enctype="multipart/form-data"
          class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
        @csrf
        <div class="modal-body">
            @if($isOurs)
                <div class="document-upload-container k-order__laid">
                    <div class="document-file-assets"
                         data-picture-icon="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/picture.svg') }}"
                         data-document-icon="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/document.svg') }}"
                         data-blank-thumbnail="{{ dynamicAsset(path: 'public/assets/back-end/img/file-placeholder.png') }}"></div>
                    <div class="document-existing-file" data-file-url="{{ $kept['path'] ?? '' }}" data-file-name="{{ $keptKey }}" data-file-type="{{ $keptKind }}"></div>
                    <div class="after_upload_buttons d-none">
                        <button type="button" class="k-round k-round--small doc_edit_btn" aria-label="{{ translate('change_the_file') }}"><x-k.icon name="edit" :size="17" /></button>
                        <button type="button" class="k-round k-round--small doc_download_btn" aria-label="{{ translate('download') }}"><x-k.icon name="download" :size="17" /></button>
                    </div>
                    <div class="document-upload-wrapper doc-upload-wrapper">
                        <input type="file" data-picture="digital_product" class="document_input" name="digital_file_after_sell" aria-label="{{ translate('Select_File') }}"
                               data-max-size="{{ getFileUploadMaxSize(type: 'file') }}"
                               data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_').' '.getFileUploadMaxSize(type: 'file').' '.'MB' }}"
                               accept=".jpg,.jpeg,.png,.gif,.zip,.pdf,.xlsx"/>
                        <div class="textbox">
                            <x-k.icon name="file" :size="30" />
                            <b>{{ translate('Select_File') }}</b>
                            <span>{{ translate('or_drop_it_here') }}</span>
                        </div>
                    </div>
                </div>
                <x-media-guide for="digital_product" />
                <input type="hidden" value="{{ $detail->id }}" name="order_id">
            @else
                <p class="k-order__nobody">{{translate('admin_have_no_permission_for_vendors_digital_product_upload')}}</p>
            @endif
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{translate('close')}}</button>
            @if($isOurs)<button type="submit" class="k-btn k-btn--primary">{{translate('upload')}}</button>@endif
        </div>
    </form>
</x-k.dialog>
