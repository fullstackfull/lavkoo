@extends('layouts.admin.app')
@section('title', translate('Admin_Earning'))

@php
    use App\Services\Dashboard\DashboardPeriod;
    use App\Services\Reports\MoneyOnThePage;
    use App\Services\Reports\ReportWindow;

    $money = MoneyOnThePage::of(blocks: $earning_statistics_blocks);
    $period = new DashboardPeriod(type: $date_type, window: ReportWindow::make(type: $date_type, from: $from, to: $to));
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('how_much_did_the_platform_earn')" :subtitle="$period->inWords()">
            <x-slot:actions>@include('admin-views.report.earning-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            @include('admin-views.report.partials._money')
        </form>

        @include('admin-views.report.partials._earned-stage')

        <div class="k-report-below">
            @include('admin-views.report.partials._earned-by-place')
            @include('admin-views.report.partials._how-it-was-paid')
        </div>

        @include('admin-views.report.partials._earned-lines')
    </div>
@endsection
