@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('SMS_Configuration') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapse3rdPartySMS_01" open>
            <summary>{{ translate('SMS_Configuration') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('sms_configuration_refers_to_the_process_of_setting_up_and_managing_the_parameters_required_for_a_system,_application,_or_device_to_send_and_often_receive_messages.') }}
            {{ translate('it_involves_specifying_the_necessary_api_keys,_ids_&_other_credentials,_that_enable_the_proper_functioning_of_sms.') }}</p>
            <p>{{ translate('for_sms_functionality,_this_system_currently_offers_some_3rd_party_sms_modules_&_firebase_as_options.') }}
            {{ translate('as_3rd_party_sms_module_these_options_are_available_to_the_system') }}</p>
            <ul>
                <li>{{ translate('2_Factor') }}</li>
                <li>{{ translate('MSG91') }}</li>
                <li>{{ translate('Twillo') }}</li>
                <li>{{ translate('Alphanet_SMS') }}</li>
                <li>{{ translate('Releans') }}</li>
                <li>{{ translate('Nexmo') }}</li>
            </ul>
            <p>{{ translate('please_note_that_only_one_of_these_methods_can_be_enabled_for_sending_sms_at_any_given_time.') }}</p>
        </details>
    </div>
</div>
