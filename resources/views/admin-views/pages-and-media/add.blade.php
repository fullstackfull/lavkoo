@extends('layouts.admin.app')

@section('title', translate('Add_New_Page'))

@push('css_or_js')
    <link href="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.css') }}" rel="stylesheet">
@endpush

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Add_New_Page')" :subtitle="translate('write_it_as_customers_will_read_it')" :back="route('admin.pages-and-media.list')" :backLabel="translate('Business_Pages')" />

        <form action="{{ route('admin.pages-and-media.add') }}" method="post" enctype="multipart/form-data" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            <x-k.bench class="k-bench--side-last">
                @include('admin-views.pages-and-media.partials._sheet', ['businessPage' => null])
                <x-slot:side>
                    <section class="k-pane k-folio-side">
                        <x-k.line :label="translate('customers_read_it')" for="page-status" kind="switch" :hint="translate('off_it_waits_in_the_panel_and_nobody_else_sees_it')">
                            <label class="switcher" for="page-status">
                                <input type="checkbox" class="switcher_input" name="status" value="1" id="page-status" checked>
                                <span class="switcher_control"></span>
                            </label>
                        </x-k.line>
                        <p class="k-folio-side__note">{{ translate('its_address_is_made_from_the_title_when_it_is_saved') }}</p>
                        <x-k.step-up id="page-new" action="legal_page" class="k-folio-side__proof" />
                    </section>
                </x-slot:side>
            </x-k.bench>

            <x-k.save making>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/quill-editor.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/libs/quill-editor/business-pages-quill-editor-init.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/pages-and-media/page-setup-add.js') }}"></script>
@endpush
