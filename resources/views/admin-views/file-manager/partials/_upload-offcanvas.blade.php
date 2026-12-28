{{-- Two drawers: pictures, and a zip that is unpacked into the folder one stands in. --}}
@php $itsFolder = trim((string) base64_decode($targetFolder), '/'); @endphp
<form action="{{ route('admin.system-setup.file-manager.image-upload') }}" method="post" enctype="multipart/form-data" novalidate="novalidate"
      class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
    @csrf
    <div class="offcanvas offcanvas-end k-bring" tabindex="-1" id="offcanvasZipUpload" aria-labelledby="offcanvasZipUploadLabel">
        <header class="offcanvas-header">
            <h2 id="offcanvasZipUploadLabel">{{ translate('add_a_zip_file') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body">
            <p class="k-bring__where"><x-k.icon name="folder" :size="18" />{{ translate('it_is_unpacked_into_this_folder') }}: <b>{{ $itsFolder === '' || $itsFolder === 'public' ? translate('all_folders') : $itsFolder }}</b></p>
            <input type="text" name="path" value="{{ base64_decode($targetFolder) }}" hidden>
            <input type="text" name="storage" value="{{ $storage }}" hidden>
            <div class="file-upload-parent k-bring__place">
                <div class="custom-file-upload k-zip">
                    <input type="file" data-picture="archive" accept=".zip" name="file" id="input-file" required data-required-msg="{{ translate('file_field_is_required') }}" data-max-file-size="{{ ini_get('upload_max_filesize').'B' }}" aria-label="{{ translate('drop_the_zip_file_here') }}">
                    <x-k.scene name="parcel" :height="84" />
                    <b>{{ translate('drop_the_zip_file_here') }}</b>
                    <small>{{ translate('at_most') }}: <bdi dir="ltr">{{ ini_get('upload_max_filesize') }}B</bdi></small>
                    <span class="k-btn k-btn--secondary trigger_input_btn">{{ translate('Select_File') }}</span>
                </div>
                <div class="file-preview-list k-zip__chosen"></div>
                <div id="file-upload-config" data-icon-src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/icons/file-view.png') }}"></div>
            </div>
            <x-media-guide for="archive" />
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <button type="reset" data-bs-dismiss="offcanvas" class="k-btn k-btn--ghost">{{ translate('cancel') }}</button>
            <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('put_it_into_the_folder') }}</button>
        </footer>
    </div>
</form>

<form action="{{ route('admin.system-setup.file-manager.image-upload') }}" method="post" enctype="multipart/form-data" novalidate="novalidate"
      class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate">
    @csrf
    <div class="offcanvas offcanvas-end k-bring" tabindex="-1" id="offcanvasImageUpload" aria-labelledby="offcanvasImageUploadLabel">
        <header class="offcanvas-header">
            <h2 id="offcanvasImageUploadLabel">{{ translate('add_pictures') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body">
            <p class="k-bring__where"><x-k.icon name="folder" :size="18" />{{ translate('they_go_into_this_folder') }}: <b>{{ $itsFolder === '' || $itsFolder === 'public' ? translate('all_folders') : $itsFolder }}</b></p>
            <input type="text" name="path" value="{{ base64_decode($targetFolder) }}" hidden>
            <input type="text" name="storage" value="{{ $storage }}" hidden>
            <div class="file-upload-parent k-bring__place">
                <div class="custom-file-upload k-zip">
                    <input type="file" data-picture="any_picture" name="images[]" id="images-input-file" required data-required-msg="{{ translate('image_field_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats() }}" multiple aria-label="{{ translate('drop_one_or_more_pictures_here') }}">
                    <span class="k-zip__prints" aria-hidden="true"><i></i><i></i><i><x-k.icon name="image" :size="26" /></i></span>
                    <b>{{ translate('drop_one_or_more_pictures_here') }}</b>
                    <span class="k-btn k-btn--secondary trigger_input_btn">{{ translate('choose_pictures') }}</span>
                </div>
                <div class="file-preview-list k-zip__chosen"></div>
            </div>
            <x-media-guide for="any_picture" />
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <button type="reset" data-bs-dismiss="offcanvas" class="k-btn k-btn--ghost">{{ translate('cancel') }}</button>
            <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('put_it_into_the_folder') }}</button>
        </footer>
    </div>
</form>
