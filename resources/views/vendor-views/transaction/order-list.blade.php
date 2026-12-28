@extends('layouts.vendor.app')
@section('title', translate('order_Transactions'))

@php
    $money = \App\Services\Reports\MoneyOnThePage::of(blocks: [...$kept['blocks'], ...$payment_blocks]);
    $sold = $kept['overTime'];
    $statuses = ['all' => translate('all_status'), 'disburse' => translate('settled_already'), 'hold' => translate('still_to_be_settled')];
@endphp

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('order_Transactions')" :subtitle="\App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed([translate('what_stays_with_you_of_what_your_customers_paid'), $period->inWords()])">
            <x-slot:actions>@include('vendor-views.transaction.transaction-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            <label class="k-who" data-k-who>
                <select class="custom-select" name="customer_id" aria-label="{{ translate('select_customer') }}">
                    <option value="all" @selected($customer_id == 'all')>{{ translate('all_customer') }}</option>
                    @foreach ($customers as $customer)
                        <option value="{{ $customer['id'] }}" @selected($customer_id == $customer['id'])>{{ $customer['f_name'] . ' ' . $customer['l_name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="k-who" data-k-who>
                <select class="custom-select" name="status" aria-label="{{ translate('select_status') }}">
                    @include('admin-views.report.partials._options', ['options' => $statuses, 'chosen' => $status])
                </select>
            </label>
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
            @include('admin-views.report.partials._money')
        </form>

        @include('vendor-views.transaction.partials._what-stays')

        <div class="k-report-below">
            <section class="k-over-time">
                <header class="k-pane__head"><h2 class="k-title">{{ translate('what_stays_with_you') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
                @include('admin-views.report.partials._sky', ['called' => translate('what_stays_with_you'), 'nothing' => translate('nothing_was_settled_in_this_period')])
            </section>
            <div class="k-report-side">
                @include('admin-views.report.partials._how-it-was-paid', ['isWrittenOut' => true])
                @include('vendor-views.transaction.partials._goods-behind-it')
            </div>
        </div>

        @include('vendor-views.transaction.partials._settled')
    </div>
@endsection
