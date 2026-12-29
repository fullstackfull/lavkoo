{{-- What one way of being paid asks for before the amount: a saved way is read, any other is written. Fetched when the way is chosen. --}}
@php($of = isset($withdrawRequest['id']) ? '-of-' . $withdrawRequest['id'] : '')
@if(!$withdrawalMethod)
    <p class="k-draw__hint" role="alert">{{ translate('payout_method_is_no_longer_offered') }}</p>
@else
    @if($method_type == 'custom' && isset($vendorWithdrawMethod))
        @php($methodInfo = is_array($vendorWithdrawMethod->method_info) ? $vendorWithdrawMethod->method_info : json_decode($vendorWithdrawMethod->method_info, true))
        <div class="k-draw__way">
            <h3 dir="auto">{{ $withdrawalMethod['method_name'] }}</h3>
            <input type="hidden" name="request_method_type" value="vendor">
            <x-k.facts>
                @foreach ($withdrawalMethod?->method_fields as $methodField)
                    <div>
                        <dt>{{ translate($methodField['input_name']) }}</dt>
                        <dd dir="auto">{{ $methodInfo[$methodField['input_name']] ?? '' }}</dd>
                        <input type="hidden" name="method_info[{{ $methodField['input_name'] }}]" value="{{ $methodInfo[$methodField['input_name']] ?? '' }}" {{ $methodField['is_required'] ? 'required' : '' }}>
                    </div>
                @endforeach
            </x-k.facts>
        </div>
    @else
        @foreach ($withdrawalMethod?->method_fields as $methodField)
            <x-k.field :label="translate($methodField['input_name'])" :for="'k-draw-' . $methodField['input_name'] . $of" :required="(bool) $methodField['is_required']">
                <input type="{{ $methodField['input_type'] == 'phone' ? 'tel' : $methodField['input_type'] }}" class="form-control" id="k-draw-{{ $methodField['input_name'] . $of }}"
                       placeholder="{{ translate($methodField['placeholder']) }}"
                       name="method_info[{{ $methodField['input_name'] }}]"
                    {{ $methodField['is_required'] ? 'required' : '' }}>
            </x-k.field>
        @endforeach
    @endif

    <input type="hidden" name="withdraw_method" value="{{ $withdrawalMethod['id'] }}">

    <x-k.field :label="translate('Withdraw_Amount ')" :for="'k-draw-amount' . $of" required>
        <span class="k-draw__money">
            <input type="number" id="k-draw-amount{{ $of }}" class="form-control" name="amount" step="any" min=".01" required
                   @if(isset($withdrawalTotalAmount))
                       placeholder="{{ translate('Ex') }}: {{ $walletMoney->figure(amount: $withdrawalTotalAmount) }}"
                       max="{{ $walletMoney->figure(amount: $withdrawalTotalAmount + ($vendorWallet?->total_earning ?? 0)) }}"
                       value="{{ $walletMoney->figure(amount: $withdrawalTotalAmount) }}"
                   @else
                       placeholder="{{ translate('Ex') }}: {{ $walletMoney->figure(amount: ($vendorWallet?->total_earning ?? 0)) }}"
                       max="{{ $walletMoney->figure(amount: ($vendorWallet?->total_earning ?? 0)) }}"
                   @endif
            >
            <span>{{ $walletMoney->sign() }}</span>
        </span>
    </x-k.field>
@endif
