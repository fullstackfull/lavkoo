{{-- Three cords and one phone: the cord that is plugged in carries the code. --}}
@php
    $isFirebase = $firebaseOtpVerification['status'] == 1;
    $isLynomia = $zenderSettings && $zenderSettings->enabled;
    $words = $carrier['live_values']['otp_template'] ?? null;
    $sender = $isFirebase ? 'Firebase' : ($carrier['live_values']['from'] ?? $carrier['live_values']['sender_id'] ?? $carrier['live_values']['sender'] ?? ($carrier ? $nameOf($carrier) : null));
@endphp
<section class="k-pane k-night k-stage k-cords" aria-labelledby="k-cords-name">
    <header class="k-cords__head">
        <h2 id="k-cords-name" class="k-cords__title">{{ translate('who_carries_the_code_to_the_phone') }}</h2>
        @if(!($firebaseOtpVerification['status'] == 1 || count(collect($smsGateways)->where('is_active', 1)) > 0))
            <p class="k-cords__answer is-bad"><x-k.icon name="alert" :size="18" /><span>{{ translate('3rd_party_is_not_set_up_yet_please_configure_it_first_to_ensure_it_works_properly') }}</span></p>
        @else
            <p class="k-cords__answer"><b dir="auto">{{ $isFirebase ? 'Firebase' : $nameOf($carrier) }}</b></p>
        @endif
    </header>

    <ul class="k-cords__ways">
        <li @class(['k-cords__way', 'is-on' => !$isFirebase && $carrier, 'is-loose' => !$isFirebase && !$carrier])>
            <form action="{{ route('admin.third-party.firebase-configuration.update') }}" class="k-cords__plug"
                  method="post" id="sms-configuration-third-party-form">
                @csrf
                <x-k.step-up id="sms-third-party" action="credential_change" form="sms-configuration-third-party-form" dialog />
                <input type="hidden" name="web_api_key" value="{{ $firebaseOtpVerification['web_api_key'] }}">
                <input class="form-check-input radio--input radio--input_lg custom-modal-plugin" type="radio" value="0" name="status" id="sms-by-a-provider"
                       {{ $firebaseOtpVerification['status'] == 0 ? 'checked' : '' }}
                       data-modal-type="input-change-form"
                       data-modal-form="#sms-configuration-third-party-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/config-status-change.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/config-status-change.png') }}"
                       data-on-title="{{ translate('are_you_sure_you_want_to_use_third_party_gateway_for_sms') }} ?"
                       data-off-title="{{ translate('are_you_sure_you_want_to_use_third_party_gateway_for_sms') }} ?"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
            </form>
            <div class="k-cords__said">
                <label for="sms-by-a-provider">{{ translate('an_sms_provider') }}</label>
                <p>{{ $carrier ? $nameOf($carrier) : translate('you_have_to_setup_a_sms_module_from_below_fist_to_active_this_feature') }}</p>
            </div>
            <i class="k-cords__cord" aria-hidden="true"></i>
        </li>
        <li @class(['k-cords__way', 'is-on' => $isFirebase])>
            <form action="{{ route('admin.third-party.firebase-configuration.update') }}" class="k-cords__plug"
                  method="post" id="sms-configuration-firebase-form">
                @csrf
                <x-k.step-up id="sms-firebase" action="credential_change" form="sms-configuration-firebase-form" dialog />
                <input type="hidden" name="web_api_key" value="{{ $firebaseOtpVerification['web_api_key'] }}">
                <input class="form-check-input radio--input radio--input_lg custom-modal-plugin" type="radio" value="1" name="status" id="sms-by-firebase"
                       {{ $firebaseOtpVerification['status'] == 1 ? 'checked' : '' }}
                       data-modal-type="input-change-form"
                       data-modal-form="#sms-configuration-firebase-form"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/config-status-change.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/config-status-change.png') }}"
                       data-on-title="{{ translate('are_you_sure_you_want_to_use_firebase_for_sms') }} ?"
                       data-off-title="{{ translate('are_you_sure_you_want_to_use_firebase_for_sms') }} ?"
                       data-on-button-text="{{ translate('turn_on') }}"
                       data-off-button-text="{{ translate('turn_off') }}">
            </form>
            <div class="k-cords__said">
                <label for="sms-by-firebase">{{ translate('Firebase_OTP') }}</label>
                <p><a href="{{ route('admin.third-party.firebase-configuration.authentication') }}" target="_blank">{{ translate('Firebase_Configurations') }}</a></p>
            </div>
            <i class="k-cords__cord" aria-hidden="true"></i>
        </li>
        <li @class(['k-cords__way', 'k-cords__way--first', 'is-on' => $isLynomia])>
            <form class="k-cords__plug" action="{{ route('admin.zender.settings.toggle') }}" method="post" id="sms-configuration-lynomia-form">
                @csrf
                <x-k.step-up id="sms-lynomia" action="integration_switch" dialog />
                <label class="switcher" for="lynomia_otp_switch">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="enabled" id="lynomia_otp_switch" aria-label="{{ translate('Lynomia_OTP') }}"
                           {{ ($zenderSettings && $zenderSettings->enabled) ? 'checked' : '' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#sms-configuration-lynomia-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/config-status-change.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/config-status-change.png') }}"
                           data-on-title="{{ translate('are_you_sure_you_want_to_use_lynomia_otp_for_sms') }} ?"
                           data-off-title="{{ translate('are_you_sure_you_want_to_disable_lynomia_otp') }} ?"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
            </form>
            <div class="k-cords__said">
                <b>{{ translate('Lynomia_OTP') }}</b>
                <p>
                    @if($zenderSettings && $zenderSettings->enabled)
                        {{ translate('it_is_asked_first_and_the_provider_answers_when_it_fails') }}
                    @else
                        {{ translate('Inactive') }}
                    @endif
                    <a href="{{ route('admin.zender.settings') }}" target="_blank">{{ translate('Lynomia_OTP_Configurations') }}</a>
                </p>
            </div>
            <i class="k-cords__cord" aria-hidden="true"></i>
        </li>
    </ul>

    <figure class="k-cords__phone" aria-label="{{ translate('what_customers_see') }}">
        <div class="k-phone">
            <div class="k-phone__screen">
                @if ($isFirebase || $carrier)
                    <figcaption class="k-cords__from" dir="auto">{{ $sender }}</figcaption>
                    <p class="k-cords__bubble" dir="auto">
                        @if ($isFirebase || !$words)
                            {{ translate('the_words_of_the_message_are_written_by_the_provider') }}
                        @else
                            @include('admin-views.third-party.sms._words-with-a-code', ['words' => $words])
                        @endif
                    </p>
                @else
                    <div class="k-cords__silence"><x-k.icon name="bell-off" :size="26" /><p>{{ translate('no_code_reaches_a_phone_now') }}</p></div>
                @endif
            </div>
        </div>
    </figure>

    <p class="k-cords__foot">
        {{ translate('this_sms_gateway_will_work_for') }}
        <a href="{{ route('admin.system-setup.login-settings.customer-login-setup') }}" target="_blank">{{ translate('OTP_verification') }}</a>
        {{ translate('or') }}
        <a href="{{ route('admin.push-notification.index') }}" target="_blank">{{ translate('Notification') }}</a>
        {{ translate('through_SMS') }}
    </p>
</section>
