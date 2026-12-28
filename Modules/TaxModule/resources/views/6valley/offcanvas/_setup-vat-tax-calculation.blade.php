@include("taxmodule::6valley.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Setup_Vat/Tax_Calculation') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseFirebaseConfig_02" open>
            <summary>{{ translate('VAT/Tax_Settings') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('This_page_allows_you_to_manage_your_entire_tax_configuration_for_the_vendors.') }}</p>
            <p>{{ translate('accurately_calculate_charges_on_products.') }}</p>
            <p>{{ translate('From_enabling_VAT/GST_to_choosing_whether_VAT/TAX_is_included_in_or_added_to_prices,_you_have_full_control.') }}</p>
            <p>{{ translate('you_can_apply_vat_or_taxes_by_order_by_product_or_by_category') }}</p>
        </details>
        <details id="collapseFirebaseConfig_03">
            <summary>{{ translate('VAT_Calculation_Method') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('Include_in_Product_Price_When_you_select_Calculate_VAT/Tax_Included_in_Product_Price:') }}</p>
            <ul>
                <li>{{ translate('The_vat/tax_is_already_built_into_the_product_price.') }}</li>
                <li>{{ translate('No_separate_vat/tax_line_will_be_shown_on_invoices_or_reports.') }}</li>
                <li>{{ translate('VAT/TAX_reports_will_not_be_generated_from_these_totals.') }}</li>
                <li>{{ translate('Orders_will_show_a_label_like:_VAT/Tax_Included.') }}</li>
            </ul>
            <p>{{ translate('Exclude_from_Product_Price:') }}</p>
            <ul>
                <li>{{ translate('VAT/Tax_is_calculated_on_top_of_the_product_price_and_added_as_a_separate_amount.') }}</li>
                <li>{{ translate('The_VAT/TAX_appears_as_a_distinct_line_item_on_bills,_invoices,_and_order_summaries.') }}</li>
                <li>{{ translate('This_enables_accurate,_detailed_VAT/GST_reporting_for_compliance_and_accounting.') }}</li>
            </ul>
        </details>
        <details id="collapseFirebaseConfig_04">
            <summary>{{ translate('VAT/Tax_Effect_on_Order') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>1. {{ translate('Before_Activating_VAT/TAX_Status:') }}</h3>
            <p>{{ translate('Orders_placed_before_the_VAT/Tax_status_is_turned_ON_will_be_calculated_without_VAT/Tax.') }}</p>
            <p>{{ translate('The_system_will_not_apply_any_VAT/Tax_to_these_orders.') }}</p>
            <h3>2. {{ translate('After_Activating_VAT/TAX_Status') }}</h3>
            <p>{{ translate('Once_the_VAT/Tax_status_is_activated_new_orders_placed_will_have_taxes_applied_based_on_your_VAT/Tax_setup.') }}</p>
            <p>{{ translate('The_system_will_calculate_and_apply_the_correct_VAT/Tax_to_these_new_orders.') }}</p>
            <h3>3. {{ translate('If_Deactivating_VAT/Tax_Status:') }}</h3>
            <p>{{ translate('If_the_VAT/Tax_status_is_deactivated_again_any_new_orders_placed_will_be_calculated_without_VAT/Tax.') }}</p>
            <p>{{ translate('VAT/Taxes_will_not_be_applied_to_the_new_orders_until_the_VAT/Tax_status_is_reactivated.') }}</p>
        </details>
        <details id="collapseFirebaseConfig_05">
            <summary>{{ translate('Flexible_VAT/Tax_Application_Options') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('VAT/Tax_can_be_applied_with_flexibility_depending_on_business_needs.') }}</p>
            <p>{{ translate('The_VAT/Tax_is_already_built_into_the_product_price.') }}</p>
            <ul>
                <li>{{ translate('Order_Wise_VAT/Tax:_One_VAT/TAX_rate_applied_to_the_entire_order_total.') }}</li>
                <li>{{ translate('Product_Wise_VAT/Tax:_Different_VAT/TAX_rates_applied_individually_per_product.') }}</li>
                <li>{{ translate('Category_Wise_VAT/Tax:_Different_VAT/Tax_rates_apply_by_product_category.') }}</li>
            </ul>
            <h3>{{ translate('Basic_Setup') }}</h3>
            <p>{{ translate('In_the_basic_setup_you_can_select_VAT_type_(Order/Product/Category)') }}</p>
            <p>{{ translate('You_can_also_select_one_or_multiple_VAT_rates_that_you_have_previously_created._The_selected_VAT/Tax_rates_will_be_automatically_applied_to_the_corresponding_order_product_or_category_during_calculation.') }}</p>
        </details>
        <details id="collapseFirebaseConfig_06">
            <summary>{{ translate('Additional_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('The_Additional_Setup_section_allows_you_to_manage_how_taxes_are_applied_to_extra_charges.') }}</p>
            <p>{{ translate('You_can_choose_whether_VAT/Tax_should_be_added_to_additional_fees_such_as_delivery_or_packaging_charges_associated_with_an_order.') }}</p>
        </details>
    </div>
</div>
