@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Our_Commitments') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseCompanyReliability_01" open>
            <summary>{{ translate('Company_Reliability') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h5> {{ translate('Company_Reliability') }}</h5>
            <p>{{ translate('this_section_allows_you_to_add_promotional_content_intended_to_inform_customers_about_your_company_strengths_and_values.') }} {{ translate('by_incorporating_icons_and_relevant_text,_you_can_effectively_highlight_key_aspects_of_your_companys_reliability_to_your_customer.') }}</p>
        </details>
        <details id="collapseCompanyReliability_02">
            <summary>{{ translate('Section_Preview') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_information_configured_in_the_various_cards_to_highlight_key_aspects_of_the_company_can_be_reviewed_in_this_section_preview.') }}</p>
        </details>
    </div>
</div>
