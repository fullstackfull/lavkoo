@extends('layouts.admin.app')

@section('title', translate('customer_wallet_bonus_edit'))

@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')

@section('content')
    @php($typed = fn (mixed $amount): float|int => $markets->inMoneyOf(market: $markets->of(row: $data), callback: fn (): float|int => usdToDefaultCurrency(amount: $amount)) ?? 0)
    <x-k.area name="customers" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('wallet_bonus_edit')" :back="route('admin.customer.wallet.bonus-setup')" :backLabel="translate('wallet_bonus_setup')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="info" data-bs-toggle="modal" data-bs-target="#howItWorksModal">{{ translate('how_it_works') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <form action="{{ route('admin.customer.wallet.bonus-setup-update') }}" id="add-wallet-bonus-setup" method="post" class="k-rule-form k-rule-form--whole" novalidate="novalidate">
            @csrf
            <input type="hidden" name="id" value="{{ $data->id }}">
            @include('admin-views.customer.wallet.partials._rule-of-a-bonus', ['bonus' => $data, 'currency' => $markets->currencySymbolOf(market: $markets->of(row: $data)), 'typed' => $typed, 'market' => ['row' => $data]])
            <x-k.save>
                <x-k.button type="reset" variant="secondary">{{ translate('reset') }}</x-k.button>
                <x-k.button variant="primary" class="form-submit" data-form-id="add-wallet-bonus-setup">{{ translate('save_Changes') }}</x-k.button>
            </x-k.save>
        </form>
    </div>
    @include('admin-views.customer.wallet.partials._how-a-bonus-works')
@endsection
