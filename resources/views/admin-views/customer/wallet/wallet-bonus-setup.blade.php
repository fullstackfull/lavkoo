@extends('layouts.admin.app')

@section('title', translate('Customer_Wallet_Bonus_Setup'))

@inject('markets', 'App\Services\Storefront\MarketOfASettingsRow')

@section('content')
    @php
        $currencySymbol = $markets->currencySymbolOf(market: $markets->shownBy(request: request(), table: 'add_fund_bonus_categories'));
        $isAsked = requestString('search') !== '';
    @endphp
    <x-k.area name="customers" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('wallet_bonus_setup')" :subtitle="translate('what_customers_get_on_top_when_they_charge_their_wallet')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="info" data-bs-toggle="modal" data-bs-target="#howItWorksModal">{{ translate('how_it_works') }}</x-k.button>
                <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('new_bonus') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.maker :open="$data->total() === 0 && !$isAsked">
            <form action="{{ route('admin.customer.wallet.bonus-setup') }}" id="add-wallet-bonus-setup" method="post" class="k-pane k-rule-form" novalidate="novalidate">
                @csrf
                @include('admin-views.customer.wallet.partials._rule-of-a-bonus', ['bonus' => null, 'currency' => $currencySymbol, 'typed' => null, 'market' => ['asksForMoney' => true]])
                <x-k.save making>
                    <x-k.button type="reset" variant="secondary">{{ translate('reset') }}</x-k.button>
                    <x-k.button variant="primary" class="form-submit" data-form-id="add-wallet-bonus-setup">{{ translate('add_the_bonus') }}</x-k.button>
                </x-k.save>
            </form>
        </x-k.maker>

        <x-k.data-view :title="translate('the_bonuses')" :count="$data->total()" searchName="search" :searchValue="requestString('search')" :searchPlaceholder="translate('search_by_bonus_title')">
            @if ($data->isEmpty())
                <x-k.empty icon="gift" :scene="$isAsked ? 'search_none' : 'gift'" :title="$isAsked ? translate('no_bonus_has_this_name') : translate('no_bonus_is_set_up_yet')" />
            @else
                @if (!$isAsked && $data->onFirstPage() && !$data->first()->is_active)
                    <p class="k-rules__none">{{ translate('no_bonus_is_given_right_now') }}</p>
                @endif
                <ul class="k-rules">
                    @foreach ($data as $item)
                        @include('admin-views.customer.wallet.partials._a-bonus', ['item' => $item, 'isOver' => now()->greaterThan($item->end_date_time)])
                    @endforeach
                </ul>
            @endif
            <x-slot:pager>{!! $data->links() !!}</x-slot:pager>
        </x-k.data-view>
    </div>
    @include('admin-views.customer.wallet.partials._how-a-bonus-works')
@endsection
