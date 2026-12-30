@extends('layouts.admin.app')

@section('title', translate('Setup_AI_Usage_Limit_For_Customers'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('AI_Setup')" />
        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <form action="{{ route('admin.third-party.ai-setting.customers-usage-limits-update') }}" method="post" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate data-k-bench>
            @csrf
            <section class="k-pane k-night k-stage k-booklets" aria-labelledby="k-booklets-name">
                <header>
                    <h2 id="k-booklets-name">{{ translate('a_booklet_for_each_customer') }}</h2>
                    <p>{{ translate('one_leaf_is_torn_off_each_time_the_ai_writes') }} {{ translate('with_0_nobody_may_use_it') }}</p>
                </header>
                <div class="k-booklets__two">
                    <section class="k-booklet" aria-labelledby="k-booklet-customer_generate_limit">
                        <div class="k-booklet__leaf">
                            <span class="k-booklet__staple" aria-hidden="true"></span>
                            <h3 id="k-booklet-customer_generate_limit"><x-k.icon name="text" :size="20" />{{ translate('written_from_words') }}</h3>
                            <input type="number" id="customer_generate_limit" name="customer_generate_limit" class="form-control no-negative-symbol" min="0" value="{{ old('customer_generate_limit', showDemoModeInputValue(value: $AiSetting->customer_generate_limit ?? 0)) }}" placeholder="{{ translate('Type_Data_Generate_Limit') }}">
                            <span data-k-when="customer_generate_limit">{{ translate('times_for_each_customer_each_month') }}</span>
                            <span class="is-bad" data-k-when="!customer_generate_limit">{{ translate('it_is_closed_for_everybody') }}</span>
                        </div>
                        <div class="k-booklet__said">
                            <label for="customer_generate_limit">{{ translate('Limit_For_Section_Wise_Data_Generation') }}</label>
                            <p>{{ translate('set_the_maximum_number_of_AI_generated_content_requests_allowed_for_customers.') }}</p>
                        </div>
                    </section>
                    <section class="k-booklet" aria-labelledby="k-booklet-customer_image_upload_limit">
                        <div class="k-booklet__leaf">
                            <span class="k-booklet__staple" aria-hidden="true"></span>
                            <h3 id="k-booklet-customer_image_upload_limit"><x-k.icon name="image" :size="20" />{{ translate('written_from_a_picture') }}</h3>
                            <input type="number" id="customer_image_upload_limit" name="customer_image_upload_limit" class="form-control no-negative-symbol" min="0" value="{{ old('customer_image_upload_limit', showDemoModeInputValue(value: $AiSetting->customer_image_upload_limit ?? 0)) }}" placeholder="{{ translate('Type_Image_Upload_Limit') }}">
                            <span data-k-when="customer_image_upload_limit">{{ translate('times_for_each_customer_each_month') }}</span>
                            <span class="is-bad" data-k-when="!customer_image_upload_limit">{{ translate('it_is_closed_for_everybody') }}</span>
                        </div>
                        <div class="k-booklet__said">
                            <label for="customer_image_upload_limit">{{ translate('Limit_For_Image_Based_Data_Generation') }}</label>
                            <p>{{ translate('define_how_many_images_can_be_uploaded_using_the_AI_system_for_customers.') }}</p>
                        </div>
                    </section>
                </div>
            </section>
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save') }}</button>
            </x-k.save>
        </form>
    </div>

    @include('layouts.admin.partials.offcanvas._view-guideline-button')
    @include('ai::admin-views.ai-setting._ai-setup-view-guideline')
@endsection
