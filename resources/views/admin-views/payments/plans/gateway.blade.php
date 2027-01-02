{{-- What one gateway shows under a price in one market. Paying with it has a switch of its own on the page of the gateway and is not touched here. --}}
@extends('layouts.admin.app')

@section('title', sideBySide([$name, translate('pay_plan_plan_under_the_price')]))

@section('content')
    <x-k.area name="payments" script />
    <x-k.area name="pay-plans" />
    <div class="content container-fluid">
        <header class="k-pay-head">
            <a class="k-round" href="{{ route('admin.payments.plans.index', ['market' => $market->key]) }}" aria-label="{{ translate('pay_plan_plans_under_the_price') }}"><x-k.icon name="chevron-start" :directional="true" /></a>
            @include('admin-views.payments.plans._mark')
            <div>
                <h1 class="k-page-head__title">{{ translate('pay_plan_plan_under_the_price') }}</h1>
                <x-k.badge :tone="$isPaying ? 'success' : 'neutral'">{{ translate($isPaying ? 'pay_plan_takes_payments_here' : 'pay_plan_takes_no_payments_here_so_nothing_is_shown') }}</x-k.badge>
            </div>
        </header>
        @include('admin-views.payments.plans._head', ['here' => static fn (string $key): string => route('admin.payments.gateways.plans.show', ['gateway' => $gateway->key, 'market' => $key])])

        @if ($demand)
            <p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ translate('pay_plan_the_contract_of_this_company_demands_its_widget') }} {{ \App\Services\Payments\Panel\WordsOfPaying::named($demand->words) }} <a href="{{ $demand->source }}" target="_blank" rel="noopener noreferrer">{{ translate('pay_plan_where_it_is_written') }}</a> ({{ dateForItsReaders($demand->readOn, 'j M Y') }})</span></p>
        @endif
        @if ($isPaying && !$isDecided && $mayWrite)
            <form action="{{ route('admin.payments.gateways.plans.propose', ['gateway' => $gateway->key]) }}" method="post" class="k-pane k-publish">
                @csrf
                <input type="hidden" name="market" value="{{ $market->key }}">
                <div>
                    <h2 class="k-title">{{ translate('pay_plan_show_its_plan_under_the_price_of_a_product') }}</h2>
                    <p class="k-pay-quiet">{{ translate('pay_plan_this_company_takes_payments_and_nobody_decided_hiding_it_leaves_paying_as_it_is') }}</p>
                </div>
                <x-k.button type="submit" name="show" value="1" variant="primary">{{ translate('pay_plan_show_it') }}</x-k.button>
                <x-k.button type="submit" name="show" value="0" variant="ghost">{{ translate('pay_plan_leave_it_hidden') }}</x-k.button>
            </form>
        @endif

        @include('admin-views.payments.plans._settings')
        @include('admin-views.payments.plans._papers')
        @include('admin-views.payments.plans._logo')
    </div>
@endsection
