@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Business_Process') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseVendorRegBusinessProcess_01" open>
            <summary>{{ translate('Business_Process') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_describes_the_setup_of_the_business_process_for_vendors.') }}</p>
            <ul>
            <li>
            {{ translate('to_configure_this_page,_begin_by_enabling_its_status_to_make_it_active.') }}
            </li>
            <li>
            {{ translate('three_distinct_sections_are_provided_for_the_title,_subtitle,_and_image.') }}
            </li>
            <li>
            {{ translate('please_add_the_relevant_content_and_upload_the_image_to_clearly_illustrate_the_business_process_to_prospective_vendors.') }}
            </li>
            </ul>
        </details>
    </div>
</div>
