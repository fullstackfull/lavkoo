@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Cookies') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseCookieSettings_01" open>
            <summary>{{ translate('cookie_settings') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_you_to_add_the_text_of_your_cookie_policy,_which_will_be_shown_to_customers_as_the_cookie_information.') }}</p>
        </details>
    </div>
</div>
