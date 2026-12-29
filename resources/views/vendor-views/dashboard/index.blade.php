@extends('layouts.vendor.app')
@section('title', translate('dashboard'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@php($doors = app(\App\Services\Marketplace\OpenDoors::class))
@section('content')
    <x-k.area name="shop-day" script />
    <div class="content container-fluid k-morning">
        <x-k.page-header :title="translate('welcome').' '.($doors->person()?->staff?->name ?? auth('seller')->user()->f_name.' '.auth('seller')->user()->l_name)" :subtitle="dateForItsReaders(now(), 'l j F')">
            <x-slot:actions>
                @if ($doors->may('products.view'))<x-k.button :href="route('vendor.products.list', ['type' => 'all'])" icon="catalog">{{ translate('products') }}</x-k.button>@endif
            </x-slot:actions>
        </x-k.page-header>

        @if ($doors->may('orders.view'))
            <section class="k-pane k-night k-stage k-packing" aria-labelledby="k-packing-name">
                <header class="k-packing__head">
                    <h2 id="k-packing-name">{{ translate('on_your_packing_table') }}</h2>
                    <label class="visually-hidden" for="statistics_type">{{ translate('period') }}</label>
                    <select class="k-pick" id="statistics_type" name="statistics_type">
                        <option value="overall" {{ session('vendor_statistics_type') == 'overall' ? 'selected' : '' }}>{{ translate('Overall_Statistics') }}</option>
                        <option value="today" {{ session('vendor_statistics_type') == 'today' ? 'selected' : '' }}>{{ translate('orders_of_today') }}</option>
                        <option value="this_week" {{ session('vendor_statistics_type') == 'this_week' ? 'selected' : '' }}>{{ translate('orders_of_this_week') }}</option>
                        <option value="this_month" {{ session('vendor_statistics_type') == 'this_month' ? 'selected' : '' }}>{{ translate('orders_this_month') }}</option>
                        <option value="this_year" {{ session('vendor_statistics_type') == 'this_year' ? 'selected' : '' }}>{{ translate('orders_of_this_year') }}</option>
                    </select>
                </header>
                <div id="order_stats" aria-live="polite">
                    @include('vendor-views.partials._dashboard-order-status', ['orderStatus' => $dashboardData['orderStatus'], 'parcels' => $dashboardData['parcels']])
                </div>
            </section>
        @endif

        @include('vendor-views.partials._operational-kpis')

        @if ($doors->may('finance.view'))
            <div @class(['k-morning__money', 'is-many' => count($account) > 1])>
                <div id="earn-statistics-div">
                    @include('vendor-views.dashboard.partials.earning-statistics')
                </div>
                @include('vendor-views.partials._dashboard-wallet-status', ['dashboardData' => $dashboardData])
            </div>

            @if(!empty($dashboardData['auction_wallet_visible']))
                @include('vendor-views.partials._dashboard-auction-wallet-status', ['dashboardData' => $dashboardData])
            @endif
        @endif

        @if ($doors->may('products.view'))
            @include('vendor-views.partials._top-selling-products', ['topSell' => $dashboardData['topSell']])
        @endif
        <div class="k-morning__loved">
            @if ($doors->may('products.view'))
                @include('vendor-views.partials._top-rated-products', ['topRatedProducts' => $dashboardData['topRatedProducts']])
            @endif
            @if ($doors->may('orders.manage'))
                @include('vendor-views.partials._top-rated-delivery-man', ['topRatedDeliveryMan' => $dashboardData['topRatedDeliveryMan']])
            @endif
        </div>

        @if ($doors->may('payouts.request') && $whyClosed === null && $dashboardData['totalEarning'] > 0)
            <x-k.dialog id="balance-modal" :title="translate('draw_your_balance')">
                <form action="{{ route('vendor.dashboard.withdraw-request') }}" method="post" class="k-draw">
                    @csrf
                    @include("vendor-views.withdraw._withdraw-request-form")
                    <footer class="k-draw__end">
                        <button type="button" class="k-btn k-btn--secondary" data-dismiss="modal">{{ translate('close') }}</button>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('Send_Request') }}</button>
                    </footer>
                </form>
            </x-k.dialog>
        @endif
    </div>
    <span id="order-status-url" data-url="{{ route('vendor.dashboard.order-status', ['type' => ':type']) }}"></span>
@endsection

@push('script_2')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/dashboard.js')}}"></script>
@endpush
