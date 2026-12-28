<x-k.dialog id="howItWorksModal" :title="translate('how_it_works')" size="narrow" scene="gift">
    <div class="modal-body k-told">
        <p><b>{{ translate('wallet_bonus_is_only_applicable_when_a_customer_wants_to_add_fund_to_wallet_via_outside_payment_gateway') }}.</b></p>
        <p>{{ translate('customer_will_get_extra_amount_to_his_or_her_wallet_additionally_with_the_amount_he_or_she_added_from_other_payment_gateways') }}</p>
        <p>{{ translate('the_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense') }}.</p>
        <p>{{ translate('where_several_bonuses_fit_the_one_with_the_highest_least_amount_counts') }}</p>
    </div>
</x-k.dialog>
