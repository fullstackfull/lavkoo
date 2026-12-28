@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Digital_Payment') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseDPS_01" open>
            <summary>{{ translate('available_digital_payment_method') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_lists_all_digital_payment_methods_integrated_into_the_system.') }}
            {{ translate('each_method_must_be_configured_before_it_can_be_used_for_payments.') }}</p>
        </details>
        <details id="collapseDPS_02">
            <summary>{{ translate('digital_payment_methods_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('configuring_a_digital_payment_method_from_the_available_list_involves_these_steps:') }}</p>
            <ul>
                <li>{{ translate('enable_the_status_of_the_payment_method.') }}</li>
                <li>{{ translate('provide_the_required_credentials,_which_you_will_receive_from_the_digital_payment_service_provider.') }}</li>
                <li>{{ translate('save_the_filled_form_to_activate_the_payment_method_for_use') }}</li>
            </ul>
        </details>
    </div>
</div>
