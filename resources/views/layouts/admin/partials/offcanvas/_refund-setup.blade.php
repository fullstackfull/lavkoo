@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Refund') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseRefundSetup_01" open>
            <summary>{{ translate('Refund_Order') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('when_you_refund_an_order_for_a_customer_in_dhaka,_the_money_will_automatically_go_back_into_their_customer_wallet.') }}
            {{ translate('if_you_had_like_to_manage_these_settings_or_explore_different_refunds,_go_for_“click_here”.') }}</p>
            <p>{{ translate('refund_order_validity_(days)_means_you_can_set_how_many_days_after_ordering_that_customers_can_ask_for_a_refund.') }}</p>
            <p>{{ translate('add_refund_amount_to_wallet_status_indicates_whether_the_system_is_currently_set_to_automatically_credit_refunded_amounts_to_the_customers_wallet.') }}</p>
        </details>
    </div>
</div>
