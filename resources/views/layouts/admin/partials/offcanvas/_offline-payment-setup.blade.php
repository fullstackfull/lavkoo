@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Offline_Payment') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseOffinePaymentSetup_01" open>
            <summary>{{ translate('offline_payment_methods_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_displays_all_offline_payment_methods_available_for_use.') }}
            {{ translate('for_each_method,_you_will_find_the_payment_account_information_and_details_on_what_the_customer_needs_to_provide_during_payment.') }}</p>
        </details>
        <details id="collapseOffinePaymentSetup_02">
            <summary>{{ translate('offline_payment_method_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_configure_an_offline_payment_method,_follow_these_steps:') }}</p>
            <ul>
                <li>{{ translate('payment_information') }}: {{ translate('enter_the_payment_method_name_and_account_details_in_the_provided_fields.') }}</li>
                <li>{{ translate('information_required_from_customer') }}: {{ translate('select_the_specific_information_that_customers_must_provide_for_verification_of_this_offline_payment_method.') }}</li>
            </ul>
        </details>
        <details id="collapseOffinePaymentSetup_03">
            <summary>{{ translate('edit_payment_method') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_update_the_payment_information_and_required_customer_information_for_a_specific_offline_payment_method,_find_it_in_the_list_and_click_the_edit_button.') }}
            {{ translate('you_can_then_modify_its_details.') }}</p>
        </details>
    </div>
</div>
