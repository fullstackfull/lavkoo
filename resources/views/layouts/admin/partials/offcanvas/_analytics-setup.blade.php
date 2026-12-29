@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Marketing_Tool') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseAnalyticsSetup_01" open>
            <summary>{{ translate('Marketing_Tools') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('marketing_tools_are_software,_platforms,_or_strategies_used_by_businesses_to_plan,_execute,_manage,_and_analyze_their_marketing_efforts') }}</p>
            <p>{{ translate('purpose_of_setting_up_marketing_tools_for_an_ecommerce_system') }}</p>
            <ul>
                <li>{{ translate('attracting_potential_customers_(acquisition)') }}</li>
                <li>{{ translate('engaging_and_converting_visitors') }}</li>
                <li>{{ translate('retaining_and_engaging_existing_customers') }}</li>
                <li>{{ translate('analyzing_performance_and_optimizing_strategies') }}</li>
            </ul>
            <p>{{ translate('currently_in_the_system_-_google_analytics,_google_tag_manager,_linkedin_insight_tag,_meta_pixel,_pinterest_pixel,_snapchat_pixel,_tiktok_pixel,_x(twitter)_pixel_are_available_as_option_of_the_marketing_tools.') }}</p>
        </details>
    </div>
</div>
