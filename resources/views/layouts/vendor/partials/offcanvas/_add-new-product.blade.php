@include("layouts.vendor.partials.offcanvas._view-guideline-button")

<div class="offcanvas-sidebar guide-offcanvas k-tells" id="offcanvasSetupGuide" data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
    <div class="offcanvas-content">
        <div class="offcanvas-header">
            <h2 id="offcanvasSetupGuideLabel">{{ translate('Add_New_Product') }}</h2>
            <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
        </div>
        <div class="offcanvas-body">
            <details id="collapse3rdPartyMail_01" open>
                <summary>{{ translate('Add_New_Product') }}<x-k.icon name="chevron-down" :size="18" /></summary>
                <p>{{ translate('mail_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_emails.') }}
                {{ translate('it_involves_specifying_the_necessary_server_details,_authentication_credentials,_and_other_settings_that_enable_the_proper_functioning_of_email_communication.') }}</p>
                <p>{{ translate('for_email_functionality,_this_system_currently_offers_smtp_mail_and_sendGrid_as_options.') }}
                {{ translate('please_note_that_only_one_of_these_methods_can_be_enabled_for_sending_emails_at_any_given_time.') }}</p>
            </details>
        </div>
    </div>
</div>
