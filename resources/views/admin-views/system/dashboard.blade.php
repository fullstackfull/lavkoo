@php
    use App\Services\Reports\ReportWindow;
    use App\Services\Storefront\ProductCountry;
    use App\Utils\Helpers;
@endphp

@extends('layouts.admin.app')

@section('title', translate('dashboard'))

@section('content')
    @if (auth('admin')->user()->admin_role_id == 1 || Helpers::module_permission_check('dashboard'))
        @php
            $period = session('statistics_type');
            $periods = [
                ReportWindow::TODAY => translate('today'),
                ReportWindow::THIS_WEEK => translate('this_week'),
                ReportWindow::THIS_MONTH => translate('this_month'),
                ReportWindow::THIS_YEAR => translate('this_year'),
                'overall' => translate('since_the_start'),
                ReportWindow::CUSTOM => translate('custom_date'),
            ];
            $mayReadReports = Helpers::module_permission_check('reports');
            $mayReadStock = Helpers::module_permission_check('catalog');
            $maySetGoals = Helpers::module_permission_check('system_settings');
            $deskWords = [
                'sales' => translate('sales'),
                'back' => translate('canceled_and_returned'),
                'before' => translate('the_period_before'),
                'compared' => translate('compared_with_the_period_before'),
                'orders' => translate('orders'),
                'sold' => translate('sold'),
                'unitsSold' => translate('units_sold'),
                'inStock' => translate('in_stock'),
                'day' => translate('date'),
                'total' => translate('total'),
                'table' => translate('show_as_a_table'),
                'chart' => translate('show_as_a_chart'),
                'full' => translate('well_stocked'),
                'low' => translate('running_out'),
                'gone' => translate('sold_out'),
                'bottle' => translate('each_bottle_stands_for_so_many_products'),
                'nothing' => translate('nothing_was_sold_in_this_period'),
                'failed' => translate('the_figures_did_not_arrive'),
                'retry' => translate('retry'),
                'reached' => translate('the_goal_is_reached'),
                'ahead' => translate('ahead_of_the_plan'),
                'behind' => translate('behind_the_plan'),
                'on_plan' => translate('as_planned'),
                'month_passed' => translate('passed_of_the_month'),
            ];
        @endphp
        <div class="content container-fluid k-desk" id="k-desk"
             data-sales-url="{{ route('admin.dashboard.sales') }}"
             data-goods-url="{{ route('admin.dashboard.goods') }}"
             data-earnings-url="{{ route('admin.dashboard.earnings') }}"
             data-counts-url="{{ route('admin.dashboard.order-status') }}">
            <header class="k-desk__head">
                <div class="k-desk__hello">
                    <h1 class="k-desk__name">{{ translate('welcome') }} {{ auth('admin')->user()->name }}</h1>
                    <p class="k-note">{{ dateForItsReaders(now(), 'l j F Y') }}</p>
                </div>
                <form class="k-desk__choice" id="k-desk-choice" action="{{ route('admin.dashboard.order-status') }}" method="post">
                    @csrf
                    @if (count($data['markets']) > 1)
                        <label class="visually-hidden" for="k-desk-market">{{ translate('market') }}</label>
                        <select class="k-pick" name="storefront" id="k-desk-market">
                            <option value="">{{ translate('all_markets') }}</option>
                            @foreach ($data['markets'] as $market)
                                <option value="{{ $market }}">{{ ProductCountry::label(country: $market) }}</option>
                            @endforeach
                        </select>
                    @endif
                    <div class="k-segments" data-k-segments role="radiogroup" aria-label="{{ translate('Business_Analytics') }}">
                        @foreach ($periods as $type => $label)
                            <label><input type="radio" name="statistics_type" value="{{ $type }}" {{ $period == $type ? 'checked' : '' }}>{{ $label }}</label>
                        @endforeach
                    </div>
                    <fieldset class="k-desk__days" id="k-desk-days" @if ($period !== ReportWindow::CUSTOM) hidden @endif>
                        <legend class="visually-hidden">{{ translate('choose_the_days') }}</legend>
                        <label><span>{{ translate('from') }}</span><input class="k-pick" type="date" name="from" value="{{ session('statistics_days.from', now()->startOfMonth()->toDateString()) }}" max="{{ now()->toDateString() }}"></label>
                        <label><span>{{ translate('to') }}</span><input class="k-pick" type="date" name="to" value="{{ session('statistics_days.to', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></label>
                        <x-k.button type="submit" variant="primary">{{ translate('apply') }}</x-k.button>
                    </fieldset>
                </form>
            </header>

            @include('admin-views.partials._system-health')

            <div class="k-bento k-desk__bento">
                @include('admin-views.system.partials._desk-stage')

                <div class="k-desk__now" id="order_stats">
                    @include('admin-views.partials._dashboard-order-status', ['data' => $data])
                </div>

                <x-k.pane class="k-desk__hours" :title="translate('when_people_order')" data-k-from="sales">
                    <x-slot:beside><span class="k-note" data-k-say="habit"></span></x-slot:beside>
                    <div id="k-desk-hours"></div>
                </x-k.pane>

                @include('admin-views.system.partials._desk-goods')
                @include('admin-views.system.partials._desk-goal')

                <x-k.pane class="k-span-7 k-desk__earned" :title="translate('what_the_platform_earned')" data-k-from="earnings"
                          :href="$mayReadReports ? route('admin.report.admin-earning') : null">
                    <x-slot:beside><span class="k-change" data-k-change="earned" data-k-words="{{ translate('compared_with_the_period_before') }}"></span></x-slot:beside>
                    <div class="k-segments k-desk__currencies" data-k-segments data-k-currencies="earned" role="group" aria-label="{{ translate('currency') }}" hidden></div>
                    <div id="k-desk-earned"></div>
                </x-k.pane>
                <x-k.pane class="k-span-5 k-desk__sources" :title="translate('where_the_orders_come_from')" data-k-from="sales">
                    <div id="k-desk-sources"></div>
                </x-k.pane>

                <div class="k-pane k-deck k-span-6" data-k-deck="products" aria-label="{{ translate('products') }}">
                    @include('admin-views.system.partials._products', [
                        'mostRatedProducts' => $data['mostRatedProducts'],
                        'topSellProduct' => $data['topSellProduct'],
                    ])
                    @include('admin-views.system.partials._vendor-products', [
                        'vendorMostRatedProducts' => $data['vendorMostRatedProducts'],
                        'vendorTopSellProduct' => $data['vendorTopSellProduct'],
                    ])
                </div>
                <div class="k-pane k-deck k-span-6" data-k-deck="people" aria-label="{{ translate('people_and_stores') }}">
                    @include('admin-views.system.partials._users', [
                        'top_customer' => $data['top_customer'],
                        'topRatedDeliveryMan' => $data['topRatedDeliveryMan'],
                    ])
                    @include('admin-views.system.partials._stores', [
                        'topVendorListByWishlist' => $data['topVendorListByWishlist'],
                        'topVendorByEarning' => $data['topVendorByEarning'],
                        'topVendorMoney' => $data['topVendorMoney'],
                    ])
                </div>

                @if(empty($data['wallet_figures_hidden']))
                    @include('admin-views.partials._dashboard-wallet-stats', ['data' => $data])
                @endif

                @if(!empty($data['auction_wallet_visible']))
                    @include('admin-views.partials._dashboard-auction-wallet-stats', ['data' => $data])
                @endif
            </div>
            <script type="application/json" id="k-desk-words">@json($deskWords)</script>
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
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/lavkoo-panels/js/dashboard.js') }}"></script>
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
