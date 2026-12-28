@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Others') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseOthersSetup_01" open>
            <summary>{{ translate('order_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_management_of_order_settings_for_your_shop_can_be_accessed_within_the_other_setup_section.') }}</p>
        </details>
    </div>
</div>
