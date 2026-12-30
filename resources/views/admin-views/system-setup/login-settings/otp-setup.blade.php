@extends('layouts.admin.app')

@section('title', translate('wrong_tries_and_waiting'))

@section('content')
    <x-k.area name="system" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('wrong_tries_and_waiting')" />
        @include('admin-views.system-setup.login-settings.partials.login-settings-menu')

        @php($firebaseOTPVerification = getWebConfig(name: 'firebase_otp_verification') ?? [])
        @include('admin-views.system-setup.login-settings.partials._nobody-waits')
        <form action="{{ route('admin.system-setup.login-settings.otp-setup') }}" method="post" enctype="multipart/form-data" id="update-settings"
              class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate"
              data-k-wrong-tries data-k-first="{{ translate('shut_at_the_first_wrong_try') }}" data-k-wrong="{{ translate('wrong_tries') }}" data-k-none="{{ translate('no_wait') }}"
              data-k-h="{{ translate('hours_short') }}" data-k-min="{{ translate('minutes_short') }}" data-k-s="{{ translate('seconds_short') }}">
            @csrf
            <x-k.part :title="translate('the_code_sent_to_a_phone')" scene="chat">
                <div class="k-tries" data-k-tries="maximum_otp_hit" data-k-shut="temporary_block_time" data-k-again="otp_resend_time" aria-live="polite">
                    <span class="k-tries__dots" data-k-tries-dots aria-hidden="true"></span>
                    <p class="k-tries__said" data-k-tries-said></p>
                    <x-k.icon name="lock" :size="20" />
                    <p class="k-tries__said"><small>{{ translate('shut_for') }}</small><b data-k-tries-shut></b></p>
                    <x-k.icon name="key" :size="20" />
                    <p class="k-tries__said"><small>{{ translate('then_the_count_begins_anew') }}</small>{{ translate('a_new_code_after') }}: <b data-k-tries-again></b></p>
                </div>
                <div class="k-fields k-part__fields">
                    <x-k.field :label="translate('wrong_tries_allowed')" for="maximum_otp_hit" class="form-group" required>
                        <input type="number" min="0" value="{{ $maximumOtpHit }}" name="maximum_otp_hit" id="maximum_otp_hit" class="form-control" dir="ltr" data-required-msg="{{ translate('maximum_otp_hit_is_required') }}" placeholder="5" required>
                    </x-k.field>
                    <x-k.field :label="translate('the_door_stays_shut_for_seconds')" for="temporary_block_time" class="form-group" required>
                        <input type="number" min="0" step="0.01" value="{{ $temporaryBlockTime }}" name="temporary_block_time" id="temporary_block_time" class="form-control" dir="ltr" data-required-msg="{{ translate('temporary_Block_Time_is_required') }}" placeholder="120" required>
                    </x-k.field>
                    <x-k.field :label="translate('a_new_code_can_be_asked_for_after_seconds')" for="otp_resend_time" class="form-group" required>
                        <input type="number" min="0" step="0.01" value="{{ $otpResendTime }}" name="otp_resend_time" id="otp_resend_time" class="form-control" dir="ltr" data-required-msg="{{ translate('otp_resend_time_is_required') }}" placeholder="60" required>
                        @if ($firebaseOTPVerification && $firebaseOTPVerification['status'])
                            <span class="k-field__hint">{{ translate('we_suggest_using_a_minimum_of_60_seconds_to_resend_otp_time_for_firebase_auth.') }}</span>
                        @endif
                    </x-k.field>
                </div>
            </x-k.part>
            <x-k.part :title="translate('the_password')" scene="lock">
                <div class="k-tries" data-k-tries="maximum_login_hit" data-k-shut="temporary_login_block_time" data-k-again="" aria-live="polite">
                    <span class="k-tries__dots" data-k-tries-dots aria-hidden="true"></span>
                    <p class="k-tries__said" data-k-tries-said></p>
                    <x-k.icon name="lock" :size="20" />
                    <p class="k-tries__said"><small>{{ translate('shut_for') }}</small><b data-k-tries-shut></b></p>
                    <x-k.icon name="key" :size="20" />
                    <p class="k-tries__said"><small>{{ translate('then_the_count_begins_anew') }}</small></p>
                </div>
                <div class="k-fields k-part__fields">
                    <x-k.field :label="translate('wrong_tries_allowed')" for="maximum_login_hit" class="form-group" required>
                        <input type="number" min="0" value="{{ $maximumLoginHit }}" name="maximum_login_hit" id="maximum_login_hit" class="form-control" dir="ltr" data-required-msg="{{ translate('maximum_login_hit_is_required') }}" placeholder="5" required>
                    </x-k.field>
                    <x-k.field :label="translate('the_door_stays_shut_for_seconds')" for="temporary_login_block_time" class="form-group" required>
                        <input type="number" min="0" step="0.01" value="{{ $temporaryLoginBlockTime }}" name="temporary_login_block_time" id="temporary_login_block_time" class="form-control" dir="ltr" data-required-msg="{{ translate('temporary_login_block_time_is_required') }}" placeholder="1200" required>
                    </x-k.field>
                </div>
            </x-k.part>
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="{{config('app.mode')!='demo'?'submit':'button'}}" class="k-btn k-btn--primary {{config('app.mode') != 'demo'?'':'call-demo-alert'}}">{{ translate('save') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._otp-setup")
@endsection
