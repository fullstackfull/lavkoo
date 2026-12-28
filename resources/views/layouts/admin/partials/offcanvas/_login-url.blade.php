@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Login_Url') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseLoginUrl_01" open>
            <summary>{{ translate('Login_Page') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_login_page_setup_helps_locate_the_login_pages_for_the_admin_and_employee_panels,_allowing_them_to_access_their_respective_areas_following_those_admin_&_employee_login_page_urls.') }}</p>
        </details>
    </div>
</div>
