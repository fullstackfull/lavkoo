@php use App\Utils\Convert; @endphp
<section class="k-ruling" data-k-part="{{ translate('Customer_Wallet') }}">
    <header class="k-ruling__head">
        <div>
            <h2>{{ translate('Customer_Wallet') }}</h2>
            <p>{{ translate('he_pays_from_it_and_refunds_can_go_into_it') }}</p>
        </div>
        <label class="switcher" for="customer-wallet-status">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="customer_wallet" id="customer-wallet-status" {{ $walletStatus == 1 ? 'checked' : '' }}
                   data-modal-type="input-change"
                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/customer-wallet-on.png') }}"
                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/customer-wallet-off.png') }}"
                   data-on-title="{{ translate('want_to_Turn_ON_Customer_Wallet') }}"
                   data-off-title="{{ translate('want_to_Turn_OFF_Customer_Wallet') }}"
                   data-on-message="<p>{{ translate('if_enabled_customers_can_have_the_wallet_option_on_their_account_and_use_it_while_placing_orders_and_getting_refunds') }}</p>"
                   data-off-message="<p>{{ translate('if_disabled_customer_wallet_option_will_be_hidden_from_their_account') }}</p>">
            <span class="switcher_control"></span>
        </label>
    </header>
    <div class="k-ruling__say" data-k-wakes="customer_wallet">
        @php($addFundsToWallet = getWebConfig(name: 'add_funds_to_wallet'))
        <div class="k-ruling__also">
            <span>{{ translate('customers_may_put_money_in_themselves') }}</span>
            <label class="switcher" for="add-funds-to-wallet">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="add_funds_to_wallet" id="add-funds-to-wallet" {{ $walletStatus && $addFundsToWallet ? 'checked' : '' }} {{ $walletStatus == 0 ? 'disabled' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/wallet-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/wallet-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_Add_Fund_to_Wallet_option') }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_Add_Fund_to_Wallet_option') }}"
                       data-on-message="<p>{{ translate('if_enabled_customers_can_add_money_to_their_wallet') }}</p>"
                       data-off-message="<p>{{ translate('if_disabled_customers_would_not_be_able_to_add_money_to_their_wallet') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </div>
        @php($minimumAddFundAmount = getWebConfig(name: 'minimum_add_fund_amount'))
        @php($maximumAddFundAmount = getWebConfig(name: 'maximum_add_fund_amount'))
        <div class="k-ruling__sentence">
            <label for="minimum_add_fund_amount">{{ translate('each_time_from') }}</label>
            <span class="k-unit form-group">
                <input data-k-name="{{ translate('minimum_Add_Amount') }}" type="text" inputmode="decimal" class="form-control" name="minimum_add_fund_amount" id="minimum_add_fund_amount" placeholder="{{ translate('ex') . ': ' . '10' }}" value="{{ Convert::default($minimumAddFundAmount) ?? 0 }}" {{ $walletStatus == 0 ? 'disabled' : '' }}>
                <span class="k-unit__of">{{ $moneyOfTheShop }}</span>
            </span>
            <label for="maximum_add_fund_amount">{{ lcfirst(translate('up_to')) }}</label>
            <span class="k-unit form-group">
                <input data-k-name="{{ translate('maximum_Add_Amount') }}" type="text" inputmode="decimal" class="form-control" name="maximum_add_fund_amount" id="maximum_add_fund_amount" placeholder="{{ translate('ex') . ': ' . '10' }}" value="{{ Convert::default($maximumAddFundAmount) ?? 0 }}" {{ $walletStatus == 0 ? 'disabled' : '' }}>
                <span class="k-unit__of">{{ $moneyOfTheShop }}</span>
            </span>
        </div>
    </div>
    @if (function_exists('getCheckAddonPublishedStatus') && getCheckAddonPublishedStatus(moduleName: 'Auction'))
        @php($activeAuctionForCustomer = getWebConfig('active_auction_for_customer') ?? 0)
        <x-k.line :label="translate('active_auction_for_customer')" for="auction-active-for-customer" kind="switch"
                  :hint="getWebConfig(name: 'auction_feature_status') != 1 ? translate('Auction_feature_is_currently_disabled._Go_to_Auction_Configuration_to_enable_it_first,_then_activate_this_setting.') : translate('if_enabled,_customers_can_create_auctions._once_this_feature_is_turned_off,_customer_cannot_create_new_auctions.')">
            <label class="switcher" for="auction-active-for-customer">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="active_auction_for_customer" id="auction-active-for-customer" {{ getWebConfig(name: 'auction_feature_status') == 1 && $activeAuctionForCustomer == 1 ? 'checked' : '' }} @if(getWebConfig(name: 'auction_feature_status') != 1) disabled @endif
                       data-modal-type="input-change"
                       data-on-title="{{ translate('want_to_Turn_ON_Auction_for_Customer') }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_Auction_for_Customer') }}"
                       data-on-message="<p>{{ translate('if_enabled,_customers_can_create_auctions.') }}</p>"
                       data-off-message="<p>{{ translate('once_this_feature_is_turned_off,_customer_cannot_create_new_auctions.') }}</p>">
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
    @endif
</section>
