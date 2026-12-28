@extends('layouts.vendor.app')
@section('title', translate('order_report'))

@php($money = \App\Services\Reports\MoneyOnThePage::of(blocks: $order_amount_blocks))

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('order_report')" :subtitle="\App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed([translate('what_your_orders_brought_in'), $period->inWords()])" />

        <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
            @include('admin-views.report.partials._money')
        </form>

        <div class="k-cashbox-place">
            @include('vendor-views.report.partials._till')
            @include('vendor-views.report.partials._where-they-went')
        </div>

        <section class="k-over-time is-alone">
            <header class="k-pane__head"><h2 class="k-title">{{ translate('order_Statistics') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
            @include('admin-views.report.partials._sky', ['called' => translate('settled_Amount'), 'nothing' => translate('nothing_was_sold_in_this_period')])
        </section>

        @include('vendor-views.report.partials._orders-of-the-shop')
    </div>
@endsection
