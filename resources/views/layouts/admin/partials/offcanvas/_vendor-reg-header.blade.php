@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Header') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseVendorRegHeader_01" open>
            <summary>{{ translate('Header_section') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_vendor_registration_page_highlights_key_information_to_encourage_vendors_to_join_our_system.') }} {{ translate('different_setup_options_are_organized_within_separate_tabs.') }}</p>
            <h5> {{ translate('header_section_setup') }}</h5>
            <p>{{ translate('use_this_section_to_highlight_the_pages_purpose._to_complete_the_setup,_add_a_title,_subtitle,_and_image_that_clearly_define_the_page_objectives_for_users') }}</p>
        </details>
    </div>
</div>
