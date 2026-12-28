@extends('layouts.admin.app')

@section('title', translate('vendor_registration'))

@section('content')
    <x-k.area name="pages" script />
    <div class="content container-fluid k-invite">
        @include('admin-views.business-settings.vendor-registration-setting.partial.inline-menu')

        <form action="{{route('admin.pages-and-media.vendor-registration-settings.business-process')}}" method="post" enctype="multipart/form-data" class="k-invite__sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            @include('admin-views.business-settings.vendor-registration-setting.partial._head', [
                'title' => translate('business_Process'), 'lead' => translate('three_steps_from_the_form_to_the_first_sale'),
                'switch' => 'business-process-status', 'isShown' => isset($businessProcess->status) && $businessProcess?->status == 1,
            ])
            <div class="k-pane k-night k-invite__begin">
                @include('admin-views.business-settings.vendor-registration-setting.partial._words', [
                    'title' => $businessProcess?->title, 'titleMissing' => translate('title_is_required'), 'titleHelp' => translate('Enter_the_main_heading_for_the_business_process_section._This_should_briefly_summarize_the_steps_vendors_need_to_follow_to_start_selling.'),
                    'lines' => $businessProcess?->sub_title, 'linesMost' => 160, 'linesMissing' => translate('Description_is_required'), 'linesHelp' => translate('Provide_a_short_description_explaining_how_vendors_can_begin_selling_on_your_platform._Use_this_to_highlight_simplicity_and_benefits.'),
                ])
                <ol class="k-invite__steps">
                    @for($index = 1 ;$index <=3 ;$index++)
                        @php
                            $step = $businessProcessStep[$index-1] ?? null;
                            $imagePath = imagePathProcessing(imageData:isset($businessProcessStep[$index-1]) ? $businessProcessStep[$index-1]?->image : null, path: 'vendor-registration-setting');
                        @endphp
                        <li>
                            <b class="k-num" aria-hidden="true">{{ $index }}</b>
                            <x-k.drop fit="contain" :src="!empty($imagePath['path']) ? getStorageImages(path: $imagePath, type: 'backend-banner') : ''">
                                <input type="file" data-picture="join_step" name="section_{{$index}}_image" class="upload-file__input single_file_input" aria-label="{{ translate('picture_of_step') }} {{ $index }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-max-size="{{ getFileUploadMaxSize() }}" value="{{ getStorageImages(path:$imagePath,type: 'backend-banner') ?? '' }}">
                            </x-k.drop>
                            @include('admin-views.business-settings.vendor-registration-setting.partial._words', [
                                'title' => $step?->title, 'titleField' => 'section_' . $index . '_title', 'titleSaid' => translate('section_title'), 'titleMissing' => translate('section_'). $index. translate('_title_is_required'), 'titleHelp' => translate('Write_a_clear_and_engaging_title_for_this_step_of_the_process,such_as_Get_Registered_or_Upload_Products_Keep_it_short_and_action_oriented.'),
                                'lines' => $step?->description, 'linesField' => 'section_' . $index . '_description', 'linesMost' => 160, 'linesAsked' => translate('write_description').'...', 'linesMissing' => translate('section_'). $index. translate('_description_is_required'), 'linesHelp' => translate('Add_a_short_description_explaining_what_happens_in_this_step._Describe_what_the_vendor_should_do_or_expect._Limit_to_2–3_sentences.'),
                            ])
                            <x-media-guide for="join_step" />
                        </li>
                    @endfor
                </ol>
            </div>
            @include('admin-views.business-settings.vendor-registration-setting.partial._save')
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._vendor-reg-business-process")
@endsection
