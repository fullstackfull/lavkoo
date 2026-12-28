@extends('layouts.admin.app')

@section('title', translate('Firebase_Configuration'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Firebase_Configuration')">
            <x-slot:actions><button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#firebase-auth-modal"><x-k.icon name="search" :size="16" />{{ translate('where_to_get_this_information') }}</button></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.third-party._third-party-firebase-menu')
        @include('admin-views.third-party.firebase-configuration._what-it-carries')

        <form action="{{ route('admin.third-party.firebase-configuration.setup') }}" method="post" enctype="multipart/form-data">
            @csrf
            <ol class="k-ladder">
                <li id="k-fire-account">
                    <header><h3>{{ translate('service_account_content') }}</h3><p>{{ translate('the_paper_firebase_gives_you_as_a_file_copied_whole_from_the_first_brace_to_the_last') }}</p></header>
                    <label class="visually-hidden" for="fire-account">{{ translate('service_account_content') }}</label>
                    <textarea name="push_notification_key" id="fire-account" class="form-control k-paper-of-braces" dir="ltr" spellcheck="false" autocomplete="off" rows="10" placeholder='{ "type": "service_account", … }' required>{{ showDemoModeInputValue(value: app(\App\Services\Settings\MaskedCredentials::class)->shown(key: 'push_notification_key', value: $pushNotificationKey)) }}</textarea>
                </li>
                <li id="k-fire-values">
                    <header><h3>{{ translate('the_values_of_the_web_app') }}</h3><p>{{ translate('here_fill_up_the_following_data_&_setup_the_firebase_to_work_properly_the_notifications_of_your_system') }}.</p></header>
                    <div class="k-fields">
                        <x-k.field :label="translate('Api_Key')" for="fire-apiKey">
                            <input type="text" id="fire-apiKey" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="apiKey" value="{{ showDemoModeInputValue(value: $configData?->apiKey) }}">
                        </x-k.field>
                        <x-k.field :label="translate('Auth_Domain')" for="fire-authDomain">
                            <input type="text" id="fire-authDomain" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="authDomain" value="{{ showDemoModeInputValue(value: $configData?->authDomain) }}">
                        </x-k.field>
                        <x-k.field :label="translate('Project_ID')" for="fire-projectId">
                            <input type="text" id="fire-projectId" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="projectId" value="{{ showDemoModeInputValue(value: $configData?->projectId ?? '') }}">
                        </x-k.field>
                        <x-k.field :label="translate('Storage_Bucket')" for="fire-storageBucket">
                            <input type="text" id="fire-storageBucket" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="storageBucket" value="{{ showDemoModeInputValue(value: $configData?->storageBucket) }}">
                        </x-k.field>
                        <x-k.field :label="translate('Messaging_Sender_ID')" for="fire-messagingSenderId">
                            <input type="text" id="fire-messagingSenderId" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="messagingSenderId" value="{{ showDemoModeInputValue(value: $configData?->messagingSenderId) }}">
                        </x-k.field>
                        <x-k.field :label="translate('App_ID')" for="fire-appId">
                            <input type="text" id="fire-appId" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="appId" value="{{ showDemoModeInputValue(value: $configData?->appId) }}">
                        </x-k.field>
                        <x-k.field :label="translate('Measurement_ID')" for="fire-measurementId">
                            <input type="text" id="fire-measurementId" dir="ltr" autocomplete="off" spellcheck="false" class="form-control" name="measurementId" value="{{ showDemoModeInputValue(value: $configData?->measurementId) }}">
                        </x-k.field>
                    </div>
                </li>
                <li>
                    <header><h3>{{ translate('the_words_of_the_notices') }}</h3><p>{{ translate('to_send_notifications_properly_you_can_setup_notification_text_from') }} <a href="{{route('admin.push-notification.index')}}" target="_blank">{{ translate('notification') }}</a>.</p></header>
                </li>
            </ol>
            <x-k.step-up id="firebase-configuration" action="credential_change" />
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('Reset') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('Save_information') }}</button>
            </x-k.save>
        </form>
    </div>

    <x-k.dialog id="firebase-auth-modal" scene="lock" :title="translate('Instructions')">
        <div class="modal-body">
            <p>{{ translate('for_configuring_otp_in_the_firebase,_you_must_create_a_firebase_project_first.') }} {{ translate('if_you_have_not_created_any_project_for_your_application_yet,_please_create_a_project_first.') }}</p>
            <p>{{ translate('Now_go_the') }} <a href="https://console.firebase.google.com/" target="_blank" rel="noopener">{{ translate('Firebase_console') }}</a> {{ translate('and_follow_the_instructions_below') }}</p>
            <ol class="k-told-steps">
                <li>{{ translate('go_to_your_firebase_project.') }}</li>
                <li>{{ translate('navigate_to_the_build_menu_from_the_left_sidebar_and_select_authentication.') }}</li>
                <li>{{ translate('get_started_the_project_and_go_to_the_sign-in_method_tab.') }}</li>
                <li>{{ translate('from_the_sign_in_providers_section,_select_the_phone_option.') }}</li>
                <li>{{ translate('ensure_to_enable_the_method_phone_and_press_save.') }}</li>
            </ol>
        </div>
        <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
    </x-k.dialog>
    @include("layouts.admin.partials.offcanvas._firebase-config-setup")
@endsection
