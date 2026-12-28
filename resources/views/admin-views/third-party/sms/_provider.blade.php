{{-- One provider as the card it puts into the phone: lit while it is in use, an outline until its keys are there. It opens where it lies. --}}
@php
    use App\Services\Settings\MaskedCredentials;

    $credentials = app(MaskedCredentials::class);
    $key = $smsConfig['key_name'];
    $name = $nameOf($smsConfig);
    $skip = ['gateway', 'mode', 'status'];
    $fields = array_diff_key($credentials->fields(set: $smsConfig['live_values']), array_flip($skip));
    $isReady = $fields !== [] && !in_array(true, array_map(static fn (mixed $value): bool => trim((string) $value) === '', $fields), true);
    $isOn = $smsConfig['is_active'] == 1;
    $imgPath = 'sms/' . $key . '.png';
@endphp
<li @class(['k-sim', 'is-on' => $isOn, 'is-empty' => !$isReady])>
    <form action="{{route('admin.third-party.addon-sms-set')}}" method="POST"
          id="sms-{{$smsConfig['key_name']}}-form" enctype="multipart/form-data" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate>
        @csrf @method('PUT')
        <div class="view-details-container" data-k-bench>
            <div class="k-sim__head">
                <svg class="k-sim__card" viewBox="0 0 44 56" width="38" height="48" aria-hidden="true" focusable="false">
                    <path class="k-sim__body" d="M8 1h21l14 14v32a8 8 0 0 1-8 8H8a7 7 0 0 1-7-7V8a7 7 0 0 1 7-7z" />
                    <rect class="k-sim__chip" x="11" y="25" width="22" height="19" rx="4" />
                    <path class="k-sim__lines" d="M11 34.5h7M26 34.5h7M18 25v19M26 25v19" />
                </svg>
                <div class="k-sim__said">
                    <h3><bdi>{{ $name }}</bdi></h3>
                    <p>{{ match (true) { $isOn && $isReady => translate('it_carries_the_messages_now'), $isOn => translate('this_gateway_is_on_and_a_key_is_missing'), $isReady => translate('this_gateway_is_ready_and_switched_off'), default => translate('this_gateway_waits_for_its_keys') } }}</p>
                </div>
                <button type="button" class="k-btn k-btn--secondary k-btn--sm view-btn"><x-k.icon name="key" :size="15" />{{ translate('keys_and_words') }}</button>
                <x-k.step-up :id="'sms-switch-' . $smsConfig['key_name']" action="credential_change" :form="'sms-' . $smsConfig['key_name'] . '-form'" dialog />
                <label class="switcher" for="{{$smsConfig['key_name']}}">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="{{$smsConfig['key_name']}}" aria-label="{{ $name }}"
                           {{ $smsConfig['is_active'] == 1 ? 'checked' : '' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#sms-{{$smsConfig['key_name']}}-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/'. $imgPath) }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/' .$imgPath) }}"
                           data-on-title="{{translate('want_to_Turn_ON_').' '.$name.' '.translate('_as_the_SMS_Gateway').'?'}}"
                           data-off-title="{{translate('want_to_Turn_OFF_').' '.$name.' '.translate('_as_the_SMS_Gateway').'?'}}"
                           data-on-message="<p>{{translate('if_enabled_system_can_use_this_SMS_Gateway')}}</p>"
                           data-off-message="<p>{{translate('if_disabled_system_cannot_use_this_SMS_Gateway')}}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
            </div>
            <div class="view-details k-sim__open">
                <input name="gateway" value="{{$smsConfig['key_name']}}" class="d-none">
                <input name="mode" value="live" class="d-none">
                <div class="k-fields">
                    @foreach($fields as $keyName => $value)
                        @if(!in_array($keyName, $skip))
                            @php($label = ucwords(translateIfKnown(str_replace('_', ' ', $keyName))))
                            <x-k.field :label="$label" :for="'sms-' . $key . '-' . $keyName" :hint="$keyName === 'otp_template' ? translate('write_the_sign_of_the_code_where_the_code_goes') : null" required @class(['is-whole' => $keyName === 'otp_template'])>
                                <input type="text" class="form-control" id="sms-{{ $key }}-{{ $keyName }}" dir="{{ $keyName === 'otp_template' ? 'auto' : 'ltr' }}" autocomplete="off" spellcheck="false"
                                       name="{{$keyName}}"
                                       placeholder="{{ $label }}"
                                       value="{{ showDemoModeInputValue(value: app(\App\Services\Settings\MaskedCredentials::class)->shown(key: $keyName, value: $value)) }}" data-required-msg="{{ translate($keyName).translate('_field_is_required')}}" required>
                            </x-k.field>
                        @endif
                    @endforeach
                </div>
                @if (array_key_exists('otp_template', $fields))
                    <p class="k-sim__words"><span>{{ translate('what_customers_see') }}</span><q dir="auto" data-k-code-in-words data-k-mirror="otp_template" data-k-empty="…">{{ $fields['otp_template'] }}</q></p>
                @endif

                {{-- G-14: the credentials of an SMS gateway are the platform's one account with it, so this form
                     asks the employee to prove who they are again. Nothing renders until step-up is required. --}}
                <x-k.step-up id="sms-gateway-{{ $smsConfig['key_name'] }}" action="credential_change" />
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save') }}</button>
                </x-k.save>
            </div>
        </div>
    </form>
</li>
