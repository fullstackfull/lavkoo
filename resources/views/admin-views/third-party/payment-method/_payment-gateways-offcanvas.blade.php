{{-- Everything about one gateway: what the customer sees at the checkout stands at the head and follows the form. --}}
@php
    use App\Services\Settings\MaskedCredentials;

    $key = $gateway->key_name;
    $credentials = app(MaskedCredentials::class);
    $mode = $gateway->mode ?: ($gateway->live_values['mode'] ?? 'test');
    $keys = $credentials->fields(set: $gateway->live_values);
    $skip = ['gateway', 'mode', 'status', 'supported_country', $key === 'paystack' ? 'callback_url' : 'terminal_currency', ...match ($key) { 'paymera' => ['secret_key', 'whole_amounts_only'], 'paymob_accept' => ['api_key'], default => [] }];
    $asksForKeys = array_diff(array_keys($keys), $skip) !== [];
@endphp
<form action="{{ route('admin.third-party.payment-method.addon-payment-set') }}" method="POST"
      id="{{$gateway->key_name}}-form" enctype="multipart/form-data"
      class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate>
    @csrf
    @method('PUT')
    <input name="gateway" value="{{ $gateway->key_name }}" hidden>

    <div class="offcanvas offcanvas-end k-gate-drawer" tabindex="-1" id="offcanvas-{{ $gateway->key_name }}" aria-labelledby="offcanvas-{{ $gateway->key_name }}-name" data-k-bench>
        <div class="offcanvas-header">
            <h2 id="offcanvas-{{ $gateway->key_name }}-name" dir="auto">{{ $gatewayName }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>

        <div class="offcanvas-body">
            <section class="k-night k-payview" aria-label="{{ translate('what_customers_see') }}">
                <header class="k-payview__head"><span>{{ translate('what_customers_see') }}</span><b data-k-when="!status" hidden>{{ translate('customers_do_not_see_it_now') }}</b></header>
                <div class="k-payview__paper" data-k-follows="status">
                    <p class="k-payview__ask">{{ translate('choose_how_you_pay') }}</p>
                    <div class="k-payview__way is-chosen">
                        <i class="k-payview__dot" aria-hidden="true"></i>
                        <span class="k-payview__title" dir="auto" data-k-mirror="gateway_title" data-k-empty="{{ translate('name_of_the_gateway') }}">{{ $additionalData?->gateway_title }}</span>
                        <img class="k-payview__logo" src="{{ $gatewayImgPath }}" alt="" data-k-mirror-picture="gateway_image" @if (!$gatewayImgPath) hidden @endif>
                    </div>
                    <div class="k-payview__way" aria-hidden="true"><i class="k-payview__dot"></i><span class="k-payview__title">{{ translate('cash_on_delivery') }}</span><x-k.icon name="cash" :size="20" /></div>
                    <span class="k-payview__pay">{{ translate('Pay_Now') }}</span>
                    <span class="k-payview__trial" data-k-when="mode=test" hidden>{{ translate('on_trial') }}</span>
                </div>
            </section>

            <x-k.part :title="translate('does_it_work_and_with_real_money')" :level="3">
                <x-k.line :label="translate('customers_can_choose_it_at_the_checkout')" :for="$key . '-canvas'" kind="switch">
                    @if(($gateway->is_active == 0 && $gateway->is_enabled_to_use) || ($gateway->is_active == 1))
                        <label class="switcher show-status-text" for="{{ $gateway->key_name }}-canvas">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="{{ $gateway->key_name }}-canvas"
                                   {{ $gateway['is_active'] ? 'checked' : '' }}
                                   data-modal-type="input-change"
                                   data-on-title="{{ asked(translate('want_to_Turn_ON_') . $gatewayName . translate('_as_the_Digital_Payment_method')) }}"
                                   data-off-title="{{ asked(translate('want_to_Turn_OFF_') . $gatewayName . translate('_as_the_Digital_Payment_method')) }}"
                                   data-on-message="<p>{{ translate('if_enabled_customers_can_use_this_payment_method') }}</p>"
                                   data-off-message="<p>{{ translate('if_disabled_this_payment_method_will_be_hidden_from_the_checkout_page') }}</p>">
                            <span class="switcher_control"></span>
                        </label>
                    @else
                        <label class="switcher" data-bs-toggle="modal" data-bs-target="#gateway-modal-{{ $gateway['key_name'] }}">
                            <input class="switcher_input" type="checkbox" value="1" name="status" id="{{ $gateway->key_name }}-canvas" {{ $gateway['is_active'] ? 'checked' : '' }} disabled>
                            <span class="switcher_control"></span>
                        </label>
                    @endif
                </x-k.line>
                <x-k.line :label="translate('the_way_it_works')" kind="switch">
                    <x-slot:ask>
                        <p class="k-line__hint" data-k-when="mode=live" @if ($mode !== 'live') hidden @endif>{{ translate('live_keys_take_real_money') }}</p>
                        <p class="k-line__hint" data-k-when="mode=test" @if ($mode !== 'test') hidden @endif>{{ translate('test_keys_move_no_money') }}</p>
                    </x-slot:ask>
                    <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('the_way_it_works') }}">
                        <label for="live-{{ $gateway->key_name }}"><input class="visually-hidden" type="radio" name="mode" id="live-{{ $gateway->key_name }}" value="live" {{ $mode == 'live' ? 'checked' : '' }} required>{{ translate('live') }}</label>
                        <label for="test-{{ $gateway->key_name }}"><input class="visually-hidden" type="radio" name="mode" id="test-{{ $gateway->key_name }}" value="test" data-required-msg="{{ translate('Choose_Use_Type') }}" {{ $mode == 'test' ? 'checked' : '' }} required>{{ translate('test') }}</label>
                    </div>
                </x-k.line>
            </x-k.part>

            <x-k.part :title="translate('keys')" :lead="match (true) { !$asksForKeys => translate('this_gateway_asks_for_no_keys'), $credentials->isEnabled() => translate('a_saved_key_is_not_shown_again'), default => null }" :level="3">
                @foreach($keys as $gatewayKey => $value)
                    @if(!in_array($gatewayKey, $skip))
                        @php($keyName = ucwords(translateIfKnown(str_replace('_',' ', $gatewayKey))))
                        <x-k.line :label="$keyName" :for="'gateway-key-' . $key . '-' . $gatewayKey" kind="whole" required>
                            <input type="text" class="form-control" dir="ltr" autocomplete="off" spellcheck="false" name="{{ $gatewayKey }}"
                                   data-required-msg="{{ $keyName }} {{ translate('_key_field_is_required') }}"
                                   id="gateway-key-{{ $gateway->key_name }}-{{ $gatewayKey }}"
                                   value="{{ showDemoModeInputValue(value: $credentials->shown(key: $gatewayKey, value: $value)) }}" required>
                        </x-k.line>
                    @endif
                @endforeach

                @if(isset($gateway->live_values['supported_country']))
                    <x-k.line :label="translate('supported_Country')" :for="$key . '-supported-country'" kind="whole" required>
                        <select class="js-select form-select w-100" name="supported_country" id="{{ $gateway->key_name }}-supported-country">
                            <option value="egypt" {{ $gateway->live_values['supported_country'] == 'egypt' ? 'selected' : '' }}>{{ translate('Egypt') }}</option>
                            <option value="PAK" {{ $gateway->live_values['supported_country'] == 'PAK' ? 'selected' : '' }}>{{ translate('Pakistan') }}</option>
                            <option value="KSA" {{ $gateway->live_values['supported_country'] == 'KSA' ? 'selected' : '' }}>{{ translate('Saudi Arabia') }}</option>
                            <option value="oman" {{ $gateway->live_values['supported_country'] == 'oman' ? 'selected' : '' }}>{{ translate('Oman') }}</option>
                            <option value="UAE" {{ $gateway->live_values['supported_country'] == 'UAE' ? 'selected' : '' }}>{{ translate('UAE') }}</option>
                            <option value="argentina" {{ $gateway->live_values['supported_country'] == 'argentina' ? 'selected' : '' }}>{{ translate('Argentina') }}</option>
                            <option value="brasil" {{ $gateway->live_values['supported_country'] == 'brasil' ? 'selected' : '' }}>{{ translate('Brasil') }}</option>
                            <option value="mexico" {{ $gateway->live_values['supported_country'] == 'mexico' ? 'selected' : '' }}>{{ translate('México') }}</option>
                            <option value="uruguay" {{ $gateway->live_values['supported_country'] == 'uruguay' ? 'selected' : '' }}>{{ translate('Uruguay') }}</option>
                            <option value="colombia" {{ $gateway->live_values['supported_country'] == 'colombia' ? 'selected' : '' }}>{{ translate('Colombia') }}</option>
                            <option value="chile" {{ $gateway->live_values['supported_country'] == 'chile' ? 'selected' : '' }}>{{ translate('Chile') }}</option>
                            <option value="peru" {{ $gateway->live_values['supported_country'] == 'peru' ? 'selected' : '' }}>{{ translate('Perú') }}</option>
                        </select>
                    </x-k.line>
                @endif

                @if($gateway->key_name === 'paymob_accept')
                    <x-k.line :label="translate('paymob_api_key')" for="gateway-key-paymob_accept-api_key" kind="whole"
                              :hint="translate('paymob_is_asked_about_a_payment_with_this_key_the_saved_one_is_never_shown_and_an_empty_field_leaves_it_as_it_is') . '.'">
                        <input type="password" class="form-control" dir="ltr" autocomplete="new-password" spellcheck="false" maxlength="2048" name="api_key" id="gateway-key-paymob_accept-api_key"
                               placeholder="{{ !empty($gateway->live_values['api_key']) ? translate('unchanged') : '' }}">
                        @if(!empty($gateway->live_values['api_key']))
                            <label for="gateway-key-paymob_accept-forget"><input type="checkbox" name="forget_api_key" id="gateway-key-paymob_accept-forget" value="1"> {{ translate('take_the_saved_key_away') }}</label>
                        @endif
                    </x-k.line>
                @endif
                @if($gateway->key_name === 'paymera')
                    <x-k.line :label="translate('secret_key')" for="gateway-key-paymera-secret_key" kind="whole"
                              :hint="translate('only_where_paymera_gave_the_shop_one_the_saved_key_is_never_shown_and_an_empty_field_leaves_it_as_it_is') . '.'">
                        <input type="password" class="form-control" dir="ltr" autocomplete="new-password" spellcheck="false" maxlength="512" name="secret_key" id="gateway-key-paymera-secret_key"
                               placeholder="{{ !empty($gateway->live_values['secret_key']) ? translate('unchanged') : '' }}">
                        @if(!empty($gateway->live_values['secret_key']))
                            <label for="gateway-key-paymera-forget"><input type="checkbox" name="forget_secret_key" id="gateway-key-paymera-forget" value="1"> {{ translate('take_the_saved_key_away') }}</label>
                        @endif
                    </x-k.line>
                    <x-k.line :label="translate('the_currency_this_terminal_takes')" for="gateway-key-paymera-terminal_currency" kind="whole">
                        <select class="js-select form-select w-100" id="gateway-key-paymera-terminal_currency" name="terminal_currency">
                            <option value="">{{ translate('not_recorded_every_currency_of_this_gateway_is_accepted') }}</option>
                            @foreach(app(\App\Services\Payments\PaymentGatewayCatalog::class)->declaredCurrencies()['paymera'] as $terminalCurrency => $terminalCurrencyName)
                                <option value="{{ $terminalCurrency }}" {{ ($gateway->live_values['terminal_currency'] ?? '') === $terminalCurrency ? 'selected' : '' }}>{{ $terminalCurrency }}</option>
                            @endforeach
                        </select>
                    </x-k.line>
                @endif
                @if($gateway->key_name === 'paymera')
                    <x-k.line :label="translate('amounts_paymera_is_sent')" for="gateway-key-paymera-whole_amounts_only" kind="whole"
                              :hint="translate('with_whole_amounts_only_an_amount_with_a_fraction_is_not_sent_and_the_customer_chooses_another_way') . '.'">
                        <select class="js-select form-select w-100" id="gateway-key-paymera-whole_amounts_only" name="whole_amounts_only">
                            <option value="">{{ translate('every_amount_rounded_to_a_whole_one') }}</option>
                            <option value="1" {{ (string) ($gateway->live_values['whole_amounts_only'] ?? '') === '1' ? 'selected' : '' }}>{{ translate('whole_amounts_only') }}</option>
                        </select>
                    </x-k.line>
                @endif
            </x-k.part>

            @if($gateway->key_name === 'mtn_cash')
                @include('admin-views.third-party.payment-method._mtn-terminal', ['mtnTerminal' => $gateway['mtn_terminal'] ?? null])
            @endif

            <x-k.part :title="translate('name_and_picture_at_the_checkout')" :level="3">
                <x-k.line :label="translate('name_of_the_gateway')" :for="'gateway-title-' . $key" kind="whole" required>
                    <input type="text" class="form-control" name="gateway_title" id="gateway-title-{{ $gateway->key_name }}" dir="auto" value="{{ $additionalData != null ? $additionalData->gateway_title : '' }}" required>
                </x-k.line>
                <x-k.line :label="translate('Choose_Logo')" kind="whole" required>
                    <x-k.drop shape="3/1" fit="contain" :src="$gatewayImgPath">
                        <input type="file" data-picture="payment_logo" name="gateway_image" class="upload-file__input single_file_input" aria-label="{{ translate('Choose_Logo') }}"
                               data-required-msg="{{ translate('logo_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip:['.svg']) }}">
                    </x-k.drop>
                    <x-media-guide for="payment_logo" />
                </x-k.line>
            </x-k.part>
        </div>

        <div class="offcanvas-footer">
            {{-- G-14: this form writes the merchant credentials of every market at once, so it asks the employee to prove who they are
                 again. It renders nothing while step-up is not required, which is every installation today. --}}
            <x-k.step-up id="payment-gateway-{{ $gateway->key_name }}" action="credential_change" />
            <x-k.save>
                <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save_Changes') }}</button>
            </x-k.save>
        </div>
    </div>
</form>

{{-- Separate form for MTN RSA key generation --}}
@if($gateway->key_name === 'mtn_cash')

    <form
        id="mtn-generate-keys-form"
        action="{{ route('admin.third-party.payment-method.mtn-cash.generate-keys') }}"
        method="POST"
        class="d-none">

        @csrf

    </form>

@endif

@if($gateway->key_name === 'mtn_cash' && $gateway['mtn_key_files_are_there'])

    <form
        id="mtn-import-original-keys-form"
        action="{{ route('admin.third-party.payment-method.mtn-cash.import-original-keys') }}"
        method="POST"
        class="d-none">

        @csrf

    </form>

@endif

@if($gateway->key_name === 'mtn_cash')

    <form
        id="mtn-activate-form"
        action="{{ route('admin.third-party.payment-method.mtn-cash.activate') }}"
        method="POST"
        class="d-none">

        @csrf

    </form>

@endif