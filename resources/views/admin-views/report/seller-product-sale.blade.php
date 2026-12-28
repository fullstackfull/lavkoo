@extends('layouts.admin.app')
@section('title', translate('vendor_product_sale_Report'))

@php
    use App\Services\Reports\MoneyOnThePage;

    $money = MoneyOnThePage::of(blocks: $earningBlocks);
    $order_count = ['total_order' => $canceled_order + $ongoing_order + $delivered_order, 'delivered_order' => $delivered_order, 'ongoing_order' => $ongoing_order, 'canceled_order' => $canceled_order];
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('which_vendors_sold_the_most')" :subtitle="$period->inWords()">
            <x-slot:actions>@include('admin-views.report.partials._money')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._who', ['named' => 'shop', 'ownShop' => false])
            @include('admin-views.report.partials._period')
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.report.partials._street-stage')

        <div class="k-report-below">
            <section class="k-over-time">
                <header class="k-pane__head"><h2 class="k-title">{{ translate('order_statistics') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
                @include('admin-views.report.partials._sky', ['called' => translate('total_order_amount'), 'nothing' => translate('nothing_was_sold_in_this_period')])
            </section>
            @include('admin-views.report.partials._where-orders-stand')
        </div>

        @include('admin-views.report.partials._vendor-sales')
    </div>
@endsection
