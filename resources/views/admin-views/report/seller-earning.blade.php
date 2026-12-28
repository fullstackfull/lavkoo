@extends('layouts.admin.app')
@section('title', translate('vendor_earning'))

@php
    use App\Services\Dashboard\DashboardPeriod;
    use App\Services\Reports\MoneyOnThePage;
    use App\Services\Reports\ReportWindow;
    use Illuminate\Support\Collection;

    $money = MoneyOnThePage::of(blocks: $total_earning_blocks);
    $period = new DashboardPeriod(type: $date_type, window: ReportWindow::make(type: $date_type, from: $from, to: $to));
    $rowsOf = static fn (mixed $block): Collection => collect($seller_earn_table)
        ->filter(static fn (array $row): bool => !$money->isMany() || MoneyOnThePage::keyOf(countedIn: $row) === MoneyOnThePage::keyOf(countedIn: $block));
@endphp

@section('content')
    <x-k.area name="reports" script />
    <div class="content container-fluid k-report-page" data-k-report>
        <x-k.page-header :title="translate('how_much_did_the_vendors_earn')" :subtitle="$period->inWords()">
            <x-slot:actions>@include('admin-views.report.earning-report-inline-menu')</x-slot:actions>
        </x-k.page-header>

        <form action="" id="form-data" method="GET" class="k-report-ask">
            @include('admin-views.report.partials._period')
            @include('admin-views.report.partials._money')
        </form>

        @include('admin-views.report.partials._river-stage')

        <div class="k-report-below{{ count($seller_earn_table) ? '' : ' is-quiet' }}">
            @includeWhen(count($seller_earn_table) > 0, 'admin-views.report.partials._vendors-who-lead')
            <div class="k-report-side">
                @include('admin-views.report.partials._wallets-of-vendors')
                @include('admin-views.report.partials._goods-of-vendors')
            </div>
        </div>

        @includeWhen(count($seller_earn_table) > 0, 'admin-views.report.partials._vendor-lines')
    </div>
@endsection
