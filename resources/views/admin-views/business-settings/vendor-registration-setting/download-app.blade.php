@extends('layouts.admin.app')

@section('title', translate('vendor_registration'))

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid k-invite">
        @include('admin-views.business-settings.vendor-registration-setting.partial.inline-menu')

        <div class="k-invite__sheet">
            <form action="{{route('admin.pages-and-media.vendor-registration-settings.download-app') }}" method="post"
                  enctype="multipart/form-data" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                <input type="hidden" name="section_type" value="title_section">
                @include('admin-views.business-settings.vendor-registration-setting.partial._head', [
                    'title' => translate('download_App'), 'lead' => translate('the_shop_in_the_sellers_pocket_what_the_app_does_for_him_and_where_it_is_found'),
                    'switch' => 'download-app-status', 'isShown' => isset($downloadVendorApp->status) && $downloadVendorApp?->status == 1,
                ])
                <div class="k-pane k-invite__pocket">
                    @include('admin-views.business-settings.vendor-registration-setting.partial._words', [
                        'title' => $downloadVendorApp?->title, 'titleSaid' => translate('section_title'), 'titleMissing' => translate('title_is_required'), 'titleHelp' => translate('Enter_the_main_title_for_this_section.Keep_it_short_and_engaging_it_should_clearly_tell_vendors_this_section_is_about_downloading_your_seller_app.'),
                        'lines' => $downloadVendorApp?->sub_title, 'linesMost' => 160, 'linesMissing' => translate('Sub_Title_is_required'), 'linesHelp' => translate('Add_a_brief_description_highlighting_the_benefits_of_your_vendor_app_such_as_easy_setup,_managing_products,_tracking_sales,_and_reaching_more_customers.'),
                    ])
                    <div>
                        @php
                            $imagePath = imagePathProcessing(imageData:$downloadVendorApp?->image, path: 'vendor-registration-setting');
                        @endphp
                        <x-k.drop shape="930/720" fit="contain" :src="!empty($imagePath['path']) ? getStorageImages(path: $imagePath, type: 'backend-basic') : ''">
                            <input type="file" data-picture="join_picture" name="image" class="upload-file__input single_file_input" aria-label="{{ translate('section_Image') }}"
                                   accept="{{getFileUploadFormats(skip: '.svg,.gif')}}"
                                   data-max-size="{{ getFileUploadMaxSize() }}"
                                   data-required-msg="{{ translate('image_field_is_required') }}"
                                   value="{{ getStorageImages(path:imagePathProcessing(imageData: $downloadVendorApp?->image, path: 'vendor-registration-setting'),type: 'backend-basic') ?? '' }}" {{ !empty($imagePath['path']) ? '' : 'required' }}>
                        </x-k.drop>
                        <x-media-guide for="join_picture" />
                    </div>
                </div>
                @include('admin-views.business-settings.vendor-registration-setting.partial._save')
            </form>

            <form action="{{route('admin.pages-and-media.vendor-registration-settings.download-app') }}" method="post" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="section_type" value="link_section">
                <header class="k-invite__head">
                    <div>
                        <h2>{{ translate('where_the_app_is_found') }}</h2>
                        <p>{{ translate('a_button_that_is_on_needs_its_link_open_each_once_to_be_sure_it_leads_to_your_app') }}</p>
                    </div>
                </header>
                <div class="k-invite__stores">
                    @foreach ([
                        ['google', 'Google Play', translate('For_android'), $downloadVendorApp?->download_google_app ?? '', isset($downloadVendorApp?->download_google_app_status) && $downloadVendorApp?->download_google_app_status == 1, 'https://play.google.com/store/apps/…'],
                        ['apple', 'App Store', translate('For_iOS'), $downloadVendorApp?->download_apple_app ?? '', isset($downloadVendorApp?->download_apple_app_status) && $downloadVendorApp?->download_apple_app_status == 1, 'https://apps.apple.com/…'],
                    ] as [$house, $houseSaid, $phone, $link, $isOn, $like])
                        <section class="k-pane k-invite__store" aria-labelledby="store-{{ $house }}">
                            <header>
                                <h3 id="store-{{ $house }}"><bdi>{{ $houseSaid }}</bdi><small>{{ $phone }}</small></h3>
                                <label class="switcher">
                                    <input type="checkbox" name="download_{{ $house }}_app_status" value="1" class="switcher_input" aria-label="{{ translate('show_the_button') }}: {{ $houseSaid }}" data-k-name="{{ $houseSaid }}" {{ old('_token') ? (old('download_' . $house . '_app_status') ? 'checked' : '') : ($isOn ? 'checked' : '') }}>
                                    <span class="switcher_control"></span>
                                </label>
                            </header>
                            <x-k.field :label="translate('download_link')" :for="'link-' . $house" :error="$errors->first('download_' . $house . '_app')">
                                <input type="url" name="download_{{ $house }}_app" id="link-{{ $house }}" class="form-control" dir="ltr" value="{{ old('download_' . $house . '_app', $link) }}" placeholder="{{ $like }}">
                            </x-k.field>
                        </section>
                    @endforeach
                </div>
                @include('admin-views.business-settings.vendor-registration-setting.partial._save')
            </form>
        </div>
    </div>

    @include("layouts.admin.partials.offcanvas._vendor-reg-download-app")
@endsection
