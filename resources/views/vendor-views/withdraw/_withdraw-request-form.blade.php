<div class="k-draw__asks">
    @if (count($vendorWithdrawMethods) <= 0)
        <p class="k-draw__hint">
            {{ translate('you_can_send_a_withdrawal_request_to_the_admin_using_the_available_methods_.') }}
            {{ translate('to_avoid_entering_details_each_time,') }}
            {{ translate('set_up_your_payment_info_on_the_payment_options_page_.') }}
            <a href="{{ route('vendor.shop.payment-information.index') }}" target="_blank">{{ translate('Payment_Options_Page') }}</a>
        </p>
    @endif

    <x-k.field :label="translate('Select_Withdrawal_Method')" for="k-draw-method" required :help="translate('select_a_withdrawal_method_to_set_up_your_payment_details_for_sending_withdrawal_requests_to_the_admin_.')">
        <select name="withdraw_method" id="k-draw-method" class="form-control js-select2-custom vendor-withdrawal-method with_note {{ Request::is('vendor/dashboard') ? 'vendor-withdrawal-method-dashboard' : '' }}" data-note-id="note-withdrawal-method" required data-route="{{ route('vendor.business-settings.withdraw.render-withdraw-method-infos') }}">
            <option value="" disabled {{ $vendorWithdrawMethods->contains('is_default', true) ? '' : 'selected' }}>{{ translate('Select') }}</option>
            @if (count($vendorWithdrawMethods) > 0)
                <optgroup label="{{ translate('my_saved_ways') }}">
                    @foreach ($vendorWithdrawMethods as $vendorWithdrawMethod)
                        <option value="{{ $vendorWithdrawMethod['id'] }}" data-type="custom" {{ $vendorWithdrawMethod['is_default'] ? 'selected' : '' }}>{{ $vendorWithdrawMethod['method_name'] }}</option>
                    @endforeach
                </optgroup>
            @endif
            @if (count($withdrawalMethods) > 0)
                @if (count($vendorWithdrawMethods) > 0)
                    <optgroup label="{{ translate('other_ways') }}">
                @endif
                @foreach ($withdrawalMethods as $withdrawalMethod)
                    <option value="{{ $withdrawalMethod['id'] }}" data-type="pre-defined">{{ $withdrawalMethod['method_name'] }}</option>
                @endforeach
                @if (count($vendorWithdrawMethods) > 0)
                    </optgroup>
                @endif
            @endif
        </select>
        <div id="note-withdrawal-method" class="d-none">
            <li class="select2-custom-note">
                <p class="k-draw__hint">
                    {{ translate('save_your_payments_info_for_easy_use,_setup_from_here') }}
                    <a href="{{ route('vendor.shop.payment-information.index') }}" target="_blank">{{ translate('payments_setup.') }}</a>
                </p>
            </li>
        </div>
    </x-k.field>

    <div class="k-draw__asked" id="withdraw-request-method-filed" aria-live="polite">
        @foreach ($vendorWithdrawMethods as $vendorWithdrawMethod)
            @if ($vendorWithdrawMethod['is_default'])
                @php($methodInfo = is_array($vendorWithdrawMethod->method_info) ? $vendorWithdrawMethod->method_info : json_decode($vendorWithdrawMethod->method_info, true))
                <div class="k-draw__way">
                    <h3>{{ $vendorWithdrawMethod['withdraw_method']['method_name'] }}</h3>
                    <input type="hidden" name="request_method_type" value="vendor">
                    <input type="hidden" name="withdraw_method" value="{{ $vendorWithdrawMethod['withdraw_method_id'] }}">
                    <x-k.facts>
                        @foreach ($vendorWithdrawMethod['withdraw_method']?->method_fields ?? [] as $methodField)
                            <div>
                                <dt>{{ translate($methodField['input_name']) }}</dt>
                                <dd dir="auto">{{ $methodInfo[$methodField['input_name']] ?? '' }}</dd>
                                <input type="hidden" name="method_info[{{ $methodField['input_name'] }}]" value="{{ $methodInfo[$methodField['input_name']] ?? '' }}" {{ $methodField['is_required'] ? 'required' : '' }}>
                            </div>
                        @endforeach
                    </x-k.facts>
                </div>
                <x-k.field :label="translate('Withdraw_Amount ')" for="k-draw-amount" required>
                    <span class="k-draw__money">
                        <input type="number" id="k-draw-amount" class="form-control" name="amount" step="any" min=".01" required placeholder="{{ translate('Ex') }}: {{ $walletMoney->figure(amount: $vendorWallet?->total_earning ?? 0) }}" max="{{ $walletMoney->figure(amount: $vendorWallet?->total_earning ?? 0) }}">
                        <span>{{ $walletMoney->sign() }}</span>
                    </span>
                </x-k.field>
            @endif
        @endforeach
    </div>
</div>
