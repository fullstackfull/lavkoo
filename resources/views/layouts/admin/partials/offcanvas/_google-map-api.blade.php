@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('google_map_APIs') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapse3rdPartyMapApi_01" open>
            <summary>{{ translate('google_map_API') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('google_maps_api_is_a_suite_of_powerful_and_versatile_apis_that_allow_the_system_to_embed_google_maps.') }}</p>
            <p>{{ translate('you_need_to_configure_the_necessary_credentials,_which_can_be_obtained_from_the_respective_google_map_platforms.') }}</p>
        </details>
    </div>
</div>
