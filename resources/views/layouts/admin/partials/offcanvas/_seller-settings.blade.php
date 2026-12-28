@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('vendors') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseSellerSettings_01" open>
            <summary>{{ translate('general_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('active_pos_for_vendor_indicates_that_the_point-of-sale_feature_is_currently_working_as_a_seller.') }}</p>
            <p>{{ translate('enable_vendor_registration_means_you_are_now_accepting_new_sellers_to_join_your_online_marketplace.') }}
            {{ translate('interested_vendors_can_sign_up_and_start_listing_their_products_on_your_platform.') }}</p>
            <p>{{ translate('minimum_order_amount_lets_you_set_a_required_minimum_total_value_for_a_customers_shopping_cart_before_they_can_complete_their_purchase.') }}
            {{ translate('_this_means_customers_will_need_to_add_enough_items_to_reach_this_specified_amount_before_they_can_proceed_to_checkout.') }}</p>
            <p>{{ translate('vendor_can_reply_on_review_activated,_you_have_the_power_to_engage_with_customer_feedback_directly_on_your_product_pages.') }}</p>
        </details>
        <details id="collapseSellerSettings_02">
            <summary>{{ translate('forget_password_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('forget_password_setup_allows_users_who_have_forgotten_their_account_password_to_easily_reset_it_and_regain_access.') }}
            {{ translate('this_setup_typically_involves_providing_a_registered_email_address_or_phone_number_to_receive_a_verification_code,_ensuring_a_secure_way_to_recover_their_account.') }}</p>
        </details>
    </div>
</div>
