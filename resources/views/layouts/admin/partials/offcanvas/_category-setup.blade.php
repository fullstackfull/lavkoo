@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Business Setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseBS_01" open>
            <summary>{{ translate('Maintenance_Mode') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('maintenance_mode_temporarily_closes_your_online_store_to_customers_while_the_admin_performs_essential_maintenance_tasks.') }}</p>
        </details>
        <details id="collapseBS_02">
            <summary>{{ translate('Basic_Information') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('Company_Name') }}</h3>
            <p>{{ translate('the_company_name_often_serves_as_the_primary_identifier_for_your_business_as_a_legal_entity.') }}</p>
            <h3>{{ translate('Email') }}</h3>
            <p>{{ translate('a_company_email_system_often_provides_centralized_management_and_archiving_of_business_communications.') }}</p>
            <h3>{{ translate('Phone') }}</h3>
            <p>{{ translate('a_phone_number_provides_customers_and_partners_with_a_direct_and_immediate_way_to_reach_your_business_for_urgent_inquiries,_support_needs,_or_quick_questions.') }}</p>
            <h3>{{ translate('Country') }}</h3>
            <p>{{ translate('country_name_field_when_setting_up_a_business_is_essential_for_a_multitude_of_reasons,_touching_upon_legal,_operational,_financial,_and_marketing_aspects.') }}</p>
            <h3>{{ translate('Address') }}</h3>
            <p>{{ translate('an_address_is_legally_required_in_every_country_and_builds_trust_with_your_customers_online.') }}</p>
        </details>
        <details id="collapseBS_03">
            <summary>{{ translate('General_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('general_setup_is_the_foundational_step_where_you_configure_essential_business_details_like_your_address,_legal_information,_and_basic_operational_settings.') }}</p>
        </details>
        <details id="collapseBS_04">
            <summary>{{ translate('Currency_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('currency_setup_lets_you_define_the_primary_currency_for_your_ecommerce_store.') }}
            {{ translate('select_currency_dropdown_option_helps_to_choose_multiple_currencies.') }}</p>
            <p>{{ translate('currency_position_helps_to_choose_the_symbol_position_left_or_right.') }}</p>
            <p>{{ translate('digit_after_decimal_point_indicates_the_zeros_after_the_decimal_point.') }}</p>
        </details>
        <details id="collapseBS_05">
            <summary>{{ translate('Business_Model_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('Single_Vendor') }}</h3>
            <p>{{ translate('a_single_vendor_e-commerce_setup_means_one_business_or_individual_is_selling_their_own_products_or_services_directly_to_customers_through_their_online_store.') }}</p>
            <h3>{{ translate('Multi_Vendor') }}</h3>
            <p>{{ translate('a_multi_vendor_e-commerce_setup_is_like_an_online_shopping_mall_where_multiple_independent_sellers_can_list_and_sell_their_products_or_services_all_on_the_same_website.') }}</p>
        </details>
        <details id="collapseBS_06">
            <summary>{{ translate('Payment_Options') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('Cash_On_Delivery') }}</h3>
            <p>{{ translate('cash_on_delivery_means_customers_pay_for_their_online_order_with_cash_when_the_delivery_person_brings_it_to_their_address.') }}
            {{ translate('the_delivery_service_then_collects_the_payment_and_forwards_it_to_your_business.') }}</p>
            <h3>{{ translate('Digital_Payment') }}</h3>
            <p>{{ translate('digital_payment_lets_customers_pay_online_for_their_orders_using_methods_like_mobile_wallets_(e.g.,_bkash,_nagad,_rocket),_credit/debit_cards,_or_internet_banking_before_the_product_is_shipped.') }}
            {{ translate('the_payment_is_processed_electronically_and_transferred_to_your_business_account.') }}</p>
            <h3>{{ translate('Offline_Payment') }}</h3>
            <p>{{ translate('offline_payment_means_customers_complete_their_e-commerce_order_but_pay_for_it_through_a_method_outside_your_website,_like_direct_bank_transfer_or_in-person_cash_deposit.') }}</p>
        </details>
        <details id="collapseBS_07">
            <summary>{{ translate('Copyright_And_Cookies_Text') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('Copyright_Text') }}</h3>
            <p>{{ translate('company_copyright_text_is_a_statement_that_claims_legal_ownership_and_protection_of_original_content,_typically_including_the_copyright_symbol_(©),_the_year_of_first_publication,_and_company_name.') }}
            {{ translate('this_text_informs_others_that_the_work_is_protected_by_copyright_law_and_cannot_be_copied_or_used_without_permission.') }}</p>
            <h3>{{ translate('Cookies_Text') }}</h3>
            <p>{{ translate('a_company_cookies_text_is_a_short_notification_displayed_on_their_website,_informing_visitors_that_the_site_uses_cookies_to_collect_data_and_improve_their_experience.') }}</p>
        </details>
    </div>
</div>
