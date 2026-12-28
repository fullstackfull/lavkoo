@extends('layouts.admin.app')

@section('title', translate('currencies'))

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('currencies')">
            <x-slot:actions><x-k.button variant="primary" icon="plus" data-k-make>{{ translate('Add_New_Currency') }}</x-k.button></x-slot:actions>
        </x-k.page-header>

        @include('admin-views.system-setup.system-settings-inline-menu')

        <x-k.maker>@include('admin-views.system-setup.currency.partials._new')</x-k.maker>

        <section class="k-tray" aria-labelledby="k-tray-name">
            <header class="k-tray__head">
                <h2 id="k-tray-name">{{ translate('Currency_list') }}: <span class="k-num">{{ $currencies->total() }}</span></h2>
                <form action="" method="GET" class="k-search" role="search">
                    <x-k.icon name="search" :size="15" />
                    <input id="datatableSearch_" type="search" name="searchValue" class="k-input" placeholder="{{ translate('look_for_a_currency') }}" value="{{ request()->searchValue }}" aria-label="{{ translate('look_for_a_currency') }}">
                </form>
            </header>
            @if(count($currencies) == 0)
                <x-k.empty scene="search_none" :title="translate('no_currency_found')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.system-setup.currency.view') }}">{{ translate('all_currencies') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <ul class="k-tray__coins">
                    @foreach($currencies as $key =>$currency)
                        @include('admin-views.system-setup.currency.partials._coin')
                    @endforeach
                </ul>
                {{ $currencies->links() }}
            @endif
        </section>

        <form action="{{ route('admin.system-setup.currency.currency-model') }}" method="post" class="k-pane k-sheet k-reckons">
            @csrf
            <x-k.part :title="translate('how_the_shop_reckons')">
                <div class="k-choices" role="radiogroup" aria-label="{{ translate('currency_model') }}">
                    <div class="k-choice k-reckons__one">
                        <input class="form-check-input" type="radio" name="currency_model" id="currency-model-single" value="single_currency" {{ ($currencyModel['value'] ?? '') === 'single_currency' ? 'checked' : '' }}>
                        <label for="currency-model-single">{{ translate('single_currency') }}</label>
                        <p>{{ translate('every_price_is_one_and_the_same_everywhere_no_rate_is_used') }}</p>
                        <span class="k-reckons__coins" aria-hidden="true"><i></i></span>
                    </div>
                    <div class="k-choice k-reckons__one">
                        <input class="form-check-input" type="radio" name="currency_model" id="currency-model-multi" value="multi_currency" {{ ($currencyModel['value'] ?? '') === 'multi_currency' ? 'checked' : '' }}>
                        <label for="currency-model-multi">{{ translate('multi_currency') }}</label>
                        <p>{{ translate('customers_choose_a_currency_and_prices_follow_its_rate') }}</p>
                        <span class="k-reckons__coins" aria-hidden="true"><i></i><i></i><i></i></span>
                    </div>
                </div>
            </x-k.part>
            <x-k.save>
                <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
            </x-k.save>
        </form>

        @include("admin-views.system-setup.currency._currency-offcanvas")
        @include('admin-views.system-setup.currency.partials._questions')
    </div>

    <span id="get-currency-warning-message"
          data-title="{{ translate('Warning') }}!"
          data-message="{{ translate('This_currency_currently_set_as_the_system_default_currency.').' '. translate('To_delete_this_currency,_please_assign_another_currency_as_a_default_first.') }}"></span>

    <span id="get-delete-currency-message" data-success="{{ translate('currency_removed_successfully').'!' }}"
          data-warning="{{ translate('this_Currency_cannot_be_removed_due_to_payment_gateway_dependency').'!' }}"></span>

    @include("layouts.admin.partials.offcanvas._currency-setup")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/system-setup/system-setup.js') }}"></script>
@endpush
