@php use App\Utils\Helpers; @endphp

@extends('layouts.admin.app')

@section('title', translate('dashboard'))

@section('content')
    @if (auth('admin')->user()->admin_role_id == 1 || Helpers::module_permission_check('dashboard'))
        <div class="content container-fluid k-overview">
            <x-k.page-header :title="translate('welcome') . ' ' . auth('admin')->user()->name"
                             :subtitle="translate('monitor_your_business_analytics_and_statistics') . '.'">
                <x-slot:actions>
                    <label class="visually-hidden" for="statistics_type">{{ translate('Business_Analytics') }}</label>
                    <select class="custom-select w-auto" name="statistics_type" id="statistics_type">
                    <option value="overall" {{ session('statistics_type') == 'overall' ? 'selected' : '' }}>{{ translate('Overall_Statistics') }}</option>
                    <option value="today" {{ session('statistics_type') == 'today' ? 'selected' : '' }}>{{ translate('Today_Statistics') }}</option>
                    <option value="this_week" {{ session('statistics_type') == 'this_week' ? 'selected' : '' }}>{{ translate('This_Week_Statistics') }}</option>
                    <option value="this_month" {{ session('statistics_type') == 'this_month' ? 'selected' : '' }}>{{ translate('This_Month_Statistics') }}</option>
                    <option value="this_year" {{ session('statistics_type') == 'this_year' ? 'selected' : '' }}>{{ translate('This_Year_Statistics') }}</option>
                    </select>
                </x-slot:actions>
            </x-k.page-header>

            @include('admin-views.partials._system-health')

            <div class="k-overview__now" id="order_stats">
                @include('admin-views.partials._dashboard-order-status', ['data' => $data])
            </div>

            @if(empty($data['wallet_figures_hidden']))
                @include('admin-views.partials._dashboard-wallet-stats', ['data' => $data])
            @endif

            @if(!empty($data['auction_wallet_visible']))
                @include('admin-views.partials._dashboard-auction-wallet-stats', ['data' => $data])
            @endif

            <div class="k-overview__charts">
                <div id="earn-statistics-div">
                    @include('admin-views.system.partials.earning-statistics')
                </div>
                <section class="k-panel">
                    <header class="k-panel__head">
                        <h2 class="k-panel__title">{{ translate('User_Overview') }}</h2>
                    </header>
                    <div class="k-people">
                        <div class="position-relative">
                            <div id="chart" class="apex-pie-chart d-flex justify-content-center"></div>
                            <div class="total--orders">
                                <div class="k-people__total k-num">{{ $data['getTotalCustomerCount'] + $data['getTotalVendorCount'] + $data['getTotalDeliveryManCount'] }}</div>
                                <span>{{ translate('total_User') }}</span>
                            </div>
                        </div>
                        <dl class="k-people__legend">
                            <div><dt>{{ translate('total_customer') }}</dt><dd class="k-num">{{ $data['getTotalCustomerCount'] }}</dd></div>
                            <div><dt>{{ translate('total_vendor') }}</dt><dd class="k-num">{{ $data['getTotalVendorCount'] }}</dd></div>
                            <div><dt>{{ translate('total_delivery_man') }}</dt><dd class="k-num">{{ $data['getTotalDeliveryManCount'] }}</dd></div>
                        </dl>
                    </div>
                </section>
                <div class="k-overview__wide" id="order-statistics-div">
                    @include('admin-views.system.partials.order-statistics')
                </div>
            </div>

            <div class="k-overview__leaders">
                @include('admin-views.system.partials._stores', [
                    'topVendorListByWishlist' => $data['topVendorListByWishlist'],
                    'topVendorByEarning' => $data['topVendorByEarning'],
                    'topVendorMoney' => $data['topVendorMoney'],
                ])
                @include('admin-views.system.partials._users', [
                    'top_customer' => $data['top_customer'],
                    'topRatedDeliveryMan' => $data['topRatedDeliveryMan'],
                ])
                @include('admin-views.system.partials._products', [
                    'mostRatedProducts' => $data['mostRatedProducts'],
                    'topSellProduct' => $data['topSellProduct'],
                ])
                @include('admin-views.system.partials._vendor-products', [
                    'vendorMostRatedProducts' => $data['vendorMostRatedProducts'],
                    'vendorTopSellProduct' => $data['vendorTopSellProduct'],
                ])
            </div>
        </div>
    @else
        <div class="content container-fluid">
            <div class="page-header">
                <div class="row align-items-center">
                    <div class="col-12 mb-2 mb-sm-0">
                        <h3 class="text-center">{{ translate('hi') }} {{ auth('admin')->user()->name }}
                            {{ ' , ' . translate('welcome_to_dashboard') }}.</h3>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <span id="earning-statistics-url" data-url="{{ route('admin.dashboard.earning-statistics') }}"></span>
    <span id="order-status-url" data-url="{{ route('admin.dashboard.order-status') }}"></span>
    <span id="seller-text" data-text="{{ translate('vendor') }}"></span>
    <span id="message-commission-text" data-text="{{ translate('commission') }}"></span>
    <span id="in-house-text" data-text="{{ translate('In-house') }}"></span>
    <span id="customer-text" data-text="{{ translate('customer') }}"></span>
    <span id="store-text" data-text="{{ translate('store') }}"></span>
    <span id="product-text" data-text="{{ translate('product') }}"></span>
    <span id="order-text" data-text="{{ translate('order') }}"></span>
    <span id="brand-text" data-text="{{ translate('brand') }}"></span>
    <span id="business-text" data-text="{{ translate('business') }}"></span>
    <span id="orders-text" data-text="{{ $data['order'] }}"></span>
    <span id="user-overview-data" data-customer="{{ $data['getTotalCustomerCount'] }}"
        data-customer-title="{{ translate('Total_Customer') }}" data-vendor="{{ $data['getTotalVendorCount'] }}"
        data-vendor-title="{{ translate('Total_Vendor') }}" data-delivery-man="{{ $data['getTotalDeliveryManCount'] }}"
        data-delivery-man-title="{{ translate('Total_Delivery_Man') }}"></span>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/apexcharts.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/admin/dashboard.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const guideModal = document.getElementById('guideModal');
            const arrowIcon = document.querySelector('.setup-guide__button .fi');

            if (guideModal && arrowIcon) {
                guideModal.addEventListener('shown.bs.modal', () => {
                    arrowIcon.classList.remove('fi-sr-angle-right');
                    arrowIcon.classList.add('fi-sr-angle-down');
                });

                guideModal.addEventListener('hidden.bs.modal', () => {
                    arrowIcon.classList.remove('fi-sr-angle-down');
                    arrowIcon.classList.add('fi-sr-angle-right');
                });
            }
        });
    </script>


@endpush
