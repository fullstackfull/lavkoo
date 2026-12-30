@extends('layouts.admin.app')

@section('title', translate('Setup_AI_Usage_Limit_For_Vendors'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('AI_Setup')" />
        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <form action="{{ route('admin.third-party.ai-setting.vendors-usage-limits-update') }}" method="post" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate data-k-bench>
            @csrf
            <div class="k-lots">
                <header><h2>{{ translate('Vendor_Limits_On_Using_AI') }}</h2><p>{{ translate('Set_how_many_times_AI_can_generate_data_from_the_vendor_panel_or_app') }}. {{ translate('with_0_nobody_may_use_it') }}</p></header>
                @component('ai::admin-views.ai-setting._lot', ['field' => 'generate_limit', 'limit' => (int) ($AiSetting->generate_limit ?? 0), 'name' => translate('written_from_words'), 'icon' => 'text', 'label' => translate('Limit_For_Section_Wise_Data_Generation'), 'hint' => translate('set_the_maximum_number_of_AI_generated_content_requests_allowed_for_vendors.'), 'times' => translate('times_for_each_vendor_each_month'), 'used' => $used['words']])
                    <input type="number" id="generate_limit" name="generate_limit" class="form-control no-negative-symbol" min="0" value="{{ old('generate_limit', showDemoModeInputValue(value: $AiSetting->generate_limit ?? 0)) }}" placeholder="{{ translate('Type_Data_Generate_Limit') }}">
                @endcomponent
                @component('ai::admin-views.ai-setting._lot', ['field' => 'image_upload_limit', 'limit' => (int) ($AiSetting->image_upload_limit ?? 0), 'name' => translate('written_from_a_picture'), 'icon' => 'image', 'label' => translate('Limit_For_Image_Based_Data_Generation'), 'hint' => translate('define_how_many_images_can_be_uploaded_using_the_AI_system_for_vendors.'), 'times' => translate('times_for_each_vendor_each_month'), 'used' => $used['pictures']])
                    <input type="number" id="image_upload_limit" name="image_upload_limit" class="form-control no-negative-symbol" min="0" value="{{ old('image_upload_limit', showDemoModeInputValue(value: $AiSetting->image_upload_limit ?? 0)) }}" placeholder="{{ translate('Type_Image_Upload_Limit') }}">
                @endcomponent
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save') }}</button>
                </x-k.save>
            </div>
        </form>
    </div>

    @include('layouts.admin.partials.offcanvas._view-guideline-button')
    @include('ai::admin-views.ai-setting._ai-setup-view-guideline')
@endsection
