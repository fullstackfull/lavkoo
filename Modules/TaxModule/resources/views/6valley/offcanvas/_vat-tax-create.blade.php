@include("taxmodule::6valley.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <div>
            <h2 id="offcanvasSetupGuideLabel">{{ translate('All_VAT/TAX_List') }}</h2>
            <p>{{ translate('this_section_allows_you_to_manage_all_taxes_applied_to_your_products.') }}</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseFirebaseConfig_01" open>
            <summary>{{ translate('What_is_Tax') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('tax_is_a_mandatory_charge_added_to_a_customer’s_bill_as_per_local_government_regulations.') }}</p>
            <p>{{ translate('common_types_include_vat_(value_added_tax),_gst_(goods_and_services_tax),_and_income_tax.') }}</p>
            <p>{{ translate('the_types_and_rates_of_taxes_may_vary_depending_on_the_country_or_region_your_business_operates_in.') }}</p>
        </details>
        <details id="collapseFirebaseConfig_02">
            <summary>{{ translate('Why_Set_Up_Taxes') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_rates_you_set_here_are_used_to_work_out_the_tax_on_orders') }}</p>
            <p>{{ translate('accurately_calculate_charges_on_products.') }}</p>
            <p>{{ translate('automatically_apply_the_correct_rates_during_checkout_and_invoicing.') }}</p>
            <p>{{ translate('help_generate_proper_tax_reports_for_your_accounting.') }}</p>
        </details>
        <details id="collapseFirebaseConfig_03">
            <summary>{{ translate('How_to_Create_VAT/Tax') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>1. {{ translate('Set_VAT/Tax_Availability') }}</h3>
            <p>{{ translate('Toggle_the_Status_switch_ON_to_activate_the_VAT/Tax.') }}</p>
            <p>{{ translate('If_left_OFF_the_VAT/Tax_will_be_created_but_not_applied_to_any_transactions') }}</p>
            <h3>2. {{ translate('Enter_VAT/Tax_Name') }}</h3>
            <p>{{ translate('In_the_VAT/Tax_name_field_type_the_name_of_the_VAT/Tax.') }}</p>
            <p>{{ translate('Example:_Service_Tax,_VAT_GST,_Sales_Tax') }}</p>
            <h3>3. {{ translate('Enter_VAT/Tax_Rate') }}</h3>
            <p>{{ translate('In_the_VAT/Tax_rate_field_input_the_percentage_value_of_the_VAT/Tax.') }}</p>
            <h3>4. {{ translate('Submit_the_VAT/Tax') }}</h3>
            <p>{{ translate('Click_the_Submit_button_to_save_the_new_tax.') }}</p>
            <p>{{ translate('Optionally_click_Reset_to_clear_the_form_if_needed.') }}</p>
        </details>
        <details id="collapseFirebaseConfig_04">
            <summary>{{ translate('VAT/Tax_Edit') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('Once_a_vat/tax_is_added,_its_name_cannot_be_changed_and_it_cannot_be_deleted.') }} {{ translate('Only_the_vat/tax_rate_can_be_updated_later.') }}</p>
        </details>
        <details id="collapseFirebaseConfig_05">
            <summary>{{ translate('List_of_VAT_TAX') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('From_this_list,_you_can_manage_all_your_VAT/Tax_records_in_one_place._Use_the_Export_Button_to_quickly_back_up_the_VAT/Tax_list.') }}</p>
            <p>{{ translate('You_can_also_add_new_entries_by_clicking_the_Create_VAT/Tax_button.') }}</p>
            <p>{{ translate('Additionally,_each_VAT/Tax_entry_can_be_activated_or_deactivated_at_any_time_by_toggling_its_status_on_or_off.') }}</p>
        </details>
    </div>
</div>
