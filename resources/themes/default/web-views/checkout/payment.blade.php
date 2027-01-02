@extends('layouts.front-end.app')

@section('title', translate('choose_Payment_Method'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/payment.css') }}">
@endpush

@section('content')
    <x-lk.area name="buying" />
    @php($pays = translate('Pay') . ' :amount')
    {{-- A way that is switched off counts among those the shop has set up, so what is really offered here is asked once more: a page without one must say so. --}}
    @php($isAnyOffered = $activeMinimumMethods && (($cashOnDeliveryBtnShow && $cash_on_delivery['status']) || (auth('customer')->check() && $wallet_status == 1) || ($digital_payment['status'] == 1 && count($payment_gateways_list) > 0) || (($offline_payment['status'] ?? 0) && count($offline_payment_methods) > 0)))
    @php($comesBack = translate('you_pay_on_the_secure_page_of_the_provider_and_come_back_here'))
    @php($inOrder = $waysHere?->inOrder() ?? ['cash_on_delivery', 'wallet', 'online', 'offline_payment'])
    @php($everyGateway = collect($payment_gateways_list))
    @php($wallets = $waysHere?->wallets() ?? [])
    @php($chosenAtFirst = $waysHere ? $waysHere->chosenAtFirst() : 'cash_on_delivery')
    <div class="container lk-buys {{ $isAnyOffered && !$isBasketBeingPaid ? '' : 'has-no-way' }}">
        <x-lk.page-head :title="translate('how_would_you_like_to_pay')">
            @include('web-views.partials._checkout-steps', ['step' => 3])
        </x-lk.page-head>
        <div class="lk-buying">
            <div class="lk-pays">
                @include('web-views.partials._customs-duty-notice')
                @include('web-views.partials._order-tax-notice')
                @includeWhen($choosesTheWayOfDelivery ?? false, 'web-views.partials._way-of-delivery-place')

                @if ($openPayment && !$isBasketBeingPaid)
                    @include('web-views.partials._payment-still-open', ['openPayment' => $openPayment])
                @endif

                @if ($isBasketBeingPaid)
                    @include('web-views.partials._payment-waits', ['openPayment' => $openPayment, 'level' => 2])
                @elseif (!$isAnyOffered)
                    <x-lk.empty scene="card" :title="translate('payment_methods_are_not_available_at_this_time.')" :text="translate('your_basket_stays_as_it_is_write_to_us_and_we_will_help')">
                        <x-lk.button :href="route('contacts')" icon="mail">{{ translate('contact_us') }}</x-lk.button>
                    </x-lk.empty>
                @else
                    @include('web-views.partials._email-of-the-customer')
                    <div class="lk-ways-to-pay" data-lk-ways-to-pay data-lk-seen-before="{{ translate('you_looked_at_this_one_beside_the_price') }}" @if ($waysHere) data-lk-pays-in="{{ $waysHere->context->market }}-{{ $waysHere->context->currency }}" @endif role="group" aria-label="{{ translate('choose_Payment_Method') }}">
                        @foreach ($inOrder as $place)
                        @if ($place === 'cash_on_delivery')
                        @if ($cashOnDeliveryBtnShow && $cash_on_delivery['status'])
                            <div id="cod-for-cart" class="lk-way cod-for-cart">
                                <form action="{{ route('checkout-complete') }}" method="post" class="needs-validation" id="cash_on_delivery_form">
                                    @csrf
                                    @include('web-views.partials._accepted-documents')
                                    @include('web-views.partials._what-was-seen')
                                    <input type="hidden" name="payment_method" value="cash_on_delivery">
                                    <input type="hidden" name="bring_change_amount" id="bring_change_amount_value">
                                    <input type="hidden" name="{{ \App\Services\Checkout\OneOrderPerCheckoutSubmit::FIELD }}" value="{{ $checkoutKey }}">
                                    @include('web-views.partials._way-to-pay', ['id' => 'cash_on_delivery', 'title' => translate('cash_on_Delivery'), 'text' => translate('you_pay_the_courier_when_the_order_reaches_you'), 'icon' => 'cash', 'says' => translate('place_order'), 'chosen' => $chosenAtFirst === 'cash_on_delivery'])
                                </form>
                                <div class="lk-way__needs bring_change_amount_section">
                                    <a id="bring_change_amount_btn" class="lk-way__more" data-toggle="collapse" href="#bring_change_amount" role="button" aria-expanded="false" aria-controls="bring_change_amount">{{ translate('do_you_need_change') }}</a>
                                    <div class="collapse" id="bring_change_amount" data-more="{{ translate('do_you_need_change') }}" data-less="{{ translate('See_Less') }}">
                                        <x-lk.field :label="translate('Change_Amount') . ' (' . getCurrencySymbol(type: 'web') . ')'" for="bring_change_amount_input" :hint="translate('Insert_amount_if_you_need_deliveryman_to_bring')">
                                            <input type="text" inputmode="numeric" class="only-integer-input-field" id="bring_change_amount_input" autocomplete="off">
                                        </x-lk.field>
                                    </div>
                                </div>
                            </div>
                        @endif
                        @endif

                        @if ($place === 'wallet')
                        @if (auth('customer')->check() && $wallet_status == 1)
                            @php($customer_balance = app(\App\Services\Wallet\MarketBalanceReader::class)->wallet(customer: auth('customer')->user()))
                            @php($totalAmount = $amount)
                            @php($remain_balance = $customer_balance - $totalAmount)
                            {{-- >= 0: a balance exactly equal to the total is payable, and the server accepts it. --}}
                            <div class="lk-way {{ $remain_balance >= 0 ? '' : 'is-shut' }}">
                                <form action="{{ route('checkout-complete-wallet') }}" method="post" class="needs-validation" id="wallet_form">
                                    @csrf
                                    @include('web-views.partials._accepted-documents')
                                    @include('web-views.partials._what-was-seen')
                                    <input type="hidden" name="{{ \App\Services\Checkout\OneOrderPerCheckoutSubmit::FIELD }}" value="{{ $checkoutKey }}">
                                    @include('web-views.partials._way-to-pay', [
                                        'id' => 'wallet', 'title' => translate('pay_via_Wallet'), 'icon' => 'wallet', 'says' => $pays, 'terms' => false, 'shut' => $remain_balance < 0, 'chosen' => $chosenAtFirst === 'wallet' && $remain_balance >= 0,
                                        'text' => translate('your_current_balance') . ': ' . webCurrencyConverter(amount: $customer_balance ?? 0),
                                    ])
                                </form>
                                @if ($remain_balance < 0)
                                    <p class="lk-way__short">{{ translate('your_balance_is_less_than_this_order_comes_to') }}</p>
                                @else
                                    <dl class="lk-way__needs lk-way__sums">
                                        <div><dt>{{ translate('order_amount') }}</dt><dd>{{ webCurrencyConverter(amount: $totalAmount ?? 0) }}</dd></div>
                                        <div><dt>{{ translate('remaining_balance') }}</dt><dd>{{ webCurrencyConverter(amount: $remain_balance ?? 0) }}</dd></div>
                                    </dl>
                                @endif
                            </div>
                        @endif
                        @endif

                        @if ($digital_payment['status'] == 1)
                            @php($payment_gateways_list = match (true) { $place === 'online' => $everyGateway, $place === ($wallets[0] ?? null) => $everyGateway->whereIn('key_name', $wallets), in_array($place, $wallets, true) => collect(), default => $everyGateway->where('key_name', $place) })
                            @if ($place === ($wallets[0] ?? null))
                                <details class="lk-wallets" @if (in_array($chosenAtFirst, $wallets, true)) open @endif>
                                    <summary><span class="lk-way__sign" aria-hidden="true"><x-lk.icon name="wallet" /></span><span class="lk-way__said"><b>{{ translate('all_wallets') }}</b><span>{{ translate('choose_your_wallet') }}</span></span>
                                        <span class="lk-wallets__signs" aria-hidden="true">@foreach ($payment_gateways_list->take(3) as $wallet)@if ($logo = json_decode((string) $wallet->additional_data)?->logo_url ?? null)<img src="{{ $logo }}" alt="" width="28" height="28" loading="lazy">@endif @endforeach</span><x-lk.icon name="chevron-down" /></summary>
                                    <div class="lk-wallets__all">
                            @endif
                            @foreach ($payment_gateways_list as $payment_gateway)
                                @php($additionalData = $payment_gateway['additional_data'] != null ? json_decode($payment_gateway['additional_data']) : null)
                                @php($ownImage = ($additionalData?->gateway_image ?? null) && file_exists(base_path('storage/app/public/payment_modules/gateway_image/' . $additionalData->gateway_image)) ? dynamicStorage(path: 'storage/app/public/payment_modules/gateway_image/' . $additionalData->gateway_image) : null)
                                @php($shippedImage = 'public/assets/back-end/img/modal/payment-methods/' . $payment_gateway->key_name . '.png')
                                <div class="lk-way">
                                    <form method="post" class="digital_payment" id="{{ $payment_gateway->key_name }}_form" action="{{ route('customer.web-payment-request') }}">
                                        @csrf
                                        @include('web-views.partials._accepted-documents')
                                    @include('web-views.partials._what-was-seen')
                                        <input type="hidden" name="user_id" value="{{ auth('customer')->check() ? auth('customer')->user()->id : session('guest_id') }}">
                                        <input type="hidden" name="customer_id" value="{{ auth('customer')->check() ? auth('customer')->user()->id : session('guest_id') }}">
                                        <input type="hidden" name="payment_method" value="{{ $payment_gateway->key_name }}">
                                        <input type="hidden" name="payment_platform" value="web">
                                        @if ($payment_gateway->mode == 'live' && isset($payment_gateway->live_values['callback_url']))
                                            <input type="hidden" name="callback" value="{{ $payment_gateway->live_values['callback_url'] }}">
                                        @elseif ($payment_gateway->mode == 'test' && isset($payment_gateway->test_values['callback_url']))
                                            <input type="hidden" name="callback" value="{{ $payment_gateway->test_values['callback_url'] }}">
                                        @else
                                            <input type="hidden" name="callback" value="">
                                        @endif
                                        <input type="hidden" name="external_redirect_link" value="{{ route('web-payment-success') }}">
                                        @include('web-views.partials._way-to-pay', [
                                            'id' => $payment_gateway->key_name, 'isOnline' => true, 'icon' => 'card', 'says' => $pays, 'text' => $waysHere?->meaningOf($payment_gateway->key_name) ?? $comesBack,
                                            'title' => ($additionalData?->gateway_title ?? null) ?: translateIfKnown(str_replace('_', ' ', $payment_gateway->key_name)),
                                            'image' => $ownImage ?? (is_file(base_path($shippedImage)) ? dynamicAsset(path: $shippedImage) : ($additionalData?->logo_url ?? null)),
                                            'chosen' => ($chosenAtFirst ?? null) === $payment_gateway->key_name,
                                        ])
                                        @if (($waysHere ?? null)?->named($payment_gateway->key_name)?->mayHavePlans)
                                            <div class="lk-way__needs" data-lk-plans="{{ route('checkout-payment.plans') }}" role="group" aria-live="polite" aria-label="{{ translate('we_ask_the_company_for_its_plans') }}" hidden><x-lk.bones of="row" count="2" /></div>
                                        @endif
                                    </form>
                                </div>
                            @endforeach
                            @if ($place === ($wallets[0] ?? null))</div></details>@endif
                        @endif

                        @if ($place === 'offline_payment')
                        @if (isset($offline_payment) && $offline_payment['status'] && count($offline_payment_methods) > 0)
                            <div class="lk-way">
                                @include('web-views.partials._way-to-pay', ['id' => 'pay_offline', 'isOnline' => true, 'title' => translate('pay_offline'), 'text' => translate('you_send_the_money_yourself_and_write_its_details_here'), 'icon' => 'bank', 'says' => translate('place_order'), 'terms' => false, 'chosen' => $chosenAtFirst === 'offline_payment'])
                                <form action="{{ route('offline-payment-checkout-complete') }}" method="post" class="lk-way__needs needs-validation pay_offline_card" id="pay_offline_form">
                                    @csrf
                                    @include('web-views.partials._accepted-documents')
                                    @include('web-views.partials._what-was-seen')
                                    <input type="hidden" id="pay_offline_method" name="payment_by">
                                    <input type="hidden" name="{{ \App\Services\Checkout\OneOrderPerCheckoutSubmit::FIELD }}" value="{{ $checkoutKey }}">
                                    <div class="lk-way__kinds" role="group" aria-label="{{ translate('select_Payment_Method') }}">
                                        @foreach ($offline_payment_methods as $method)
                                            <button type="button" class="lk-chip offline_payment_button" id="{{ $method->id }}" aria-pressed="false">{{ $method->method_name }}</button>
                                        @endforeach
                                    </div>
                                    <div id="payment_method_field" aria-live="polite"></div>
                                </form>
                            </div>
                        @endif
                        @endif
                        @endforeach
                    </div>
                @endif

                @include('web-views.partials._chosen-so-far', ['withAddress' => true])
            </div>
            @include('web-views.partials._order-summary')
        </div>
    </div>

    <span id="route-action-checkout-function" data-route="checkout-payment"></span>
@endsection

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/payment.js') }}"></script>
@endpush
