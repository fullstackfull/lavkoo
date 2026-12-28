@extends('layouts.admin.app')
@section('title', translate('order_Report'))

@php
    use App\Services\Reports\MoneyOnThePage;

    $money = MoneyOnThePage::of(blocks: $order_amount_blocks);
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('how_much_did_the_orders_come_to')" :subtitle="$period->inWords()">
            <x-slot:actions>@include('admin-views.report.partials._money')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._who')
            @include('admin-views.report.partials._period')
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.report.partials._orders-stage')

        <div class="k-report-below">
            @include('admin-views.report.partials._where-orders-stand')
            @include('admin-views.report.partials._how-it-was-paid', ['paidWords' => 'payments_completed'])
        </div>

        @include('admin-views.report.partials._order-lines')
    </div>
@endsection
