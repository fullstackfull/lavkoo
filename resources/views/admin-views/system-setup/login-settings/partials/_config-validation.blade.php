{{-- Why a way to sign in cannot be switched on yet, and where it is set up. --}}
<header class="k-dialog__head">
    <x-k.scene name="rings_apart" :height="76" />
    <h2 id="customerLoginConfigValidationName">
        @if($data['type'] == 'google')
            {{ translate('set_up_Google_configuration_first') }}
        @elseif($data['type'] == 'facebook')
            {{ translate('Set_up_facebook_configuration_first') }}
        @elseif($data['type'] == 'apple')
            {{ translate('Set_up_apple_configuration_first') }}
        @elseif($data['type'] == 'otp' || $data['type'] == 'otp-login')
            {{ translate('set_up_otp_configuration_first') }}
        @elseif($data['type'] == 'email')
            {{ translate('set_up_Email_configuration_first') }}
        @endif
    </h2>
    <p>
        @if($data['type'] == 'google' || $data['type'] == 'facebook' || $data['type'] == 'apple')
            {{ translate('its_keys_are_not_written_down_yet_without_them_nobody_could_come_in_this_way') }}
        @elseif($data['type'] == 'otp' || $data['type'] == 'otp-login')
            {{ translate('no_company_for_text_messages_is_set_up_yet_so_no_code_would_reach_anybody') }}
        @elseif($data['type'] == 'email')
            {{ translate('no_mailbox_is_set_up_yet_so_no_letter_would_reach_anybody') }}
        @endif
    </p>
</header>
<div class="modal-footer">
    @if($data['type'] == 'google')
        <a class="k-btn k-btn--primary" href="{{ route('admin.third-party.social-login.view') }}" target="_blank">
            {{ translate('Go_to_google_configuration') }}
        </a>
    @elseif($data['type'] == 'facebook')
        <a class="k-btn k-btn--primary" href="{{ route('admin.third-party.social-login.view') }}" target="_blank">
            {{ translate('Go_to_Facebook_Configuration') }}
        </a>
    @elseif($data['type'] == 'apple')
        <a class="k-btn k-btn--primary" href="{{ route('admin.third-party.social-login.view') }}" target="_blank">
            {{ translate('Go_to_Apple_Configuration') }}
        </a>
    @elseif($data['type'] == 'otp' || $data['type'] == 'otp-login')
        <a class="k-btn k-btn--primary" href="{{ route('admin.third-party.sms-module') }}" target="_blank">
            {{ translate('go_to_SMS_configuration') }}
        </a>
    @elseif($data['type'] == 'email')
        <a class="k-btn k-btn--primary" href="{{ route('admin.third-party.mail.index') }}" target="_blank">
            {{ translate('go_to_Email_configuration') }}
        </a>
    @endif
</div>
