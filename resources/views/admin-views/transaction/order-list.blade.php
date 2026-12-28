@extends('layouts.admin.app')
@section('title', translate('order_Transactions'))

@php
    use App\Services\Reports\MoneyOnThePage;

    $money = MoneyOnThePage::of(blocks: $payment_blocks);
    $statuses = ['all' => translate('all_status'), 'disburse' => translate('disburse'), 'hold' => translate('hold')];
    $buyers = collect($customers)->mapWithKeys(static fn ($customer): array => [$customer['id'] => $customer['text']]);
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('what_stands_in_the_book')" :subtitle="$period->inWords()">
            <x-slot:actions>@include('admin-views.report.transaction-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            @include('admin-views.report.partials._who')
            <label class="k-who" data-k-who>
                <select class="custom-select" name="customer_id" aria-label="{{ translate('select_customer') }}" data-choices="{{ 'customers' }}">
                    @include('admin-views.report.partials._options', ['options' => $buyers, 'chosen' => $customer_id])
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

        @include('admin-views.transaction.partials._ledger-stage')

        <div class="k-report-below">
            <section class="k-over-time">
                <header class="k-pane__head"><h2 class="k-title">{{ translate('order_Statistics') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
                @include('admin-views.report.partials._sky', ['called' => translate('total_order_amount'), 'nothing' => translate('no_order_was_paid_in_this_period')])
            </section>
            @include('admin-views.transaction.partials._what-it-covers')
        </div>

        @include('admin-views.transaction.partials._settlement-lines')
    </div>
@endsection
