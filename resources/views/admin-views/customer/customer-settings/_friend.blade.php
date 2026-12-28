@php use App\Utils\Convert; @endphp
<section class="k-ruling" data-k-part="{{ translate('Customer_Referral_Earning_Settings') }}">
    <header class="k-ruling__head">
        <div>
            <h2>{{ translate('Customer_Referral_Earning_Settings') }}</h2>
            <p>{{ translate('a_customer_gives_his_code_to_a_friend_and_both_win') }}</p>
        </div>
        <label class="switcher" for="ref-earning-status">
            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="ref_earning_status" id="ref-earning-status" {{ $refEarningStatus ? 'checked' : '' }}
                   data-modal-type="input-change"
                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/referral-earning-on.png') }}"
                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/referral-earning-off.png') }}"
                   data-on-title="{{ translate('want_to_Turn_ON_Referral_And_Earning_option') }}?"
                   data-off-title="{{ translate('want_to_Turn_OFF_Referral_And_Earning_option') }}?"
                   data-on-message="<p>{{ translate('if_enabled_Customers_will_earn_rewards_when_someone_registers_using_their_referral_code.') }}</p>"
                   data-off-message="<p>{{ translate('if_disabled_Customers_will_no_longer_earn_rewards_for_successful_referrals.') }}</p>">
            <span class="switcher_control"></span>
        </label>
    </header>
    @php($refEarningExchangeRate = getWebConfig(name: 'ref_earning_exchange_rate'))
    <div class="k-ruling__friends">
        <div class="k-ruling__friend">
            <h3>{{ translate('Who_share_the_Code') }}</h3>
            <p>{{ translate('set_the_reward_for_the_customer_who_is_sharing_the_code_with_friends_and_family_to_refer_the_app.') }}</p>
            <x-k.field :label="translate('earnings_to_Each_Referral')" for="ref_earning_exchange_rate">
                <span class="k-unit">
                    <input type="text" inputmode="decimal" class="form-control" name="ref_earning_exchange_rate" id="ref_earning_exchange_rate" placeholder="{{ translate('ex') . ': ' . '10' }}" {{ $refEarningStatus == 0 ? '' : 'required' }} value="{{ Convert::default($refEarningExchangeRate) ?? 0 }}">
                    <span class="k-unit__of">{{ $moneyOfTheShop }}</span>
                </span>
            </x-k.field>
            <p class="k-ruling__must" data-k-when="ref_earning_status !add_funds_to_wallet">{{ translate('must_turn_on_add_fund_to_wallet_option_otherwise_customer_can_not_receive_the_reward_amount') }}</p>
        </div>
        <div class="k-ruling__friend">
            <h3>{{ translate('Who_use_the_code') }}</h3>
            <div class="k-ruling__also">
                <span>{{ translate('customer_will_get_discount_on_first_order') }}</span>
                <label class="switcher" for="ref_earning_discount_status">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" @if (isset($referralEarningDiscountData['ref_earning_discount_status']) && $referralEarningDiscountData['ref_earning_discount_status'] == 1) checked @endif value="1" name="ref_earning_discount_status" id="ref_earning_discount_status"
                           data-modal-type="input-change"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/referral-earning-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/referral-earning-off.png') }}"
                           data-on-title="{{ translate('are_you_sure_to_turn_on_new_user_referral_reward') }}?"
                           data-off-title="{{ translate('are_you_sure_to_turn_off_new_user_referral_reward') }}?"
                           data-on-message="<p>{{ translate('customers_will_only_receive_referral_rewards_if_the_referral_and_referral_reward_options_are_enabled.') }}</p>"
                           data-off-message="<p>{{ translate('customers_will_only_receive_referral_rewards_if_the_referral_and_referral_reward_options_are_enabled.') }}</p>">
                    <span class="switcher_control"></span>
                </label>
            </div>
            <div class="k-ruling__pair form-group" data-k-name="{{ translate('Discount_Amount') }}">
                <label for="discount_amount">{{ translate('Discount_Amount') }}</label>
                <input type="number" step="{{ smallestUnitOfTheDefaultCurrency() }}" name="discount_amount" id="discount_amount" min="0" value="{{ $referralEarningDiscountData['discount_amount'] ?? '' }}" class="form-control" placeholder="{{ translate('Ex: 10') }}">
                <select name="discount_type" class="form-select" aria-label="{{ translate('discount_type') }}">
                    <option value="percentage" {{ isset($referralEarningDiscountData['discount_type']) && $referralEarningDiscountData['discount_type'] == 'percentage' ? 'selected' : '' }}>%</option>
                    <option value="flat"{{ isset($referralEarningDiscountData['discount_type']) && $referralEarningDiscountData['discount_type'] == 'flat' ? 'selected' : '' }}>$</option>
                </select>
            </div>
            <div class="k-ruling__pair form-group" data-k-name="{{ translate('Validity') }}">
                <label for="validity">{{ translate('good_for_after_he_signs_up') }}</label>
                <input type="number" name="validity" id="validity" value="{{ $referralEarningDiscountData['validity'] ?? '' }}" class="form-control" placeholder="{{ translate('Ex: 10') }}" min="1">
                <select class="form-select" name="validity_type" aria-label="{{ translate('select_Type') }}">
                    <option disabled value="">{{ translate('select_Type') }}</option>
                    @foreach (['day', 'week', 'month'] as $type)
                        <option value="{{ $type }}" {{ isset($referralEarningDiscountData['validity_type']) && $referralEarningDiscountData['validity_type'] == $type ? 'selected' : '' }}>{{ translate($type) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
</section>
