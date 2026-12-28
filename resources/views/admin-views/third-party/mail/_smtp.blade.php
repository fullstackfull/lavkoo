{{-- SMTP: its switch, its state and what it has to know. Only one of the two carries the letters. --}}
<form action="{{route('admin.third-party.mail.update')}}" method="post" id="smtp-mail-config-form" @class(['k-post', 'is-on' => ($data_smtp['status'] ?? 0) == 1, 'form-advance-validation', 'form-advance-inputs-validation', 'form-advance-file-validation', 'non-ajax-form-validate']) novalidate>
    @csrf
    @if(isset($data_smtp))
        <div class="view-details-container">
            <header class="k-post__head">
                <x-k.scene :name="$data_smtp['status'] == 1 ? 'rings' : 'rings_apart'" :height="40" />
                <div class="k-post__said">
                    <h3><bdi>SMTP</bdi></h3>
                    <p>{{ $data_smtp['status'] == 1 ? translate('it_carries_your_letters_now') : translate('configure_email_sending_using_your_own_SMTP_server') }}</p>
                </div>
                <x-k.step-up id="mail-smtp-switch" action="credential_change" form="smtp-mail-config-form" dialog />
                <label class="switcher">
                    <input
                           class="switcher_input custom-modal-plugin"
                           type="checkbox" id="mail-smtp-on" aria-label="SMTP" value="1" name="status"
                           {{ $data_smtp['status'] == 1 ? 'checked':'' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#smtp-mail-config-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/maintenance_mode-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/maintenance_mode-off.png') }}"
                           data-on-title="{{translate('want_to_Turn_ON_the_smtp_mail_config_option').'?'}}"
                           data-off-title="{{translate('want_to_Turn_OFF_the_smtp_mail_config_option').'?'}}"
                           data-on-message="<p>{{translate('enabling_mail_configuration_services_will_allow_the_system_to_send_emails').'.'.translate('please_ensure_that_you_have_correctly_configured_the_SMTP_settings_to_avoid_potential_issues_with_email_delivery')}}</p>"
                           data-off-message="<p>{{translate('disabling_SMTP_mail_configuration_services_stops_email_sending')}}</p>">
                    <span class="switcher_control"></span>
                </label>
                <button type="button" class="k-btn k-btn--secondary k-btn--sm view-btn {{ $data_smtp['status'] == 1 ? 'active' : '' }}"><x-k.icon name="key" :size="15" />{{ translate('server_and_sender') }}</button>
            </header>
            <div class="view-details k-post__open">
                @include('admin-views.third-party.mail._account', ['account' => $data_smtp, 'of' => 'smtp', 'passwordId' => 'smtpPassword'])
                <x-k.step-up id="mail-smtp" action="credential_change" />
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}" type="{{ getDemoModeFormButton(type: 'button') }}">{{ translate('save') }}</button>
                </x-k.save>
            </div>
        </div>
    @else
        <header class="k-post__head">
            <x-k.scene name="rings_apart" :height="40" />
            <div class="k-post__said"><h3><bdi>SMTP</bdi></h3><p>{{ translate('configure_email_sending_using_your_own_SMTP_server') }}</p></div>
            <button type="submit" class="k-btn k-btn--primary k-btn--sm">{{ translate('configure') }}</button>
        </header>
    @endif
</form>
