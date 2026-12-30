@extends('layouts.admin.app')

@use('App\Services\Storefront\HomeCountry')

@section('title', translate('MyFatoorah'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="HomeCountry::is('SA') ? translate('MyFatoorah_Saudi_Arabia') : translate('MyFatoorah')" :back="route('admin.third-party.payment-method.index')" :backLabel="translate('back_to_payment_gateways')">
            <x-slot:actions>
                <x-k.badge :tone="$config['mode'] === 'live' ? 'success' : 'warning'">{{ $config['mode'] === 'live' ? translate('live_production') : translate('sandbox_test') }}</x-k.badge>
                <x-k.button icon="key" href="#myfatoorah-keys">{{ translate('keys_and_settings') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        {{-- Why the gateway is or is not taking payments, in one line, before anything else on the page. An operator who has filled the form in and sees
             nothing at checkout needs this sentence, and without it the only way to find out is to try a real payment. --}}
        @include('admin-views.third-party.payment-method.partials._connection-wire')

        @if(!$environmentEnabled)
            <div class="k-warn" role="note">
                <x-k.icon name="alert" :size="20" />
                <p>
                    <strong>{{ translate('this_deployment_has_myfatoorah_switched_off_at_the_environment_level') }}</strong> (<code>MYFATOORAH_ENABLED</code>).
                    {{ translate('no_payment_or_connection_test_will_be_attempted_until_it_is_on') }}.
                    {{ translate('payments_already_in_flight_are_still_verified_so_no_money_is_stranded') }}.
                </p>
            </div>
        @endif

        @if(!$requireSignature)
            <div class="k-warn" role="note">
                <x-k.icon name="shield" :size="20" />
                <p>
                    <strong>{{ translate('webhook_signature_checking_is_switched_off') }}</strong> (<code>MYFATOORAH_WEBHOOK_REQUIRE_SIGNATURE</code>).
                    {{ translate('unsigned_payment_notifications_will_be_accepted_this_must_never_be_the_case_in_production') }}.
                </p>
            </div>
        @endif

        @if($attention['mismatched'] > 0 || $attention['stuck'] > 0 || $attention['in_doubt'] > 0)
            {{-- Everything here is money that exists with no order released for it, or an order that cannot be paid until someone acts. Nothing else on this
                 page matters as much. --}}
            <section class="k-stranded">
                <h2 class="k-stranded__title">{{ translate('these_need_a_person') }}</h2>
                <ul class="k-stranded__all">
                    @if($attention['mismatched'] > 0)
                        <li>
                            <b class="k-num">{{ $attention['mismatched'] }}</b>
                            <p>{{ translate('payment(s)_were_paid_but_for_a_different_amount_currency_or_order_reference') }}.</p>
                            <a href="{{ route('admin.third-party.payment-method.myfatoorah.index', ['status' => 'mismatch']) }}#payments">{{ translate('show_these_payments') }}</a>
                        </li>
                    @endif
                    @if($attention['stuck'] > 0)
                        <li>
                            <b class="k-num">{{ $attention['stuck'] }}</b>
                            <p>
                                {{ translate('payment(s)_were_confirmed_but_their_order_was_never_created') }}.
                                @if($attention['hook_unverifiable'] > 0)
                                    <strong class="k-num">{{ $attention['hook_unverifiable'] }}</strong>
                                    {{ translate('of_those_began_creating_the_order_so_whether_the_work_ran_once_cannot_be_established_from_here') }}.
                                    {{ translate('check_the_order_the_stock_the_shipment_and_the_wallet_before_applying_it') }}.
                                @endif
                            </p>
                            <a href="{{ route('admin.third-party.payment-method.myfatoorah.index', ['status' => 'paid']) }}#payments">{{ translate('show_these_payments') }}</a>
                        </li>
                    @endif
                    @if($attention['in_doubt'] > 0)
                        <li>
                            <b class="k-num">{{ $attention['in_doubt'] }}</b>
                            <p>
                                {{ translate('payment(s)_were_started_and_myfatoorah_never_said_whether_an_invoice_exists') }}.
                                {{ translate('the_customer_cannot_pay_this_order_again_until_you_check_the_portal_and_release_it') }}.
                            </p>
                            <a href="{{ route('admin.third-party.payment-method.myfatoorah.index', ['status' => 'created']) }}#payments">{{ translate('show_these_payments') }}</a>
                        </li>
                    @endif
                </ul>
            </section>
        @endif

        @include('admin-views.third-party.payment-method.partials._payment-attempts')

        <x-k.bench class="k-account-bench" id="myfatoorah-keys">
            <form action="{{ route('admin.third-party.payment-method.myfatoorah.settings') }}" method="POST" class="k-pane k-sheet">
                @csrf
                @method('PUT')

                <x-k.part :title="translate('which_account_takes_the_payments')" :lead="translate('saved_keys_are_encrypted_and_are_never_displayed_again') . '. ' . translate('leave_a_field_empty_to_keep_the_key_that_is_already_saved') . '.'">
                    <div class="k-accounts" role="radiogroup" aria-label="{{ translate('mode') }}">
                        @include('admin-views.third-party.payment-method.partials._account-keys', ['mode' => 'test', 'name' => translate('sandbox_test'), 'host' => $sandboxHost, 'file' => $files['test']])
                        @include('admin-views.third-party.payment-method.partials._account-keys', ['mode' => 'live', 'name' => translate('live_production'), 'host' => $liveHost, 'file' => $files['live']])
                    </div>
                </x-k.part>

                @if ($addressesToWrite !== [])
                    <x-k.part :title="translate('where_myfatoorah_takes_real_payments')" :lead="translate('myfatoorah_gives_every_country_an_address_of_its_own_it_stands_in_your_agreement_or_ask_their_support') . '.'">
                        @foreach ($addressesToWrite as $country => $address)
                            <x-k.line :label="\App\Services\Storefront\StorefrontChoice::nameOf(country: $country)" :for="'live-host-' . $country" kind="whole">
                                <input type="text" class="form-control" id="live-host-{{ $country }}" name="live_hosts[{{ $country }}]" dir="ltr" inputmode="url" autocomplete="off" spellcheck="false"
                                       maxlength="190" placeholder="https://….myfatoorah.com" value="{{ old('live_hosts.' . $country, $address) }}">
                                @error('live_hosts.' . $country)<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
                            </x-k.line>
                        @endforeach
                    </x-k.part>
                @endif

                <x-k.part :title="translate('what_the_customer_finds')">
                    <x-k.line :label="translate('name_shown_to_customers')" for="gateway_title" kind="whole" required>
                        <input type="text" class="form-control" id="gateway_title" name="gateway_title" dir="auto" value="{{ $config['title'] }}" maxlength="120" required>
                    </x-k.line>
                    <x-k.line :label="translate('Currency')" for="currency" :hint="translate('fixed_for_this_integration_a_payment_in_any_other_currency_is_refused') . '.'">
                        <input type="text" class="form-control" id="currency" value="{{ $config['currency'] }}" disabled>
                    </x-k.line>
                    <x-k.line :label="translate('payment_methods_to_show_on_the_hosted_page')" kind="whole"
                              :hint="empty($config['account_methods']) ? null : translate('read_from_your_myfatoorah_account_leave_all_unticked_to_show_everything_the_account_allows') . '.'">
                        @if(!empty($config['account_methods']))
                            <div class="k-ways-offered">
                                @foreach($config['account_methods'] as $method)
                                    <label for="method-{{ $loop->index }}">
                                        <input type="checkbox" name="enabled_methods[]" value="{{ $method['api_name'] }}" id="method-{{ $loop->index }}"
                                               {{ in_array($method['api_name'], $config['enabled_methods'] ?? [], true) ? 'checked' : '' }}>
                                        <span dir="auto">{{ $method['name'] }}</span> <small>{{ $method['currency'] }}</small>
                                    </label>
                                @endforeach
                            </div>
                        @endif
                        <button type="submit" form="myfatoorah-refresh-methods" class="k-btn k-btn--secondary k-btn--sm" {{ $environmentEnabled ? '' : 'disabled' }}><x-k.icon name="refresh" :size="15" />{{ translate('refresh_payment_methods') }}</button>
                    </x-k.line>
                </x-k.part>

                <x-k.step-up id="myfatoorah-settings" action="credential_change" class="k-account-bench__sure" />
                <x-k.save>
                    <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                </x-k.save>
            </form>

            <x-slot:side>
                <x-k.look :title="translate('what_customers_see')">
                    <div class="k-payview__paper">
                        <p class="k-payview__ask">{{ translate('choose_how_you_pay') }}</p>
                        <div class="k-payview__way is-chosen">
                            <i class="k-payview__dot" aria-hidden="true"></i>
                            <span class="k-payview__title" dir="auto" data-k-mirror="gateway_title" data-k-empty="{{ translate('name_shown_to_customers') }}">{{ $config['title'] }}</span>
                            <x-k.icon name="card" :size="20" />
                        </div>
                        <div class="k-payview__way" aria-hidden="true"><i class="k-payview__dot"></i><span class="k-payview__title">{{ translate('cash_on_delivery') }}</span><x-k.icon name="cash" :size="20" /></div>
                        <span class="k-payview__pay">{{ translate('Pay_Now') }}</span>
                        <span class="k-payview__trial" data-k-when="mode=test" @if ($config['mode'] !== 'test') hidden @endif>{{ translate('on_trial') }}</span>
                    </div>
                </x-k.look>
            </x-slot:side>
        </x-k.bench>

        @foreach(['test', 'live'] as $mode)
            <form action="{{ route('admin.third-party.payment-method.myfatoorah.test-connection') }}" method="POST" id="myfatoorah-test-{{ $mode }}">
                @csrf
                <input type="hidden" name="mode" value="{{ $mode }}">
            </form>
        @endforeach
        <form action="{{ route('admin.third-party.payment-method.myfatoorah.refresh-methods') }}" method="POST" id="myfatoorah-refresh-methods">
            @csrf
            <input type="hidden" name="mode" value="{{ $config['mode'] }}">
        </form>

        @include('admin-views.third-party.payment-method.partials._webhook-letters')
    </div>
@endsection
