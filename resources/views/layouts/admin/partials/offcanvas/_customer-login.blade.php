@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Customer_Login') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseCustomerLogin_01" open>
            <summary>{{ translate('Login_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('within_this_login_section,_you_can_specify_the_login_methods_available_to_customers.') }}
            {{ translate('due_to_the_dependencies_of_some_options_on_third-party_configurations,_it_is_recommended_to_verify_these_configurations_before_making_your_choices.') }}</p>
        </details>
        <details id="collapseCustomerLogin_02">
            <summary>{{ translate('Verification') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('when_logging_in_for_the_first_time,_customers_will_need_to_verify_their_phone_number_or_email_address.') }}
            {{ translate('in_this_setup,_you_can_choose_the_method_they_will_use_to_complete_this_verification.') }}</p>
        </details>
    </div>
</div>
