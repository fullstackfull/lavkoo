@extends('layouts.vendor.app')
@section('title', translate('VAT_Report'))

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="delivery" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page">
        <x-k.page-header :title="translate('VAT_Report')" :subtitle="\App\Http\Controllers\Admin\OperationalCosts\CostLabels::listed([translate('how_much_of_what_you_sold_is_tax'), dateForItsReaders($startDate, 'j F Y') . ' – ' . dateForItsReaders($endDate, 'j F Y')])" />

        <form action="{{ route('vendor.report.get-vat-report') }}" method="get" class="k-report-ask k-tax-of-shop__ask">
            @include('taxmodule::6valley.report.partials._days')
            <x-k.button type="submit" variant="primary">{{ translate('Filter') }}</x-k.button>
            <a class="k-btn k-btn--ghost k-report-ask__back" href="{{ route('vendor.report.get-vat-report') }}" @if (!request()->hasAny(['dates', 'search'])) hidden @endif>{{ translate('reset') }}</a>
        </form>

        @include('taxmodule::6valley.vendor.partials._out-of-a-hundred')
        @include('taxmodule::6valley.vendor.partials._taxed-orders')
    </div>

    @foreach ($orderTransactions as $orderTransaction)
        @include('taxmodule::6valley.vendor.partials._slip')
    @endforeach
@endsection
