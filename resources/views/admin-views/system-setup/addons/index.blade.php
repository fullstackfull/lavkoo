@extends('layouts.admin.app')

@section('title', translate('System_Addons'))

@section('content')
    @php($conditionOne=checkUploadMaxFileSizeLimit(limit: 20))
    @php($conditionTwo=checkPostMaxFileSizeLimit(limit: 20))
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('System_Addons')" :subtitle="translate('parts_that_are_plugged_into_the_shop_and_pulled_out_again')" />

        @include('admin-views.system-setup.addons.partials._addons-list')

        <form enctype="multipart/form-data" id="addon-upload-form" action="{{ route('admin.system-setup.addon.upload') }}" method="POST" novalidate
              class="k-pane k-sheet k-update k-plugging form-advance-validation form-advance-inputs-validation form-advance-file-validation">
            @csrf
            <div class="k-update__server">
                <h2 class="k-plugging__name">{{ translate('bring_a_new_part') }}</h2>
                <span class="k-plugging__lead">{{ translate('it_comes_as_a_zip_file_and_waits_switched_off_until_you_plug_it_in') }}</span>
                @include('admin-views.system-setup.partials._what-the-server-allows', ['needed' => 20])
            </div>
            <div class="k-update__file file-upload-parent {{ $conditionOne && $conditionTwo ? "" : 'disabled' }}">
                <div class="custom-file-upload k-zip">
                    <input type="file" data-picture="software_archive" data-required-msg="{{ translate('only_zip_file_is_allowed') }}" data-max-size="{{ getFileUploadMaxSize(type: 'file') }}"
                           accept=".zip,application/zip,application/x-zip-compressed,application/octet-stream" name="file_upload" id="input-file" data-k-name="{{ translate('the_zip_file') }}" aria-label="{{ translate('drop_the_zip_file_here') }}" required>
                    <x-k.scene name="parcel" :height="84" />
                    <b>{{ translate('drop_the_zip_file_here') }}</b>
                    <small>{{ translate('at_most') }}: <bdi dir="ltr">{{ getFileUploadMaxSize(type: 'file') }} MB</bdi></small>
                    <span class="k-btn k-btn--secondary trigger_input_btn">{{ translate('Select_File') }}</span>
                </div>
                <div class="file-preview-list k-zip__chosen"></div>
                <div id="file-upload-config" data-icon-src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/icons/file-view.png') }}"></div>
                <div class="d--none progress-bar-container k-zip__way">
                    <p><span>{{ translate('it_is_on_its_way') }}</span><b class="upload-progress-label"></b></p>
                    <div class="progress" role="progressbar" aria-label="{{ translate('it_is_on_its_way') }}" aria-valuemin="0" aria-valuemax="100"><i class="upload-progress-bar"></i></div>
                </div>
                <x-media-guide for="software_archive" />
            </div>
            <x-k.save :making="true" :said="$conditionOne && $conditionTwo ? null : translate('the_server_does_not_let_a_file_this_big_in_yet')">
                <a href="{{ route('admin.system-setup.addon.index') }}" class="k-btn k-btn--ghost">{{ translate('cancel') }}</a>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" {{ $conditionOne && $conditionTwo ? '' : 'disabled' }} class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('bring_it_in') }}</button>
            </x-k.save>
        </form>
    </div>

    <div class="modal fade k-dialog" id="activatedThemeModal" tabindex="-1" role="dialog" aria-label="{{ translate('activate') }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content" id="activateData"></div></div>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/addon.js') }}"></script>
@endpush
