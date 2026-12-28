@extends('layouts.front-end.app')

@section('title', translate('my_Order_List'))
@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/payment.css') }}">
@endpush
@php
    $currentOrder = request('order_by');
    $orderSuccessIds = session('order_success_ids') ?? [];
    if (!is_array($orderSuccessIds)) {
        $orderSuccessIds = [];
    }
    $isPlural = count($orderSuccessIds) > 1;
    session()->forget('order_success_ids');
    $months = $orders->getCollection()->reject(fn ($order) => $orderOnItsWay?->is($order))->groupBy(fn ($order) => dateForItsReaders(date: $order['created_at'], format: 'F Y'));
@endphp
@section('content')
    <x-lk.area name="orders" />

    <div class="container py-2 py-md-4 user-profile-container">
        <div class="row">
            @include('web-views.partials._profile-aside')

            <section class="col-lg-9 lk-orders">
                <x-lk.page-head :title="translate('My_Order')" class="lk-orders__head">
                    <x-slot:text>@if($orders->count() > 0){{ \App\Services\Monitoring\InWords::counted('order', $orders->total()) }}@endif</x-slot:text>
                    @if(!empty($marketsToOffer))
                        <x-lk.select class="lk-orders__pick">
                            <select name="storefront" id="orderMarketFilter" aria-label="{{ translate('market') }}">
                                <option value="{{ route('account-oder', ['order_by' => $order_by]) }}" {{ $pickedMarket ? '' : 'selected' }}>{{ translate('all_markets') }}</option>
                                @foreach($marketsToOffer as $market)
                                    <option value="{{ route('account-oder', ['order_by' => $order_by, 'storefront' => $market]) }}" {{ strtoupper((string) $pickedMarket) === $market ? 'selected' : '' }}>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $market) }}</option>
                                @endforeach
                            </select>
                        </x-lk.select>
                    @endif
                    @if($orders->total() > 1)
                    <x-lk.select class="lk-orders__pick">
                        <select name="filter" id="orderFilter" aria-label="{{ translate('sort_by') }}">
                            <option value="{{ route('account-oder', array_filter(['order_by' => 'desc', 'storefront' => $pickedMarket])) }}" {{ $currentOrder === 'desc' ? 'selected' : '' }}>{{ translate('sort_by_latest') }}</option>
                            <option value="{{ route('account-oder', array_filter(['order_by' => 'asc', 'storefront' => $pickedMarket])) }}" {{ $currentOrder === 'asc' ? 'selected' : '' }}>{{ translate('sort_by_oldest') }}</option>
                        </select>
                    </x-lk.select>
                    @endif
                    <x-lk.button kind="round" icon="list" class="profile-aside-btn d-lg-none" :label="translate('menu')" />
                </x-lk.page-head>

                @if($orders->count()>0)
                    @if ($orderOnItsWay)
                        @include('web-views.users-profile.orders._lead', ['order' => $orderOnItsWay])
                    @endif
                    @foreach ($months as $month => $ordersOfTheMonth)
                        <section class="lk-month">
                            <h2 class="lk-month__name">{{ $month }}</h2>
                            <ul class="lk-month__orders">
                                @foreach($ordersOfTheMonth as $order)
                                    @include('web-views.users-profile.orders._line')
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                    <x-lk.pager :pages="$orders" />
                @else
                    <x-lk.empty scene="shelf" :title="translate('You_have_not_any_order_yet')" :text="translate('what_you_buy_stands_here_with_its_way_to_you')">
                        <x-lk.button kind="main" :href="route('home')">{{ translate('continue_shopping') }}</x-lk.button>
                    </x-lk.empty>
                @endif
            </section>
        </div>
    </div>

    @if($orderSuccessIds && auth('customer')->check())
        @include('web-views.users-profile.orders._success')
    @endif

    @if($orders->count()> 0)
        @foreach(collect([...$orders->items(), $orderOnItsWay])->filter()->unique('id') as $order)
            @include('web-views.partials._choose-payment-method-order-details',[
                'order' => $order,
                'orderDueAmount' => $order?->latestEditHistory?->order_due_amount ?? 0,
                'paymentGatewayList' => $paymentGatewayList,
            ])
        @endforeach
    @endif

@endsection

@push('script')
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/payment.js') }}"></script>
    @if($orderSuccessIds)
        <script>
            document.addEventListener('DOMContentLoaded', () => $('#order_successfully').modal('show'));
        </script>
    @endif
    <script>
        document.querySelectorAll('#orderFilter, #orderMarketFilter').forEach((filter) => filter.addEventListener('change', () => {
            if (filter.value) {
                window.location.href = filter.value;
            }
        }));
    </script>
@endpush
