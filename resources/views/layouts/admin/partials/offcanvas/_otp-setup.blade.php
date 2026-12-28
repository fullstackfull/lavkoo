@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('OTP_&_login_attempts') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseOTP_01" open>
            <summary>{{ translate('OTP_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_otp_setup_section_is_to_manage_customer_otp_attempts.') }}
            {{ translate('use_this_section_to_set_the_maximum_number_of_tries,_the_time_before_a_resend_is_allowed,_and_the_duration_of_a_temporary_block_after_too_many_failed_attempts.') }}</p>
        </details>
        <details id="collapseOTP_02">
            <summary>{{ translate('Login_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_login_setup_section_is_to_manage_the_login_attempts.') }}
            {{ translate('use_this_section_to_set_the_maximum_login_attempts_and_the_duration_of_a_temporary_block_after_too_many_failed_attempts.') }}</p>
        </details>
    </div>
</div>
