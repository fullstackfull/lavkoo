@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Shipping_Method') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseShippingMethod_01" open>
            <summary>{{ translate('shipping_responsibility') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('in-house_shipping_means_that_when_this_shipping_method_is_selected_for_orders,_the_platform_administrator_will_take_full_responsibility_for_the_shipping_process,_including_packaging_and_delivery.') }}</p>
            <p>{{ translate('vendor_wise_shipping_means_that_when_this_shipping_method_is_selected_for_an_order,_the_individual_vendor_selling_the_product_will_be_responsible_for_handling_all_aspects_of_the_shipping_process_directly_to_the_customer.') }}</p>
        </details>
        <details id="collapseShippingMethod_02">
            <summary>{{ translate('add_order_wise_shipping_method') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('create_custom_shipping_options_by_setting_a_title_(what_customers_see),_shipping_duration_(estimated_delivery_time),_and_shipping_cost_(delivery_fee).') }}
            {{ translate('this_lets_you_offer_various_delivery_speeds_and_prices_to_customers.') }}</p>
        </details>
        <details id="collapseShippingMethod_03">
            <summary>{{ translate('list_of_order_wise_shipping_method') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('list_of_order-wise_shipping_methods') }}</p>
            <ul>
                <li><strong>{{ translate('title') }}:</strong>
                {{ translate('name_of_the_shipping_option.') }}</li>
                <li><strong>{{ translate('shipping_duration') }}:</strong>
                {{ translate('estimated_delivery_time.') }}</li>
                <li><strong>{{ translate('cost') }}:</strong>
                {{ translate('shipping_fee.') }}</li>
                <li><strong>{{ translate('status') }}:</strong>
                {{ translate('enabled_or_disabled.') }}</li>
                <li><strong>{{ translate('actions') }}:</strong>
                {{ translate('edit_or_delete.') }}</li>
            </ul>
        </details>
    </div>
</div>
