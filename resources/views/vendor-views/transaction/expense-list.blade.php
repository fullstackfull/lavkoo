@extends('layouts.vendor.app')
@section('title', translate('expense_Transactions'))

@php
    $money = \App\Services\Reports\MoneyOnThePage::of(blocks: $expense_blocks);
    $sold = $spent;
@endphp

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('expense_Transactions')" :subtitle="\App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed([translate('what_your_discounts_cost_you'), $period->inWords()])">
            <x-slot:actions>@include('vendor-views.transaction.transaction-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
            @include('admin-views.report.partials._money')
        </form>

        @include('vendor-views.transaction.partials._strip')

        <section class="k-over-time is-alone">
            <header class="k-pane__head"><h2 class="k-title">{{ translate('expense_Statistics') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
            @include('admin-views.report.partials._sky', ['called' => translate('total_expense_amount'), 'nothing' => translate('your_discounts_cost_you_nothing_in_this_period')])
        </section>

        @include('vendor-views.transaction.partials._stubs')
    </div>
@endsection
