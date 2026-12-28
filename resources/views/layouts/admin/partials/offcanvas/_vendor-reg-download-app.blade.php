@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Download_App') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseVendorRegDownloadApp_01" open>
            <summary>{{ translate('Download_App_Section') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('after_completing_the_registration_how_to_get_the_vendor_apps_are_described_in_this_section.') }} {{ translate('here_with_the_section_content_vendors_will_get_the_download_links_of_android_&_ios_app_download.') }}</p>
            <p>{{ translate('you_need_to_setup_the_section_title,_subtitle_&_image.') }} {{ translate('and_also_need_to_add_the_url_of_the_android_&_ios_vendor_app_download.') }}</p>
            <p>{{ translate('this_section_details_the_process_for_vendors_to_acquire_the_vendor_applications_following_registration.') }} {{ translate('it_provides_the_download_links_for_both_android_and_ios_apps.') }}</p>
            <p>{{ translate('to_configure_this_section,_you_will_need_to_specify_a_title,_subtitle,_and_image,_as_well_as_include_the_respective_urls_for_the_android_and_ios_vendor_app_downloads,_facilitating_access_for_vendors.') }}</p>
        </details>
    </div>
</div>
