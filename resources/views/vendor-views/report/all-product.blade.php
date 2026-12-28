@extends('layouts.vendor.app')
@section('title', translate('product_report'))

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('product_report')" :subtitle="\App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed([translate('what_sold_of_the_products_you_added'), $period->inWords()])">
            <x-slot:actions>@include('vendor-views.report.product-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="{{ url()->current() }}" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        <div class="k-sold-head">
            @include('vendor-views.report.partials._sold-in-all')
            @include('vendor-views.report.partials._came-in')
        </div>

        @include('vendor-views.report.partials._race')
    </div>
@endsection
