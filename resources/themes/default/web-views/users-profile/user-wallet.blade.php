@extends('layouts.front-end.app')

@section('title', translate('my_wallet'))

@section('content')
    @php
        $sources = [
            'order_place' => translate('Order_Transactions'),
            'order_refund' => translate('Order_Refund'),
            'loyalty_point' => translate('Converted_from_Loyalty_Point'),
            'add_fund' => translate('Added_via_Payment_Method'),
            'add_fund_by_admin' => translate('add_fund_by_admin'),
            'earned_by_referral' => translate('earned_by_referral'),
            'due_payment_for_order' => translate('due_payment_for_order'),
            'return_order_amount_by_admin' => translate('Return_order_amount_by_admin'),
        ];
        $icons = ['order_place' => 'cart', 'due_payment_for_order' => 'cart', 'order_refund' => 'undo', 'return_order_amount_by_admin' => 'undo', 'loyalty_point' => 'sparkles', 'add_fund' => 'card', 'add_fund_by_admin' => 'gift'];
        $rows = [];
        foreach ($walletTransactionList as $item) {
            $in = $item['debit'] == 0;
            $kind = $item['transaction_type'];
            $row = [
                'at' => $item['created_at'],
                'in' => $in,
                'icon' => $item['reference'] == 'earned_by_referral' ? 'users' : ($icons[$kind] ?? 'wallet'),
                'about' => is_numeric($item['reference']) && isset($icons[$kind]) && in_array($icons[$kind], ['cart', 'undo']) ? translate('order_number') . ': ' . $item['reference'] : null,
            ];
            if ($item['admin_bonus'] > 0) {
                $rows[] = ['says' => translate('admin_bonus'), 'amount' => webCurrencyConverter(amount: $item['admin_bonus']), 'icon' => 'gift', 'about' => null] + $row;
            }
            $rows[] = $row + [
                'says' => match (true) {
                    $kind == 'add_fund_by_admin' && $item['reference'] == 'earned_by_referral' => translate('earned_by_referral'),
                    $kind == 'order_place' => translate($in ? 'order_place' : 'an_order_paid_from_the_wallet'),
                    $kind == 'loyalty_point' => translate('converted_from_loyalty_point'),
                    $kind == 'add_fund' => translate('added_via_payment_method'),
                    default => str_replace('_', ' ', translate($kind)),
                },
                'amount' => webCurrencyConverter(amount: $in ? $item['credit'] : $item['debit']),
            ];
        }
    @endphp
    <x-lk.room :title="translate('my_wallet')">
        <div class="lk-pocket">
            <div class="lk-pocket__card">
                <span>{{ translate('your_balance') }}</span>
                <x-lk.price :now="webCurrencyConverter(amount: $totalWalletBalance ?? 0)" />
            </div>
            <div class="lk-pocket__front" data-lk-scheme="dark">
                <p>{{ translate('it_pays_for_your_next_orders_at_the_till') }}</p>
                @if ($addFundsToWalletStatus)
                    <x-lk.button kind="main" icon="plus" data-lk-open="addFundToWallet">{{ translate('add_Fund') }}</x-lk.button>
                @endif
            </div>
        </div>

        @if ($addFundsToWalletStatus && count($addFundBonusList) > 0)
            <section class="lk-bonuses" aria-label="{{ translate('bonus') }}">
                @foreach ($addFundBonusList as $bonus)
                    <x-lk.ticket quiet>
                        <strong><bdi>{{ $bonus->title }}</bdi></strong>
                        <p>{{ strtr(translate('add_this_much_or_more_and_this_comes_on_top'), [
                            ':amount' => webCurrencyConverter(amount: $bonus->min_add_money_amount),
                            ':bonus' => $bonus->bonus_type == 'percentage' ? percentInFigures(figure: (float) $bonus->bonus_amount) : webCurrencyConverter(amount: $bonus->bonus_amount),
                        ]) }}@if ($bonus->bonus_type == 'percentage' && $bonus->max_bonus_amount > 0) {{ translate('at_most') }} {{ webCurrencyConverter(amount: $bonus->max_bonus_amount) }}@endif</p>
                        @if ($bonus->description)<p><bdi>{{ $bonus->description }}</bdi></p>@endif
                        <small>{{ translate('valid_until') }} <bdi>{{ dateForItsReaders(date: $bonus->end_date_time, format: 'd F Y') }}</bdi></small>
                        <x-slot:stub><b dir="ltr">+{{ $bonus->bonus_type == 'percentage' ? percentInFigures(figure: (float) $bonus->bonus_amount) : webCurrencyConverter(amount: $bonus->bonus_amount) }}</b></x-slot:stub>
                    </x-lk.ticket>
                @endforeach
            </section>
        @endif

        @include('web-views.partials._account-ledger', [
            'title' => translate('movements_of_the_wallet'), 'rows' => $rows, 'pages' => $walletTransactionList, 'address' => route('wallet'), 'sources' => $sources,
            'chosen' => $transactionTypes, 'range' => $transactionRange, 'emptyScene' => 'card', 'emptyText' => translate('what_you_add_pay_and_get_back_stands_here_day_by_day'),
        ])
    </x-lk.room>

    @if ($addFundsToWalletStatus)
        <x-lk.area name="forms" script />
        <x-lk.window id="addFundToWallet" :title="translate('add_Fund_to_Wallet')" wide="520">
            @if (count($paymentGatewayList) > 0)
                <form action="{{ route('customer.add-fund-request') }}" method="post" id="add-fund-form" class="lk-fund" data-lk-waits data-lk-asks="{{ translate('this_number_is_not_complete_look_at_it_again') }}">
                    @csrf
                    <input type="hidden" value="web" name="payment_platform">
                    <input type="hidden" value="{{ url()->current() }}" name="external_redirect_link">
                    <x-lk.field :label="translate('how_much_do_you_want_to_add')" for="add-fund-amount-input" class="lk-fund__much">
                        <input type="number" class="form-control only-number-input-with-decimal-point" id="add-fund-amount-input" name="amount" required step="any" min="0" inputmode="decimal" placeholder="100" dir="ltr">
                        <span class="lk-fund__money" aria-hidden="true">{{ getCurrencySymbol(type: 'web') }}</span>
                    </x-lk.field>
                    <fieldset id="add-fund-list-area">
                        <legend>{{ translate('pay_with') }}</legend>
                        @foreach ($paymentGatewayList as $gateway)
                            @php
                                $said = !empty($gateway->additional_data) ? json_decode($gateway->additional_data) : null;
                                $picture = $said->gateway_image ?? '';
                            @endphp
                            <x-lk.choice :title="$said->gateway_title ?? ucwords(translateIfKnown(str_replace('_', ' ', $gateway->key_name)))">
                                <x-slot:input><input type="radio" name="payment_method" value="{{ $gateway->key_name }}" required @checked(count($paymentGatewayList) === 1)></x-slot:input>
                                @if ($picture)<x-slot:end><img class="lk-fund__sign" height="26" alt="" src="{{ getValidImage(path: 'storage/app/public/payment_modules/gateway_image/' . $picture, type: 'banner') }}"></x-slot:end> @endif
                            </x-lk.choice>
                        @endforeach
                    </fieldset>
                    @include('web-views.partials._email-of-the-customer')
                </form>
                <x-slot:foot><x-lk.button kind="main" type="submit" wide form="add-fund-form" id="add_fund_to_wallet_form_btn">{{ translate('continue_to_the_payment') }}</x-lk.button></x-slot:foot>
            @else
                <x-lk.empty scene="card" :level="3" :title="translate('no_Payment_Methods_Gateway_found')" :text="translate('no_way_to_pay_is_open_at_the_moment_come_back_later')" />
            @endif
        </x-lk.window>
    @endif
@endsection
