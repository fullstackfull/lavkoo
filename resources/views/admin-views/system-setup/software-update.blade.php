@extends('layouts.admin.app')

@section('title', translate('Software_Update'))

@section('content')
    @php($conditionOne=checkUploadMaxFileSizeLimit(limit: 200))
    @php($conditionTwo=checkPostMaxFileSizeLimit(limit: 200))
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Software_Update')" />
        @include('admin-views.system-setup.system-settings-inline-menu')

        <form action="{{ route('admin.system-setup.software-update') }}" method="post" enctype="multipart/form-data" id="software-update-form" class="k-pane k-sheet k-update"
              data-redirect-route="{{ route('home') }}" data-input-warning="{{ translate('Please_upload_the_file_first') }}">
            @csrf
            <div class="k-update__now">
                <span>{{ translate('this_shop_runs_on') }}</span>
                <b dir="ltr">{{ SOFTWARE_VERSION }}</b>
                <a target="_blank" href="{{ 'https://codecanyon.net/item/6valley-multivendor-ecommerce-complete-ecommerce-mobile-app-web-and-admin-panel/31448597' }}">{{ translate('see_what_the_newest_version_brings') }}<x-k.icon name="external" :size="15" /></a>
                <ol>
                    <li>{{ translate('take_a_backup_of_the_database_and_the_files') }}</li>
                    <li>{{ translate('put_the_zip_file_of_the_new_version_here') }}</li>
                    <li>{{ translate('leave_this_page_open_until_the_shop_opens_by_itself') }}</li>
                </ol>
            </div>

            <div class="k-update__file file-upload-parent {{ $conditionOne && $conditionTwo ? "" : 'disabled' }}">
                <div class="custom-file-upload k-zip">
                    <input type="file" data-picture="software_archive" accept=".zip" data-max-file-size="512MB" name="update_file" id="input-file" data-k-name="{{ translate('the_zip_file') }}" aria-label="{{ translate('put_the_zip_file_of_the_new_version_here') }}">
                    <x-k.scene name="parcel" :height="96" />
                    <b>{{ translate('drop_the_zip_file_here') }}</b>
                    <span class="k-btn k-btn--secondary trigger_input_btn">{{ translate('Select_File') }}</span>
                </div>
                <div class="file-preview-list k-zip__chosen"></div>
                <div id="file-upload-config" data-icon-src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/icons/file-view.png') }}"></div>
                <div class="d--none progress-bar-container k-zip__way">
                    <p><span>{{ translate('the_file_is_on_its_way') }}</span><b class="upload-progress-label"></b></p>
                    <div class="progress" role="progressbar" aria-label="{{ translate('the_file_is_on_its_way') }}" aria-valuemin="0" aria-valuemax="100"><i class="upload-progress-bar"></i></div>
                </div>
                <x-media-guide for="software_archive" />
            </div>

            <div class="k-update__server">
                @include('admin-views.system-setup.partials._what-the-server-allows', ['needed' => 200])
                <div class="k-fields">
                    <x-k.field class="form-group" :label="translate('buyer')" for="username"><input type="text" class="form-control" dir="ltr" id="username" value="{{ env('BUYER_USERNAME') }}" name="username" required readonly></x-k.field>
                    <x-k.field class="form-group" :label="translate('purchase_code')" for="purchase_key"><input type="password" class="form-control" dir="ltr" id="purchase_key" value="{{env('PURCHASE_CODE')}}" name="purchase_key" autocomplete="off" required readonly></x-k.field>
                </div>
            </div>

            <x-k.save :making="true" :said="$conditionOne && $conditionTwo ? null : translate('the_server_does_not_let_a_file_this_big_in_yet')">
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('cancel') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" {{ $conditionOne && $conditionTwo ? '' : 'disabled' }} class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('update_the_shop') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._software-update-setup")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/system-setup/system-setup.js') }}"></script>
@endpush
