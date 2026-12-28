@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Software_Update') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseSoftwareUpdate_01" open>
            <summary>{{ translate('software_update_(upload_the_updated_file)') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('in_this_page,_you_will_get_the_information_of_which_version_of_the_system_you_are_using_currently_and_what_is_the_latest_version_available_for_update.') }}</p>
            <p>{{ translate('when_the_latest_version_is_available_for_update,_you_can_get_the_option_to_upload_the_updated_file.') }}</p>
        </details>
    </div>
</div>
