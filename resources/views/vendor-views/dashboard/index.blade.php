@extends('layouts.vendor.app')
@section('title', translate('dashboard'))
@push('css_or_js')
    <meta name="csrf-token" content="{{ csrf_token() }}">
@endpush

@section('content')
    <div class="content container-fluid k-overview">
        <x-k.page-header :title="translate('welcome').' '.auth('seller')->user()->f_name.' '.auth('seller')->user()->l_name"
                         :subtitle="translate('monitor_your_business_analytics_and_statistics').'.'">
            <x-slot:actions>
                <label class="sr-only" for="statistics_type">{{ translate('Business_Analytics') }}</label>
                <select class="custom-select w-auto" id="statistics_type" name="statistics_type">
                    <option value="overall" {{ session('vendor_statistics_type') == 'overall' ? 'selected' : '' }}>{{ translate('Overall_Statistics') }}</option>
                    <option value="today" {{ session('vendor_statistics_type') == 'today' ? 'selected' : '' }}>{{ translate('Today_Statistics') }}</option>
                    <option value="this_week" {{ session('vendor_statistics_type') == 'this_week' ? 'selected' : '' }}>{{ translate('This_Week_Statistics') }}</option>
                    <option value="this_month" {{ session('vendor_statistics_type') == 'this_month' ? 'selected' : '' }}>{{ translate('This_Month_Statistics') }}</option>
                    <option value="this_year" {{ session('vendor_statistics_type') == 'this_year' ? 'selected' : '' }}>{{ translate('This_Year_Statistics') }}</option>
                </select>
                <x-k.button :href="route('vendor.products.list', ['type' => 'all'])" icon="catalog">{{ translate('products') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        <div class="k-overview__now">
            @include('vendor-views.partials._operational-kpis')
            <div class="k-overview__part" id="order_stats">
                @include('vendor-views.partials._dashboard-order-status', ['orderStatus' => $dashboardData['orderStatus']])
            </div>
        </div>

        @include('vendor-views.partials._dashboard-wallet-status', ['dashboardData' => $dashboardData])

        @if(!empty($dashboardData['auction_wallet_visible']))
            @include('vendor-views.partials._dashboard-auction-wallet-status', ['dashboardData' => $dashboardData])
        @endif

        <div id="earn-statistics-div">
            @include('vendor-views.dashboard.partials.earning-statistics')
        </div>

        <div class="k-overview__leaders">
            @include('vendor-views.partials._top-selling-products', ['topSell' => $dashboardData['topSell']])
            @include('vendor-views.partials._top-rated-products', ['topRatedProducts' => $dashboardData['topRatedProducts']])
            @include('vendor-views.partials._top-rated-delivery-man', ['topRatedDeliveryMan' => $dashboardData['topRatedDeliveryMan']])
        </div>

        <div class="modal fade" id="balance-modal" tabindex="-1" aria-labelledby="balanceModalLabel" aria-hidden="true">
            <div class="modal-dialog" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="balanceModalLabel">{{ translate('withdraw_Request') }}</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="{{ translate('Close') }}">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>

                    <form action="{{ route('vendor.dashboard.withdraw-request') }}" method="post" class="d-flex flex-column flex-grow-1 max-h-100vh-150px">
                        @csrf

                        @include("vendor-views.withdraw._withdraw-request-form")

                        <div class="modal-footer p-3 border-top bg-white d-flex flex-nowrap gap-1">
                            <button type="button" class="btn btn-secondary w-100" data-dismiss="modal">
                                {{ translate('close') }}
                            </button>
                            <button type="submit" class="btn btn--primary w-100">
                                {{ translate('Send_Request') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <span id="withdraw-method-url" data-url="{{ route('vendor.dashboard.method-list') }}"></span>
    <span id="order-status-url" data-url="{{ route('vendor.dashboard.order-status', ['type' => ':type']) }}"></span>
    <span id="seller-text" data-text="{{ translate('vendor')}}"></span>
    <span id="in-house-text" data-text="{{ translate('In-house')}}"></span>
    <span id="customer-text" data-text="{{ translate('customer')}}"></span>
    <span id="store-text" data-text="{{ translate('store')}}"></span>
    <span id="product-text" data-text="{{ translate('product')}}"></span>
    <span id="order-text" data-text="{{ translate('order')}}"></span>
    <span id="brand-text" data-text="{{ translate('brand')}}"></span>
    <span id="business-text" data-text="{{ translate('business')}}"></span>
    <span id="customers-text" data-text="{{ $dashboardData['customers'] }}"></span>
    <span id="products-text" data-text="{{ $dashboardData['products'] }}"></span>
    <span id="orders-text" data-text="{{ $dashboardData['orders'] }}"></span>
    <span id="brands-text" data-text="{{ $dashboardData['brands'] }}"></span>
@endsection

@push('script_2')
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/apexcharts.js')}}"></script>
    <script src="{{dynamicAsset(path: 'public/assets/back-end/js/vendor/dashboard.js')}}"></script>
@endpush
