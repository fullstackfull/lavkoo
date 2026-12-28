@extends('layouts.vendor.app')
@section('title', translate('my_analytics'))

@php
    $days = $window->fromDate() === $window->toDate()
        ? dateForItsReaders($window->fromDate(), 'l j F Y')
        : dateForItsReaders($window->fromDate(), 'j F Y') . ' – ' . dateForItsReaders($window->toDate(), 'j F Y');
@endphp

@section('content')
    <x-k.area name="reports" script />
    <x-k.area name="shop-books" />
    <div class="content container-fluid k-report-page">
        <x-k.page-header :title="translate('my_analytics')" :subtitle="translate('how_customers_find_and_buy_your_products')" />

        @include('vendor-views.analytics.partials._days')

        @if ($data['state'] !== 'ok')
            <section class="k-pane k-visits-none">
                <x-k.empty :scene="$data['state'] === 'no_traffic' ? 'shelf' : 'hourglass'" :title="translate($data['state'] === 'no_traffic' ? 'nobody_came_to_your_products_in_these_days' : 'visits_are_not_being_counted_yet')"
                    :text="translate($data['state'] === 'no_traffic' ? 'choose_a_longer_period_to_see_more' : 'as_soon_as_the_platform_counts_them_they_stand_here')" />
            </section>
        @else
            @include('vendor-views.analytics.partials._gates')
            @include('vendor-views.analytics.partials._goods')
        @endif
    </div>
@endsection
