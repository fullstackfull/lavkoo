@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('why_sell_with_us') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseVendorRegWithUs_01" open>
            <summary>{{ translate('why_sell_with_us_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_highlights_the_benefits_of_vendors_joining_the_system.') }} {{ translate('it_offers_two_setup_options:') }}</p>
            <ul>
            <li>
            {{ translate('one_for_the_section_title,_subtitle_&_image,_and_another_to_describe_the_reasons.') }}
            </li>
            <li>
            {{ translate('all_reasons_with_their_title,_subtitle_&_image_will_be_displayed_on_the_vendor_registration_page_and_listed_in_the_reason_list.') }}
            </li>
            </ul>
            <p>{{ translate('this_is_aimed_at_attracting_vendors.') }}</p>
        </details>
        <details id="collapseVendorRegWithUs_02">
            <summary>{{ translate('Reason_List') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_reason_list_allows_you_to_manage_all_the_reasons_configured_in_the_reason_why_vendor_will_sell_business_with_you_section.') }} {{ translate('from_this_list,_you_can_update_information,_change_priority,_update_status,_and_delete_reasons_as_needed.') }}</p>
        </details>
    </div>
</div>
