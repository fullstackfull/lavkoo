@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Mail_Configuration') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapse3rdPartyMail_01" open>
            <summary>{{ translate('Mail_Configuration') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('mail_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_emails.') }}
            {{ translate('it_involves_specifying_the_necessary_server_details,_authentication_credentials,_and_other_settings_that_enable_the_proper_functioning_of_email_communication.') }}</p>
            <p>{{ translate('for_email_functionality,_this_system_currently_offers_smtp_mail_and_sendGrid_as_options.') }}
            {{ translate('please_note_that_only_one_of_these_methods_can_be_enabled_for_sending_emails_at_any_given_time.') }}</p>
        </details>
    </div>
</div>
