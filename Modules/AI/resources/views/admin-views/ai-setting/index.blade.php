@extends('layouts.admin.app')

@section('title', translate('AI_Configuration'))

@php
    $isOn = $AiSetting && $AiSetting->status == 1;
    $isReady = filled($AiSetting?->api_key) && filled($AiSetting?->organization_id);
    $masked = app(\App\Services\Settings\MaskedCredentials::class);
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('AI_Setup')" />
        @include('ai::admin-views.ai-setting._ai-setup-menu')

        <form action="{{ route('admin.third-party.ai-setting.store') }}" method="post" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate data-k-bench>
            @csrf
            <section class="k-pane k-night k-stage k-writer" aria-labelledby="k-writer-name">
                <div class="k-writer__said">
                    <h2 id="k-writer-name">{{ $isOn ? translate('the_ai_writes_for_the_shop') : ($isReady ? translate('the_ai_rests') : translate('the_ai_waits_for_its_key')) }}</h2>
                    <p>{{ translate('it_writes_names_descriptions_and_search_words_of_products_from_a_few_words_or_from_a_picture') }}</p>
                    <label class="k-courier__switch" for="ai-status-id">
                        <span class="switcher">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" {{ $isOn ? 'checked' : '' }} name="status" id="ai-status-id"
                                   data-modal-type="input-change"
                                   data-on-title="{{ asked(translate('Do_you_want_to_activate_AI_feature'))}}"
                                   data-off-title="{{ asked(translate('Do_you_want_to_deactivate_AI_feature'))}}"
                                   data-on-message="<p>{{ translate('Enabling this will activate AI features in admin, vendor panel, and vendor app') }}</p>"
                                   data-off-message="<p>{{ translate('Disabling this will hide AI features from admin, vendor panel, and vendor app') }}</p>"
                                   data-on-button-text="{{ translate('Activate') }}"
                                   data-off-button-text="{{ translate('Deactivate') }}">
                            <span class="switcher_control"></span>
                        </span>
                        {{ translate('AI_Status') }}
                    </label>
                    <dl class="k-writer__limits">
                        <dt>{{ translate('times_for_each_vendor_each_month') }}</dt>
                        <dd><a href="{{ route('admin.third-party.ai-setting.vendors-usage-limits') }}">{{ translate('written_from_words') }}: <b class="k-num">{{ (int) ($AiSetting->generate_limit ?? 0) }}</b></a></dd>
                        <dd><a href="{{ route('admin.third-party.ai-setting.vendors-usage-limits') }}">{{ translate('written_from_a_picture') }}: <b class="k-num">{{ (int) ($AiSetting->image_upload_limit ?? 0) }}</b></a></dd>
                    </dl>
                </div>
                {{-- A product page that is being written: it writes while the AI is on, and lies empty while it is not. --}}
                <div @class(['k-sheetlet', 'is-writing' => $isOn]) aria-hidden="true">
                    <span class="k-sheetlet__picture"><x-k.scene name="bottle_full" :height="150" /></span>
                    <span class="k-sheetlet__title"><i></i></span>
                    <span class="k-sheetlet__text"><i></i><i></i><i></i></span>
                    <span class="k-sheetlet__words"><i></i><i></i><i></i></span>
                    <span class="k-sheetlet__pen"><x-k.icon name="sparkles" :size="20" /></span>
                </div>
            </section>

            <div class="k-sheet">
                <x-k.part :title="translate('the_accounts_of_openai')" :lead="translate('Fill_up_the_necessary_info_to_activate_AI_feature')">
                    <x-k.line :label="translate('OpenAI_API_Key')" for="api_key" :hint="translate('Sign in to OpenAI, create an API key, and use it here.')" required>
                        <div class="input-group" dir="ltr">
                            <input type="password" autocomplete="off" id="api_key" name="api_key" class="form-control"
                                   value="{{ showDemoModeInputValue(value: $masked->shown(key: 'api_key', value: $AiSetting->api_key ?? '')) }}"
                                   data-required-msg="{{ translate('api_key_field_is_required') }}" placeholder="{{ translate('Type_API_Key') }}" required>
                            <div class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                        </div>
                    </x-k.line>
                    <x-k.line :label="translate('OpenAI_Organization_ID')" for="organization_id" :hint="translate('Get your OpenAI Organization ID and enter it here for access and billing.')" required>
                        <input type="text" dir="ltr" id="organization_id" name="organization_id" class="form-control"
                               data-required-msg="{{ translate('organization_id_field_is_required') }}"
                               value="{{ showDemoModeInputValue(value: $AiSetting->organization_id ?? '') }}" placeholder="{{ translate('Type_Organization_Id') }}" required>
                    </x-k.line>
                    <x-k.line :label="translate('model')" for="ai_model" :hint="translate('left_empty_the_shipped_default_is_used') . '.'">
                        <input type="text" dir="ltr" id="ai_model" name="model" class="form-control" maxlength="96"
                               value="{{ $AiSetting->model ?? '' }}" placeholder="{{ \Modules\AI\AIProviders\OpenAIProvider::DEFAULT_MODEL }}">
                    </x-k.line>
                    <x-k.line :label="translate('temperature') . ' (0–2)'" for="ai_temperature" :hint="translate('lower_is_more_literal_higher_is_more_inventive') . '.'">
                        <input type="number" step="0.1" min="0" max="2" dir="ltr" id="ai_temperature" name="temperature" class="form-control"
                               value="{{ $AiSetting->temperature ?? '' }}" placeholder="{{ \Modules\AI\AIProviders\OpenAIProvider::DEFAULT_TEMPERATURE }}">
                    </x-k.line>
                </x-k.part>
                <x-k.step-up id="ai-setting" action="credential_change" />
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
