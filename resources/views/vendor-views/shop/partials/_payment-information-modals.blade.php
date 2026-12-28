@foreach ($vendorWithdrawMethods as $key => $method)
    <form action="{{ route('vendor.shop.payment-information.default') }}" method="post">
        @csrf
        <input type="hidden" name="id" value="{{ $method['id'] }}">
        <x-k.dialog id="methodDefaultModal{{ $method['id'] }}" size="narrow" scene="card" :title="translate('make_it_the_first_choice')" :of="$method->method_name" :lead="translate('it_is_chosen_by_itself_when_you_ask_for_your_money')">
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('Cancel') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('make_it_the_first_choice') }}</button>
            </div>
        </x-k.dialog>
    </form>

    <form action="{{ route('vendor.shop.payment-information.delete', [$method['id']]) }}" method="post">
        @csrf
        <x-k.dialog id="methodDeleteModal{{ $method['id'] }}" size="narrow" scene="candle_out" :title="translate('take_this_card_away')" :of="$method->method_name" :lead="translate('what_was_already_paid_to_it_stays_in_your_books')">
            <div class="modal-footer">
                <button type="button" class="k-btn k-btn--ghost" data-dismiss="modal">{{ translate('keep_it') }}</button>
                <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--danger {{ getDemoModeFormButton(type: 'class') }}">{{ translate('Delete') }}</button>
            </div>
        </x-k.dialog>
    </form>

    <div class="edit-payment-offcanvas-{{ $method['id'] }} edit-payment-offcanvas offcanvas-sidebar k-asks" role="dialog" aria-modal="true" aria-labelledby="edit-payment-{{ $method['id'] }}">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content">
            <header class="offcanvas-header">
                <h2 id="edit-payment-{{ $method['id'] }}">{{ translate('change_this_payment_method') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="18" /></button>
            </header>
            <form class="k-rest edit-payment-info-form" method="POST" action="{{ route('vendor.shop.payment-information.update') }}">
                @csrf
                <input type="hidden" name="id" value="{{ $method?->id }}">
                <div class="offcanvas-body">
                    <x-k.field :label="translate('how_do_you_call_it')" for="method-name-{{ $method['id'] }}" :hint="translate('a_name_that_helps_you_tell_it_from_the_others')" required>
                        <input type="text" class="form-control" id="method-name-{{ $method['id'] }}" value="{{ $method?->method_name }}" placeholder="{{ translate('for_example_the_account_of_the_shop') }}" name="method_name" dir="auto" required>
                    </x-k.field>
                    <x-k.field :label="translate('how_are_you_paid')" for="withdraw-method-{{ $method['id'] }}" required>
                        <select name="withdraw_method_id" class="form-control payment_method" id="withdraw-method-{{ $method['id'] }}" required>
                            <option value="">{{ translate('select_payment_method') }}</option>
                            @foreach ($withdrawalMethods as $withdrawalMethod)
                                <option value="{{ $withdrawalMethod->id }}"
                                    {{ $method?->withdraw_method?->id == $withdrawalMethod->id ? 'selected' : '' }}>
                                    {{ $withdrawalMethod?->method_name ?? '' }}
                                </option>
                            @endforeach
                        </select>
                    </x-k.field>
                    @php($methodInfo = is_array($method->method_info) ? $method->method_info : json_decode($method->method_info, true))
                    <div class="dynamic_fields_wrapper-edit k-rest__fields">
                        @include('vendor-views.shop.dynamic-payment-information', ['data' => $method?->withdraw_method?->method_fields, 'kept' => $methodInfo, 'of' => 'card-' . $method['id']])
                    </div>
                    @if ($accountsNameMarkets)
                        @include('vendor-views.partials._market-of-a-row', [
                            'fieldId' => 'market-of-account-' . $method['id'], 'offered' => $accountsNameMarkets, 'chosen' => $method->country,
                            'help' => translate('the_payouts_of_this_market_are_sent_to_this_account'),
                        ])
                    @endif
                    <x-k.line kind="switch" :label="translate('offered_when_you_ask_for_your_money')" :hint="$method?->is_default ? translate('the_first_choice_is_always_offered') : null">
                        @if($method?->is_default)
                            <label class="switcher opacity-50">
                                <input type="checkbox" value="1" class="switcher_input" aria-label="{{ translate('offered_when_you_ask_for_your_money') }}" {{ $method?->is_active ? 'checked' : '' }} disabled>
                                <span class="switcher_control"></span>
                            </label>
                            <input type="hidden" value="1" name="status">
                        @else
                            <label class="switcher">
                                <input type="checkbox" value="1" name="status" class="switcher_input" aria-label="{{ translate('offered_when_you_ask_for_your_money') }}"
                                    {{ $method?->is_active ? 'checked' : '' }}>
                                <span class="switcher_control"></span>
                            </label>
                        @endif
                    </x-k.line>
                </div>
                <footer class="offcanvas-footer k-asks__foot">
                    <button type="button" data-dismiss="offcanvas" class="k-btn k-btn--secondary">{{ translate('Cancel') }}</button>
                    <button type="submit" class="k-btn k-btn--primary edit-btn">{{ translate('save_Changes') }}</button>
                </footer>
            </form>
        </div>
    </div>
@endforeach
