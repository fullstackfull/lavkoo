@extends('layouts.admin.app')
@section('title', translate('product_Report'))

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('what_sold_the_most')" :subtitle="translate('products_added_in') . ' ' . $period->inWords()">
            <x-slot:actions>@include('admin-views.report.product-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._who', ['named' => 'shop'])
            @include('admin-views.report.partials._period')
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ url()->current() }}" @if (!request()->query()) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('admin-views.report.partials._goods-stage')

        <div class="k-report-below">
            @include('admin-views.report.partials._new-goods')
            @include('admin-views.report.partials._discount-given')
        </div>

        @include('admin-views.report.partials._goods-lines')
    </div>
@endsection
