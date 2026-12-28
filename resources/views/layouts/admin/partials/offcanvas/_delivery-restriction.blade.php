@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Delivery_Zone') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseDeliveryRestriction_01" open>
            <summary>{{ translate('delivery_available_countries') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p><strong>{{ translate('Delivery_Available_Countries') }}:</strong>
            {{ translate('if_enabled,_this_setting_allows_you_to_select_one_or_multiple_countries_where_your_products_can_be_shipped.') }}
            {{ translate('admin_can_search_for_a_country_name.') }}</p>
        </details>
        <details id="collapseDeliveryRestriction_02">
            <summary>{{ translate('delivery_available_zip_code_area') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('turning_on_delivery_available_zip_code_area_means_that_only_the_exact_postal_codes_you_have_entered_will_be_able_to_receive_deliveries.') }}
            {{ translate('if_a_postal_code_is_not_listed,_you_will_not_deliver_there.') }}
            {{ translate('admin_can_search_for_zip_codes.') }}</p>
        </details>
    </div>
</div>
