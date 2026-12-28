@extends('layouts.admin.app')

@section('title', translate('vendor_registration'))
@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid k-invite">
        @include('admin-views.business-settings.vendor-registration-setting.partial.inline-menu')

        <div class="k-invite__sheet">
            <form action="{{route('admin.pages-and-media.vendor-registration-settings.with-us')}}" method="post" enctype="multipart/form-data" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                @include('admin-views.business-settings.vendor-registration-setting.partial._head', [
                    'title' => translate('Why_Sell_With_Us'), 'lead' => translate('a_heading_a_picture_and_your_reasons_one_under_the_other'),
                    'switch' => 'with-us-status', 'isShown' => isset($sellWithUs?->status) && $sellWithUs?->status == 1,
                ])
                <div class="k-pane k-invite__why">
                    @include('admin-views.business-settings.vendor-registration-setting.partial._words', [
                        'title' => $sellWithUs?->title, 'titleSaid' => translate('section_title'), 'titleMissing' => translate('title_is_required'), 'titleHelp' => translate('Write_the_title_for_the_Why_Sell_With_Us_section_that_will_appear_to_potential_vendors._Keep_it_compelling'),
                        'lines' => $sellWithUs?->sub_title, 'linesMost' => 50, 'linesMissing' => translate('Sub_Title_is_required'), 'linesHelp' => translate('A_brief_subtitle_explaining_the_benefits_for_the_vendor,_why_they_should_choose_to_sell_with_you'),
                    ])
                    <div>
                        @php
                            $imagePath = imagePathProcessing(imageData:$sellWithUs?->image, path: 'vendor-registration-setting');
                        @endphp
                        <x-k.drop shape="930/720" fit="contain" :src="!empty($imagePath['path']) ? getStorageImages(path: $imagePath, type: 'backend-banner') : ''">
                            <input type="file" data-picture="join_picture" name="image" class="upload-file__input single_file_input" aria-label="{{ translate('section_Image') }}" accept="{{getFileUploadFormats(skip: '.svg,.gif')}}" data-max-size="{{getFileUploadMaxSize()}}" value="{{ getStorageImages(path:$imagePath,type: 'backend-placeholder') ?? '' }}" {{ !empty($imagePath['path']) ? '' : 'required' }} data-required-msg="{{ translate('section_image_is_required') }}">
                        </x-k.drop>
                        <x-media-guide for="join_picture" />
                    </div>
                </div>
                @include('admin-views.business-settings.vendor-registration-setting.partial._save')
            </form>
            @include('admin-views.business-settings.vendor-registration-setting.add-reason')
        </div>
    </div>
    @include("layouts.admin.partials.offcanvas._vendor-reg-with-us")
@endsection
