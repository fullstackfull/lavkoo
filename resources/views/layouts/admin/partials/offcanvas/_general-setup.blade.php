@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('business_setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseGeneralSetup_01" open>
            <summary>{{ translate('maintenance_mode') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('turning_on_maintenance_mode_will_temporarily_close_your_online_store.') . ' ' . translate('so_that_the_admin_can_do_important_updates_or_fixes.') }}</p>
        </details>
        <details id="collapseGeneralSetup_02">
            <summary>{{ translate('basic_information') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p><strong>{{ translate('company_Name') }}:</strong>
            {{ translate('the_company_name_often_serves_as_the_primary_identifier_for_your_business_as_a_legal_entity.') }}</p>
            <p><strong>{{ translate('email') }}:</strong>
            {{ translate('a_company_email_system_often_provides_centralized_management_and_archiving_of_business_communications.') }}</p>
            <p><strong>{{ translate('phone') }}:</strong>
            {{ translate('a_phone_number_provides_customers_and_partners_with_a_direct_and_immediate_way_to_reach_your_business_for_urgent_inquiries,_support_needs,_or_quick_questions.') }}</p>
            <p><strong>{{ translate('country') }}:</strong>
            {{ translate('country_name_field_when_setting_up_a_business_is_essential_for_a_multitude_of_reasons,_touching_upon_legal,_operational,_financial,_and_marketing_aspects.') }}</p>
            <p><strong>{{ translate('address') }}:</strong>
            {{ translate('an_address_is_legally_required_in_every_country_and_builds_trust_with_your_customers_online._') }}</p>
        </details>
        <details id="collapseGeneralSetup_03">
            <summary>{{ translate('general_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('general_setup_is_the_foundational_step_where_you_configure_essential_business_details_like_your_address,_legal_information,_and_basic_operational_settings.') }}</p>
        </details>
        <details id="collapseGeneralSetup_04">
            <summary>{{ translate('currency_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('currency_setup_lets_you_choose_the_main_(default)_currency_for_your_online_store.') }}</p>
            <p>{{ translate('you_can_add_multiple_currencies_from_the_currency_setup_page.') . ' ' . translate('but_the_default_currency_is_the_one_you_select_from_this_dropdown.') }}</p>
            <p>{{ translate('currency_position_allows_you_to_choose_where_the_currency_symbol_appears_before_(left)_or_after_(right)_the_amount.') }}</p>
            <p>{{ translate('decimals_are_those_of_each_currency_and_this_number_is_for_a_currency_without_its_own') }}</p>
        </details>
        <details id="collapseGeneralSetup_05">
            <summary>{{ translate('business_model_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('single_vendor') }}</h3>
            <p>{{ translate('a_single_vendor_e-commerce_setup_means_one_business_or_individual_is_selling_their_own_products_or_services_directly_to_customers_through_their_online_store.') }}</p>
            <h3>{{ translate('multi_vendor') }}</h3>
            <p>{{ translate('a_multi_vendor_e-commerce_setup_is_like_an_online_shopping_mall_where_multiple_independent_sellers_can_list_and_sell_their_products_or_services_all_on_the_same_website.') }}</p>
        </details>
        <details id="collapseGeneralSetup_06">
            <summary>{{ translate('payment_options') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('cash_on_delivery') }}</h3>
            <p>{{ translate('cash_on_delivery_(cod)_means_customers_pay_for_their_online_order_with_cash_when_the_delivery_person_brings_it_to_their_address.') . ' ' . translate('they_deliver_the_products_and_then_collect_the_payment_and_forward_it_to_your_business.') }}</p>
            <h3>{{ translate('digital_payment') }}</h3>
            <p>{{ translate('digital_payment_lets_customers_pay_online_for_their_orders_using_methods_like_mobile_wallets_eg_(bkash,_nagad,_rocket)_credit_debit_cards_or_internet_banking_integrated_within_the_system_when_the_order_is_placed.') . ' ' . translate('it_is_processed_automatically_and_sent_to_the_business_account_of_admin.') }}</p>
            <h3>{{ translate('offline_payment') }}</h3>
            <p>{{ translate('offline_payment_means_the_customer_places_an_order_on_your_website_but_pays_later_using_a_method_outside_the_website_like_a_direct_bank_transfer_or_paying_cash_in_person.') . ' ' . translate('after_the_payment,_the_customer_or_admin_must_update_the_payment_details_in_the_order.') }}</p>
            <p>{{ translate('the_admin_will_then_check_the_payment_and_manually_confirm_the_order.') }}</p>
        </details>
        <details id="collapseGeneralSetup_07">
            <summary>{{ translate('copyright_&_cookies_text') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <h3>{{ translate('copyright_text') }}</h3>
            <p>{{ translate('this_is_a_short_statement_that_shows_your_company_owns_the_content_on_your_website.') . ' ' . translate('it_usually_includes_the_copyright_symbol_(©),_the_year,_and_your_company_name.') }}</p>
            <p>{{ translate('it_tells_others_that_the_content_is_protected_by_copyright_law_and_cannot_be_copied_or_used_without_permission.') }}</p>
            <h3>{{ translate('company_cookies_text') }}</h3>
            <p>{{ translate('this_is_a_short_message_shown_on_the_website_to_let_visitors_know_that_the_site_uses_cookies_to_collect_information_and_improve_their_browsing_experience.') }}</p>
        </details>
    </div>
</div>
