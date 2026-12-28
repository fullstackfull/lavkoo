@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Environment_Setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseES_01" open>
            <summary>{{ translate('environment_information') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_you_to_review_the_initial_system_configuration_parameters_established_during_the_installation_process.') }}
            {{ translate('furthermore,_it_provides_convenient_access_and_management_for_the_app_debug_mode.') }}</p>
        </details>
    </div>
</div>
