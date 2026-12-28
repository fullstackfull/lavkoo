@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('ReCAPTCHA') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapse3rdPartyRecapcha_01" open>
            <summary>{{ translate('ReCAPTCHA') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_configure_and_enable_reCAPTCHA_for_this_system,_please_follow_the_instructions_below:') }}</p>
            <ul>
                <li>{{ translate('first,_activate_the_reCAPTCHA_status.') }}</li>
                <li>{{ translate('next,_provide_the_necessary_credentials_for_the_specific_reCAPTCHA_version_you_are_using.') }}
                {{ translate('refer_to_the_how_to_get_credentials_guide_for_instructions_on_obtaining_these.') }}</li>
                <li>{{ translate('finally,_save_the_entered_credentials_to_activate_reCAPTCHA.') }}</li>
            </ul>
        </details>
    </div>
</div>
