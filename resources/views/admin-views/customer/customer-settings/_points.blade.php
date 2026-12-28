<section class="k-ruling" data-k-part="{{ translate('Customer_Loyalty_Point') }}">
    <header class="k-ruling__head">
        <div>
            <h2>{{ translate('Customer_Loyalty_Point') }}</h2>
            <p>{{ translate('he_collects_them_and_turns_them_into_money_in_his_wallet') }}</p>
        </div>
        <label class="switcher" for="customer-loyalty-point">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="customer_loyalty_point" id="customer-loyalty-point" {{ $loyaltyPointStatus ? 'checked' : '' }}
                   data-modal-type="input-change"
                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/loyalty-on.png') }}"
                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/loyalty-off.png') }}"
                   data-on-title="{{ translate('want_to_Turn_ON_Loyalty_Point') }}"
                   data-off-title="{{ translate('want_to_Turn_OFF_Loyalty_Point') }}"
                   data-on-message="<p>{{ translate('if_enabled_the_loyalty_point_option_will_be_available_to_the_customers_account') }}</p>"
                   data-off-message="<p>{{ translate('if_disabled_loyalty_point_option_will_be_hidden_from_the_customers_account') }}</p>">
            <span class="switcher_control"></span>
        </label>
    </header>
    @php($loyaltyPointExchangeRate = getWebConfig(name: 'loyalty_point_exchange_rate'))
    @php($loyaltyPointMinimumPoint = getWebConfig(name: 'loyalty_point_minimum_point'))
    @php($loyaltyPointEachOrder = getWebConfig(name: 'loyalty_point_for_each_order'))
    @php($loyaltyPointItemPurchasePoint = getWebConfig(name: 'loyalty_point_item_purchase_point'))
    <div class="k-ruling__say" data-k-wakes="customer_loyalty_point">
        <div class="k-ruling__sentence">
            <label for="loyalty_point_exchange_rate">{{ translate('points_that_make') }} <bdi class="k-num">{{ $onePieceOfMoney }}</bdi></label>
            <span class="form-group">
                <input data-k-name="{{ translate('Equivalent_Points_Needed_to_Redeem') }}" type="text" inputmode="decimal" class="form-control" name="loyalty_point_exchange_rate" {{ $loyaltyPointStatus == 0 ? '' : 'required' }} id="loyalty_point_exchange_rate" placeholder="{{ translate('ex') . ': ' . '10' }}" value="{{ $loyaltyPointExchangeRate ?? 0 }}" required>
            </span>
            <label for="minimum_transfer_point">{{ lcfirst(translate('and_he_can_change_them_from')) }}</label>
            <span class="form-group">
                <input data-k-name="{{ translate('minimum_Point_Required_To_Convert') }}" type="text" inputmode="decimal" class="form-control" name="minimum_transfer_point" id="minimum_transfer_point" placeholder="{{ translate('ex') . ': ' . '2' }}" {{ $loyaltyPointStatus == 0 ? '' : 'required' }} value="{{ $loyaltyPointMinimumPoint ?? 0 }}">
            </span>
            <span>{{ lcfirst(translate('points_onwards')) }}</span>
        </div>
        <div class="k-ruling__also">
            <span>{{ translate('every_order_brings_points') }}</span>
            <label class="switcher" for="customer-loyalty-point-each-order">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="loyalty_point_for_each_order" id="customer-loyalty-point-each-order" {{ $loyaltyPointStatus && $loyaltyPointEachOrder ? 'checked' : '' }} {{ $loyaltyPointStatus ? '' : 'disabled' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/loyalty-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/loyalty-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_Loyalty_Point_on_Each_Order') }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_Loyalty_Point_on_Each_Order') }}"
                       data-on-message="<p>{{ translate('if_enabled_the_loyalty_point_option_will_be_available_to_the_customers_each_order_when_order_place') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_loyalty_point_option_will_be_hidden_from_the_customers_each_order_when_order_place') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </div>
        <div class="k-ruling__sentence">
            <label for="item_purchase_point">{{ translate('the_points_he_gets_are') }}</label>
            <span class="form-group">
                <input data-k-name="{{ translate('Earning_Percentage') }}" type="number" class="form-control" name="item_purchase_point" id="item_purchase_point" placeholder="{{ translate('ex') . ': ' . '2' }}" value="{{ $loyaltyPointItemPurchasePoint ?? 1 }}" min="0" step="any" {{ $loyaltyPointStatus == 1 ? 'required' : '' }}>
            </span>
            <span>{{ translate('percent_of_the_amount_of_the_order') }}</span>
        </div>
    </div>
</section>
