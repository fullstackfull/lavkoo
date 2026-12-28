@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Orders') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseOrderSettings_01" open>
            <summary>{{ translate('general_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('order_delivery_verification_means_that_after_you_order_something,_you_will_get_a_code.') }}
            {{ translate('when_the_delivery_person_comes,_they_will_ask_for_this_code_to_make_sure_they_are_giving_the_order_to_you.') }}</p>
            <p>{{ translate('vendor_can_set_minimum_order_amount_means_that_each_seller_can_decide_on_the_smallest_order_amount_a_customer_can_place_for_their_products.') }}
            {{ translate('if_the_order_is_too_low,_the_customer_cant_buy_it.') }}</p>
            <p>{{ translate('turning_on_show_billing_address_means_customers_will_be_asked_to_fill_in_their_billing_address_when_they_place_an_order.') }}</p>
        </details>
        <details id="collapseOrderSettings_02">
            <summary>{{ translate('setup_free_delivery') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('turn_on/off_free_delivery_lets_you_decide_if_customers_get_free_shipping.') }}
            {{ translate('if_you_turn_it_on,_free_delivery_will_be_available_for_orders_over_a_specific_amount_that_you_choose.') }}</p>
            <p>{{ translate('free_delivery_responsibility_setting_allows_you_to_determine_who_will_bear_the_cost_of_providing_free_delivery_to_customers_when_their_order_meets_the_specified_minimum_amount.') }}</p>
            <p>{{ translate('free_delivery_over($):_admin_can_define_the_exact_dollar_amount_(usd)_that_an_order_needs_to_exceed_for_the_customer_to_automatically_receive_free_shipping.') }}</p>
        </details>
    </div>
</div>
