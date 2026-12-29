@extends('layouts.admin.app')
@section('title', translate('what_did_the_platform_take_upon_itself'))

@php
    use App\Services\Reports\MoneyOnThePage;

    $money = MoneyOnThePage::of(blocks: $expenseBlocks);
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('what_did_the_platform_take_upon_itself')" :subtitle="$period->inWords()">
            <x-slot:actions>@include('admin-views.report.transaction-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            @include('admin-views.report.partials._money')
        </form>

        @include('admin-views.transaction.partials._borne-stage')

        <section class="k-over-time is-alone">
            <header class="k-pane__head"><h2 class="k-title">{{ translate('expense_Statistics') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
            @include('admin-views.report.partials._sky', ['called' => translate('total_expense_amount'), 'nothing' => translate('the_platform_bore_nothing_in_this_period')])
        </section>

        @include('admin-views.transaction.partials._expense-lines')
    </div>
@endsection
