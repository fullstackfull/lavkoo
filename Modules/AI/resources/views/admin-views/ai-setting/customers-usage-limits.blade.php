@extends('layouts.admin.app')

@section('title', translate('Setup_AI_Usage_Limit_For_Customers'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('AI_Setup')" />
        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <form action="{{ route('admin.third-party.ai-setting.customers-usage-limits-update') }}" method="post" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate data-k-bench>
            @csrf
            <div class="k-lots">
                <header><h2>{{ translate('Customer_Limits_On_Using_AI') }}</h2><p>{{ translate('Set_how_many_times_AI_can_generate_data_from_the_customer_panel_or_app') }}. {{ translate('with_0_nobody_may_use_it') }}</p></header>
                @component('ai::admin-views.ai-setting._lot', ['field' => 'customer_generate_limit', 'limit' => (int) ($AiSetting->customer_generate_limit ?? 0), 'name' => translate('written_from_words'), 'icon' => 'text', 'label' => translate('Limit_For_Section_Wise_Data_Generation'), 'hint' => translate('set_the_maximum_number_of_AI_generated_content_requests_allowed_for_customers.'), 'times' => translate('times_for_each_customer'), 'used' => null])
                    <input type="number" id="customer_generate_limit" name="customer_generate_limit" class="form-control no-negative-symbol" min="0" value="{{ old('customer_generate_limit', showDemoModeInputValue(value: $AiSetting->customer_generate_limit ?? 0)) }}" placeholder="{{ translate('Type_Data_Generate_Limit') }}">
                @endcomponent
                @component('ai::admin-views.ai-setting._lot', ['field' => 'customer_image_upload_limit', 'limit' => (int) ($AiSetting->customer_image_upload_limit ?? 0), 'name' => translate('written_from_a_picture'), 'icon' => 'image', 'label' => translate('Limit_For_Image_Based_Data_Generation'), 'hint' => translate('define_how_many_images_can_be_uploaded_using_the_AI_system_for_customers.'), 'times' => translate('times_for_each_customer'), 'used' => null])
                    <input type="number" id="customer_image_upload_limit" name="customer_image_upload_limit" class="form-control no-negative-symbol" min="0" value="{{ old('customer_image_upload_limit', showDemoModeInputValue(value: $AiSetting->customer_image_upload_limit ?? 0)) }}" placeholder="{{ translate('Type_Image_Upload_Limit') }}">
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
