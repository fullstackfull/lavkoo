{{-- D2-V1: a payment whose gateway does not take the customer's currency is charged in the store's own where the gateway takes that one, and
     refused where it does not. Whether even the store's own currency may stand in is a judgement about their own shop, so it is a switch,
     off until an operator turns it on. --}}
<form action="{{ route('admin.third-party.payment-method.currency-refusal') }}" method="post" id="gateway-currency-refusal-form">
    @csrf
    <div class="k-rule">
        <span class="k-rule__scale" aria-hidden="true"><x-k.icon name="coins" :size="20" /></span>
        <label class="k-rule__name" for="gateway-currency-refusal">{{ translate('refuse_a_payment_in_a_currency_the_gateway_cannot_take') }}</label>
        <label class="switcher" for="gateway-currency-refusal">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="gateway-currency-refusal"
                   {{ ($currencyRefusal ?? false) ? 'checked' : '' }}
                   data-modal-type="input-change-form"
                   data-modal-form="#gateway-currency-refusal-form"
                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/currency-on.png') }}"
                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/currency-off.png') }}"
                   data-on-title="{{ translate('want_to_refuse_payments_in_a_currency_the_gateway_cannot_take') }}"
                   data-off-title="{{ translate('want_to_let_such_payments_be_charged_in_the_stores_own_currency') }}"
                   data-on-message="<p>{{ translate('a_payment_whose_gateway_cannot_take_the_carts_currency_will_be_refused_before_anything_is_charged') }}</p>"
                   data-off-message="<p>{{ translate('with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either') }}</p>"
                   data-on-button-text="{{ translate('turn_on') }}"
                   data-off-button-text="{{ translate('turn_off') }}">
            <span class="switcher_control"></span>
        </label>
        <p class="k-rule__says">
            @if ($currencyRefusal ?? false)
                {{ translate('with_this_on_a_payment_is_refused_instead_of_being_charged_in_a_currency_the_customer_did_not_choose') }}
            @else
                {{ translate('with_it_off_such_a_payment_is_charged_in_the_stores_own_currency_and_refused_where_the_gateway_does_not_take_that_one_either') }}
            @endif
        </p>
    </div>
</form>
