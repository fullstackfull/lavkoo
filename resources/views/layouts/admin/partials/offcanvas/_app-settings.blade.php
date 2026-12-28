@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('App_Settings') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseAppSettings_01" open>
            <summary>{{ translate('app_version_control') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_app_version_control_setup_provides_the_functionality_to_manage_all_application_versions_with_the_latest_system_updates.') }}
            {{ translate('this_section_facilitates_the_management_of_the_most_recent_system-compatible_app_version_and_assists_users_in_updating_accordingly.') }}</p>
        </details>
        <details id="collapseAppSettings_02">
            <summary>{{ translate('for_android') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_provides_the_functionality_to_manage_the_versions_for_which_forced_app_updates_will_be_implemented_and_to_configure_the_download_url_for_your_android_applications.') }}</p>
        </details>
        <details id="collapseAppSettings_03">
            <summary>{{ translate('For_iOS') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_provides_the_functionality_to_manage_the_versions_for_which_forced_app_updates_will_be_implemented_and_to_configure_the_download_url_for_your_ios_applications.') }}</p>
        </details>
        <details id="collapseAppSettings_04">
            <summary>{{ translate('minimum_version_for_force_update') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('a_minimum_version_for_force_update_refers_to_the_lowest_app_version_that_your_system_will_no_longer_support,_requiring_users_on_that_version_(or_older)_to_update_to_a_newer_version_to_continue_using_the_app.') }}</p>
        </details>
    </div>
</div>
