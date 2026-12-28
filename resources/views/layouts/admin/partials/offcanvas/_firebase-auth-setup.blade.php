@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Authentication') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseFirebaseAuth_01" open>
            <summary>{{ translate('Firebase_Authentication') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('firebase_authentication_is_a_powerful,_secure,_and_simple_solution_for_user_authentication_in_applications.') }}</p>
            <p>{{ translate('once_firebase_is_configured,_you_can_find_the_credentials_for_this_authentication_setup_in_your_firebase_project') }}</p>
        </details>
    </div>
</div>
