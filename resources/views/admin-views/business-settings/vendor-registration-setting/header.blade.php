@extends('layouts.admin.app')

@section('title', translate('vendor_registration'))

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid k-invite">
        @include('admin-views.business-settings.vendor-registration-setting.partial.inline-menu')
        <form action="{{route('admin.pages-and-media.vendor-registration-settings.index')}}" method="post" enctype="multipart/form-data" class="k-invite__sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            <header class="k-invite__head">
                <div>
                    <h2>{{ translate('header_section') }}</h2>
                    <p>{{ translate('it_stands_beside_the_form_and_is_the_first_thing_a_seller_reads_it_is_always_shown') }}</p>
                </div>
            </header>
            <div class="k-invite__door">
                <div class="k-pane k-night k-invite__side">
                    @include('admin-views.business-settings.vendor-registration-setting.partial._words', [
                        'title' => $vendorRegistrationHeader?->title, 'titleMissing' => translate('title_field_is_required'), 'titleHelp' => translate('Enter_a_brief,_catchy_title_that_explains_what_this_section_is_about_for_the_vendor_registration_page.'),
                        'lines' => $vendorRegistrationHeader?->sub_title, 'linesMost' => 160, 'linesMissing' => translate('sub_title_field_is_required'), 'linesHelp' => translate('Provide_a_subtitle_that_gives_additional_context_or_details_under_the_main_title._Keep_it_clear_and_concise.'),
                    ])
                    @php
                        $imagePath = imagePathProcessing(imageData: $vendorRegistrationHeader?->image, path: 'vendor-registration-setting');
                    @endphp
                    <x-k.drop shape="930/720" fit="contain" :src="!empty($imagePath['path']) ? getStorageImages(path: $imagePath, type: 'backend-placeholder') : ''">
                        <input type="file" data-picture="join_picture" name="image" class="upload-file__input single_file_input" aria-label="{{ translate('Header_Image') }}"
                               data-max-size="{{ getFileUploadMaxSize() }}"
                               data-required-msg="{{ translate('header_image_is_required') }}"
                               accept="{{getFileUploadFormats(skip: '.svg,.gif')}}"  value="{{ getStorageImages(path:$imagePath,type: 'backend-placeholder') ?? '' }}" {{ !empty($imagePath['path']) ? '' : 'required' }}>
                    </x-k.drop>
                    <x-media-guide for="join_picture" />
                </div>
                <div class="k-invite__form" aria-hidden="true">
                    <b>{{ translate('create_an_account') }}</b>
                    <i></i><i></i><i></i><i></i><em></em>
                </div>
            </div>
            @include('admin-views.business-settings.vendor-registration-setting.partial._save')
        </form>
    </div>

    @include("layouts.admin.partials.offcanvas._vendor-reg-header")
@endsection
