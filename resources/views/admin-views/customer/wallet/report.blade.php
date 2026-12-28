@extends('layouts.admin.app')

@use('App\Services\Customer\DaysOfALedger')
@use('App\Services\Customer\WhatFlowedThroughTheWallets')
@use('App\Services\Wallet\WalletRowMoney')
@use('Illuminate\Support\Carbon')

@section('title', translate('Customer_Wallet'))

@section('content')
    @php
        $transaction_status = requestString('transaction_type') === 'all' ? '' : requestString('transaction_type');
        $person = requestString('customer_id') === 'all' ? '' : requestString('customer_id');
        $kept = array_filter(['date' => $dateRange, 'transaction_type' => $transaction_status, 'customer_id' => $person, 'searchValue' => requestString('searchValue')]);
        $without = fn (string $name): string => route('admin.customer.wallet.report', array_diff_key($kept, [$name => 1]));
        $usual = DaysOfALedger::usual();
        $applied = array_filter([
            'date' => $dateRange && !in_array($dateRange, $usual, true) ? [translate('Date_Range'), $dateRange] : null,
            'transaction_type' => $transaction_status ? [translate('transaction_type'), WhatFlowedThroughTheWallets::nameOf($transaction_status)] : null,
            'customer_id' => $person ? [translate('Customer'), collect($customers)->firstWhere(fn (array $choice): bool => (string) $choice['id'] === $person)['text'] ?? translate('not_found')] : null,
        ]);
    @endphp
    <x-k.area name="customers" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('Customer_Wallet')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download"
                            :href="route('admin.customer.wallet.export', ['transaction_type' => $transaction_status ?: null, 'customer_id' => $person ?: null, 'date' => $dateRange ?: null])">
                    {{ translate('export') }}
                </x-k.button>
                @unless (app(\App\Services\Staff\StaffCountryScope::class)->restricts())
                    @if ($customerStatus == 1)
                        <x-k.button variant="primary" icon="plus" data-bs-toggle="offcanvas" data-bs-target="#add-fund-modal">
                            {{ translate('Add_Fund') }}
                        </x-k.button>
                    @endif
                @endunless
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.customer.partials._days-of-a-ledger', ['address' => 'admin.customer.wallet.report', 'drawer' => 'offcanvasWalletFilter'])

        @if ($flow['moneys'])
            @include('admin-views.customer.partials._coins', ['isWhole' => !$dateRange && !$transaction_status])
        @endif

        <x-k.data-view :title="translate('wallet_transactions')" :count="$transactions->total()"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Name_or_Email_or_Phone')">

            @php($signOfEveryLine = WalletRowMoney::isThePlatformsForEvery(movements: $transactions)
                ? ' (' . getCurrencySymbol(currencyCode: getCurrencyCode()) . ')'
                : '')
            @if (count($transactions))
                <table class="k-table k-table--folds k-book">
                    <thead>
                    <tr>
                        <th class="k-cell--when">{{ translate('time') }}</th>
                        <th class="k-cell--grows">{{ translate('movement') }}</th>
                        <th class="k-cell--who">{{ translate('Customer') }}</th>
                        <th class="k-table__num">{{ translate('came_in') }}{{ $signOfEveryLine }}</th>
                        <th class="k-table__num">{{ translate('went_out') }}{{ $signOfEveryLine }}</th>
                        <th class="k-table__num">{{ translate('balance_after') }}{{ $signOfEveryLine }}</th>
                    </tr>
                    </thead>
                    @foreach ($transactions->groupBy(fn ($transaction) => Carbon::parse($transaction['created_at'])->toDateString()) as $day => $ofTheDay)
                        <tbody>
                        <tr class="k-book__day"><th colspan="6" scope="rowgroup"><time datetime="{{ $day }}">{{ dateForItsReaders($day, 'l j F Y') }}</time></th></tr>
                        @foreach ($ofTheDay as $transaction)
                            <tr data-k-movement="{{ $transaction['transaction_id'] }}">
                                <td class="k-cell--when"><span class="k-num">{{ date(config('timeformat') ?: 'H:i', strtotime($transaction['created_at'])) }}</span></td>
                                <td class="k-cell--grows">
                                    <span class="k-book__what"><i class="k-coin" data-k-from="{{ $transaction['transaction_type'] }}"></i>{{ WhatFlowedThroughTheWallets::nameOf($transaction['transaction_type']) }}</span>
                                    <span class="k-table__under">
                                        @if ($transaction['reference'] && $transaction['reference'] !== $transaction['transaction_type'])<bdi>{{ translateIfKnown(str_replace('_', ' ', $transaction['reference'])) }}</bdi>@endif
                                        <button type="button" class="k-book__id" data-k-copies="{{ $transaction['transaction_id'] }}" data-k-copied="{{ translate('copied') }}"
                                                title="{{ $transaction['transaction_id'] }}" aria-label="{{ translate('copy_the_number_of_the_movement') }}"><bdi>#{{ Str::substr($transaction['transaction_id'], -6) }}</bdi></button>
                                    </span>
                                </td>
                                <td class="k-cell--who">
                                    @if ($transaction['user'])
                                        <a href="{{ route('admin.customer.view', ['user_id' => $transaction['user_id']]) }}"><bdi>{{ Str::limit($transaction?->user->f_name . ' ' . $transaction?->user->l_name, 26) }}</bdi></a>
                                    @else
                                        <span class="k-table__under">{{ translate('not_found') }}</span>
                                    @endif
                                </td>
                                <td class="k-table__num" data-k-name="{{ translate('came_in') }}">
                                    <span @class(['k-num', 'is-in' => $transaction['credit'] > 0, 'is-nothing' => $transaction['credit'] <= 0])>{{ walletMoney(movement: $transaction, amount: $transaction['credit']) }}</span>
                                    @if ($transaction['transaction_type'] == 'add_fund' && $transaction['admin_bonus'] > 0)
                                        <span class="k-table__under"><span class="k-num">+ {{ walletBalanceMoney(movement: $transaction, amount: $transaction['admin_bonus']) }}</span> {{ translate('admin_bonus') }}</span>
                                    @endif
                                </td>
                                <td class="k-table__num" data-k-name="{{ translate('went_out') }}"><span @class(['k-num', 'is-nothing' => $transaction['debit'] <= 0])>{{ walletMoney(movement: $transaction, amount: $transaction['debit']) }}</span></td>
                                <td class="k-table__num" data-k-name="{{ translate('balance_after') }}"><span class="k-num">{{ walletBalanceMoney(movement: $transaction, amount: $transaction['balance']) }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    @endforeach
                </table>
            @else
                <x-k.empty :scene="$kept ? 'search_none' : 'receipt'" :title="$kept ? translate('nothing_moved_that_fits_this') : translate('no_wallet_has_moved_yet')"
                           :text="$kept ? translate('choose_other_days_or_take_a_filter_away') : translate('every_top_up_and_every_order_paid_from_a_wallet_is_written_here')">
                    @if ($kept)
                        <x-slot:action><x-k.button variant="secondary" :href="route('admin.customer.wallet.report')">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($transactions->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $transactions->firstItem() }}–{{ $transactions->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ $transactions->total() }}</span>
                    </span>
                    <div>{!! $transactions->appends(request()->query())->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('admin-views.customer.partials.offcanvas._ledger-filter', ['address' => 'admin.customer.wallet.report', 'drawer' => 'offcanvasWalletFilter',
        'types' => collect(['add_fund_by_admin', 'add_fund', 'order_refund', 'loyalty_point', 'order_place'])->mapWithKeys(fn (string $type): array => [$type => WhatFlowedThroughTheWallets::nameOf($type)])->all()])
    @unless (app(\App\Services\Staff\StaffCountryScope::class)->restricts())
        @includeWhen($customerStatus == 1, 'admin-views.customer.partials.offcanvas._add-fund-offcanvas')
    @endunless
@endsection
