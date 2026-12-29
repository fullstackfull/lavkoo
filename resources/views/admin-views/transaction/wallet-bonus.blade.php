@extends('layouts.admin.app')
@section('title', translate('wallet_bonus'))

@php
    $customerChoices = collect(['all' => translate('All_Customers')])->union($customers->mapWithKeys(static fn ($customer): array => [$customer->id => $customer->f_name . ' ' . $customer->l_name]));
    $wayChoices = collect(['all' => translate('all_payment_methods')])->union($paymentMethods->mapWithKeys(static fn (string $method): array => [$method => \App\Services\Payments\NameOfAGateway::shown(key: $method)]));
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('how_much_was_given_into_the_wallets')" :subtitle="$period->inWords()">
            <x-slot:actions>
                @include('admin-views.report.transaction-report-inline-menu')
                <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#howItWorksModal"><x-k.icon name="info" :size="15" /> {{ translate('how_it_works') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        <form action="{{ route('admin.transaction.wallet-bonus') }}" id="form-data" method="GET" class="k-report-ask">
            @if ($filters['search'])
                <input type="hidden" name="search" value="{{ $filters['search'] }}">
            @endif
            @include('admin-views.report.partials._period', ['date_type' => $filters['period'], 'from' => $filters['from']?->format('Y-m-d'), 'to' => $filters['to']?->format('Y-m-d')])
            @if ($countries !== [])
                <label class="k-who" data-k-who>
                    <select class="custom-select" name="country" aria-label="{{ translate('storefront') }}">
                        @include('admin-views.report.partials._options', ['options' => ['all' => translate('all_stores'), ...$countries], 'chosen' => $filters['country'] ?? 'all'])
                    </select>
                </label>
            @endif
            <label class="k-who" data-k-who>
                <select class="custom-select" name="customer_id" aria-label="{{ translate('customer') }}">
                    @include('admin-views.report.partials._options', ['options' => $customerChoices, 'chosen' => $filters['customer'] ?? 'all'])
                </select>
            </label>
            <label class="k-who" data-k-who>
                <select class="custom-select" name="payment_method" aria-label="{{ translate('payment_method') }}">
                    @include('admin-views.report.partials._options', ['options' => $wayChoices, 'chosen' => $filters['payment_method'] ?? 'all'])
                </select>
            </label>
            <a href="{{ route('admin.transaction.wallet-bonus') }}" class="k-btn k-btn--ghost k-report-ask__back" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.transaction.partials._gifts-stage')

        @include('admin-views.transaction.partials._gift-lines')
    </div>

    <x-k.dialog id="howItWorksModal" size="narrow" scene="gift" :title="translate('how_it_works')" :lead="translate('Wallet_bonus_is_only_applicable_when_a_customer_add_fund_to_wallet_via_outside_payment_gateway_!')">
        <div class="modal-body"><p>{{ translate('Customer_will_get_extra_amount_to_his_/_her_wallet_additionally_with_the_amount_he_/_she_added_from_other_payment_gateways._The_bonus_amount_will_be_deduct_from_admin_wallet_&_will_consider_as_admin_expense') }}</p></div>
    </x-k.dialog>
@endsection
