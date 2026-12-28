@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('App_Deeplink_Settings') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <!-- General Deep Link Setup -->
        <details id="collapseAppSettings_01" open>
            <summary>{{ translate('app_deep_link_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_explains_how_to_configure_android_and_ios_app_identifiers_and_store_redirect_links_to_enable_deep_links_and_fallback_redirects') }}
            {{ translate('filling_correct_information_ensures_users_can_open_the_app_or_be_redirected_to_the_store_if_not_installed') }}</p>
        </details>
        <!-- Android Deep Link Setup -->
        <details id="collapseAppSettings_02">
            <summary>{{ translate('for_android') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('enter_your_android_app_package_name_and_sha256_fingerprint_and_add_the_play_store_redirect_url_to_enable_secure_deep_links_and_redirect_users_if_the_app_is_not_installed') }}</p>
        </details>
        <!-- iOS Deep Link Setup -->
        <details id="collapseAppSettings_03">
            <summary>{{ translate('for_ios') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('enter_your_ios_app_bundle_id_and_team_id_and_add_the_app_store_redirect_url_to_enable_secure_deep_links_and_redirect_users_if_the_app_is_not_installed') }}</p>
        </details>
    </div>
</div>
