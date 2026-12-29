@extends('layouts.admin.app')

@section('title', translate('customer_Details'))

@section('content')
    @php
        use App\Utils\Helpers;

        $name = trim($customer['f_name'] . ' ' . $customer['l_name']);
        $mayOpenOrders = Helpers::module_permission_check('orders');
        $periods = ['today' => 'Today', 'this_week' => 'this_Week', 'this_month' => 'this_Month', 'this_year' => 'this_Year', 'custom_date' => 'custom_Date'];
        $asked = array_filter(['searchValue' => requestString('searchValue'), 'date_type' => $dateType === 'all' ? null : $dateType, 'from' => $from, 'to' => $to, 'order_current_status' => $orderStatus]);
        $without = fn (string ...$names): string => route('admin.customer.view', ['user_id' => $customer['id']] + array_diff_key($asked, array_flip($names)));
    @endphp
    <x-k.area name="customers" script />

    <div class="content container-fluid">
        <x-k.page-header :title="translate('customer_file')" :back="route('admin.customer.list')" :backLabel="translate('customers')" />

        <div class="k-who">
            @include('admin-views.customer.partials._portrait')
            @include('admin-views.customer.partials._orders-on-a-line')
        </div>

        <div class="k-who__more">
            <div class="k-who__has">
                @unless (app(\App\Services\Staff\StaffCountryScope::class)->restricts())
                    @include('admin-views.customer.partials._vessels')
                @endunless
                @include('admin-views.customer.partials._address-labels')
            </div>
            @include('admin-views.customer.partials._said')
        </div>

        <x-k.data-view class="k-who__orders" :title="translate('orders')" :count="$orders->total()" searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_orders')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasCustomerFilter">
                    {{ translate('Filter') }}
                    @if((request('searchValue') || $from || $to || $filter || $dateType))@if ($asked)<span class="k-count k-num">{{ count(array_diff_key($asked, ['from' => 0, 'to' => 0])) }}</span>@endif @endif
                </x-k.button>
                <x-k.button variant="secondary" icon="download" :href="route('admin.customer.order-list-export', [$customer['id']] + $asked)">{{ translate('export') }}</x-k.button>
            </x-slot:actions>

            @if ($asked)
                <x-slot:filters>
                    @isset($asked['searchValue'])<x-k.chip :key="translate('search')" :without="$without('searchValue')">{{ $asked['searchValue'] }}</x-k.chip>@endisset
                    @isset($asked['date_type'])<x-k.chip :key="translate('order_date')" :without="$without('date_type', 'from', 'to')">@if ($dateType === 'custom_date' && $from && $to)<x-k.term :from="$from" :to="$to" />@else{{ translate($periods[$dateType] ?? 'All') }}@endif</x-k.chip>@endisset
                    @if ($orderStatus)<x-k.chip :key="translate('order_Status')" :without="$without('order_current_status')">@foreach ($orderStatus as $status){{ translate($status === 'processing' ? 'packaging' : ($status === 'failed' ? 'failed_to_deliver' : $status)) }}{{ $loop->last ? '' : ' + ' }}@endforeach</x-k.chip>@endif
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.customer.view', $customer['id']) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            @if (count($orders) == 0)
                @if ($asked)
                    <x-k.empty scene="search_none" :title="translate('no_order_found')" :text="translate('no_order_of_this_customer_fits_these_words')" />
                @else
                    <x-k.empty scene="bag_empty" :title="translate('no_orders_yet')" :text="translate('their_first_order_appears_here')" />
                @endif
            @else
                <table class="k-table k-table--folds k-who__list">
                    <thead>
                    <tr>
                        <th>{{ translate('order') }}</th>
                        <th class="k-cell--grows">{{ translate('Store') }}</th>
                        <th>{{ translate('order_Status') }}</th>
                        <th class="k-table__num">{{ translate('total') }}</th>
                        <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr @if ($mayOpenOrders) data-k-side="{{ route('admin.orders.quick-view', ['id' => $order['id']]) }}" data-k-side-page="{{ route('admin.orders.details', ['id' => $order['id']]) }}"
                            data-k-side-title="{{ translate('order') }} {{ $order['id'] }}" data-k-side-name="{{ $order['id'] }}" @endif>
                            <td class="k-cell--key">
                                <span class="k-row k-row--tight">
                                    <a class="k-table__key k-num" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}">{{ $order['id'] }}</a>
                                    @if ($order->order_type == 'POS')<x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>@endif
                                </span>
                                <time class="k-table__under" datetime="{{ $order['created_at'] }}">{{ dateForItsReaders($order['created_at'], 'j M Y, g:i A') }}</time>
                            </td>
                            <td class="k-cell--grows">
                                @if (isset($order->seller_id) && isset($order->seller_is))
                                    <a dir="auto" href="{{ $order->seller_is == 'seller' && $order->seller?->shop ? route('admin.vendors.view', ['id' => $order->seller->shop->id]) : route('admin.business-settings.inhouse-shop') }}">
                                        @if ($order->seller_is == 'seller')
                                            {{ isset($order->seller?->shop) ? $order->seller?->shop?->name : translate('Store_not_found') }}
                                        @elseif ($order->seller_is == 'admin')
                                            {{ getInHouseShopConfig(key: 'name') }}
                                        @endif
                                    </a>
                                @else
                                    {{ translate('Store_not_found') }}
                                @endif
                            </td>
                            <td class="k-cell--state"><x-k.state :status="$order['order_status']">{{ translate($order['order_status'] === 'processing' ? 'packaging' : ($order['order_status'] === 'failed' ? 'failed_to_deliver' : $order['order_status'])) }}</x-k.state></td>
                            <td class="k-table__num">
                                <b class="k-num">{{ orderMoney(order: $order, amount: $order['order_amount']) }}</b>
                                @if($order->payment_status=='paid')<span class="k-pay is-paid">{{ translate('paid') }}</span>@else<span class="k-pay">{{ translate('unpaid') }}</span>@endif
                            </td>
                            <td class="k-cell--do">
                                <div class="k-table__actions">
                                    <a class="k-round k-round--small" href="{{ route('admin.orders.generate-invoice', [$order['id']]) }}" target="_blank" title="{{ translate('invoice') }}" aria-label="{{ translate('invoice') }} {{ $order['id'] }}"><x-k.icon name="receipt" :size="17" /></a>
                                    <a class="k-round k-round--small" href="{{ route('admin.orders.details', ['id' => $order['id']]) }}" title="{{ translate('view') }}" aria-label="{{ translate('view') }} {{ $order['id'] }}"><x-k.icon name="eye" :size="17" /></a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

            @if (count($orders) > 0)
                <x-slot:pager>{!! $orders->appends(request()->query())->links() !!}</x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('admin-views.customer.partials._addresses')
    @include('admin-views.customer.customer-update-partials')
    @include('admin-views.customer.partials.offcanvas._filter-offcanvas')
@endsection
