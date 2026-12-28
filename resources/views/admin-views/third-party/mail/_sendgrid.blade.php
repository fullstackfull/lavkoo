{{-- SendGrid: its switch, its state and what it has to know. Only one of the two carries the letters. --}}
<form action="{{route('admin.third-party.mail.update-sendgrid')}}" method="post" id="sendgrid-mail-config-form" @class(['k-post', 'is-on' => ($data_sendgrid['status'] ?? 0) == 1, 'form-advance-validation', 'form-advance-inputs-validation', 'form-advance-file-validation', 'non-ajax-form-validate']) novalidate>
    @csrf
    @if(isset($data_sendgrid))
        <div class="view-details-container">
            <header class="k-post__head">
                <x-k.scene :name="$data_sendgrid['status'] == 1 ? 'rings' : 'rings_apart'" :height="40" />
                <div class="k-post__said">
                    <h3><bdi>SendGrid</bdi></h3>
                    <p>{{ $data_sendgrid['status'] == 1 ? translate('it_carries_your_letters_now') : translate('send_emails_via_sendgrids_secure_cloud_email_service') }}</p>
                </div>
                <x-k.step-up id="mail-sendgrid-switch" action="credential_change" form="sendgrid-mail-config-form" dialog />
                <label class="switcher">
                    <input
                           class="switcher_input custom-modal-plugin"
                           type="checkbox" id="mail-sendgrid-on" aria-label="SendGrid" value="1" name="status"
                           {{ $data_sendgrid['status'] == 1 ? 'checked':'' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#sendgrid-mail-config-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/maintenance_mode-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/maintenance_mode-off.png') }}"
                           data-on-title="{{translate('want_to_Turn_ON_the_sendgrid_mail_config_option').'?'}}"
                           data-off-title="{{translate('want_to_Turn_OFF_the_sendgrid_mail_config_option').'?'}}"
                           data-on-message="<p>{{translate('enabling_mail_configuration_services_will_allow_the_system_to_send_emails').'.'.translate('please_ensure_that_you_have_correctly_configured_the_sendgrid_settings_to_avoid_potential_issues_with_email_delivery')}}</p>"
                           data-off-message="<p>{{translate('disabling_sendgrid_mail_configuration_services_stops_email_sending')}}</p>">
                    <span class="switcher_control"></span>
                </label>
                <button type="button" class="k-btn k-btn--secondary k-btn--sm view-btn {{ $data_sendgrid['status'] == 1 ? 'active' : '' }}"><x-k.icon name="key" :size="15" />{{ translate('server_and_sender') }}</button>
            </header>
            <div class="view-details k-post__open">
                @include('admin-views.third-party.mail._account', ['account' => $data_sendgrid, 'of' => 'sendgrid', 'passwordId' => 'sendGridPassword'])
                <x-k.step-up id="mail-sendgrid" action="credential_change" />
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}" type="{{ getDemoModeFormButton(type: 'button') }}">{{ translate('save') }}</button>
                </x-k.save>
            </div>
        </div>
    @else
        <header class="k-post__head">
            <x-k.scene name="rings_apart" :height="40" />
            <div class="k-post__said"><h3><bdi>SendGrid</bdi></h3><p>{{ translate('send_emails_via_sendgrids_secure_cloud_email_service') }}</p></div>
            <button type="submit" class="k-btn k-btn--primary k-btn--sm">{{ translate('configure') }}</button>
        </header>
    @endif
</form>
