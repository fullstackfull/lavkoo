@extends('layouts.seller.app')

@section('title', translate('nav_all_orders'))

@php
    use App\Services\SellerCenter\Copy;

    $places = collect($views)->keyBy('key');
    $clocks = ['late' => 'is-late', 'sla_risk' => 'is-close', 'ship_today' => 'is-today'];
    $road = $places->except(array_keys($clocks))->sortBy(static fn (array $view): int => $view['key'] === 'all' ? 0 : 1);
    $sorts = ['order' => translate('order'), 'placed' => translate('placed'), 'total' => translate('total')];
    $isNarrowed = $filters->isFiltered();
@endphp

@section('content')
    <x-k.area name="shop-day" />
    <div class="k-leaves">
        <x-k.page-header :title="translate('nav_all_orders')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('seller.orders.export', request()->except('page')) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
                <a class="k-btn k-btn--secondary" href="{{ route('seller.orders.labels', request()->query()) }}" target="_blank"><x-k.icon name="print" :size="16" /> {{ translate('print_labels') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <nav class="k-hours" aria-label="{{ translate('which_orders_do_you_want') }}">
            @foreach ($clocks as $key => $class)
                @php $view = $places[$key]; @endphp
                <a @class(['k-hour', $class, 'is-none' => !$view['count']]) href="{{ $view['href'] }}" @if ($view['current']) aria-current="page" @endif>
                    <i class="k-hour__clock" aria-hidden="true"></i><b class="k-num">{{ number_format((int) $view['count']) }}</b><span>{{ translate('orders_' . $key) }}</span>
                </a>
            @endforeach
            <div class="k-hours__road">
                @foreach ($road as $view)
                    <a class="k-quick" href="{{ $view['href'] }}" @if ($view['current']) aria-current="true" @endif>{{ $view['key'] === 'cod' ? translate('cash_on_delivery') : $view['label'] }} <span class="k-num">{{ number_format((int) $view['count']) }}</span></a>
                @endforeach
            </div>
        </nav>

        <x-k.data-view searchName="q" :searchValue="request('q', '')" :searchPlaceholder="translate('order_phone_tracking_sku')" :selectable="$orders->isNotEmpty()">
            <x-slot:actions>@include('seller-views.partials._asks-open')</x-slot:actions>
            @if ($isNarrowed && $filters->chips())
                <x-slot:filters>@include('seller-views.partials._narrowed')</x-slot:filters>
            @endif
            <x-slot:bulk>
                @foreach (['labels' => ['print_labels', 'print', '_blank'], 'export' => ['export', 'download', '_self']] as $way => [$name, $icon, $where])
                    <form method="GET" action="{{ route('seller.orders.' . $way) }}" target="{{ $where }}">
                        <input type="hidden" name="ids" data-k-chosen><input type="hidden" name="size" value="100">
                        <button type="submit" class="k-btn k-btn--sm"><x-k.icon :name="$icon" :size="15" /> {{ translate($name) }}</button>
                    </form>
                @endforeach
                <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-choose-none>{{ translate('choose_none') }}</button>
            </x-slot:bulk>

            @if ($state === 'normal')
                <table class="k-table k-table--folds k-table--card">
                    <thead>
                    <tr>
                        <th class="k-cell--pick"><input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}"></th>
                        @include('seller-views.partials._sorts', ['key' => 'placed', 'name' => translate('leaves_before')])
                        @include('seller-views.partials._sorts', ['key' => 'order', 'name' => translate('order')])
                        <th class="k-cell--goods">{{ translate('products') }}</th>
                        <th class="k-cell--grows">{{ translate('customer') }}</th>
                        <th class="k-cell--pay">{{ translate('payment') }}</th>
                        @include('seller-views.partials._sorts', ['key' => 'total', 'name' => translate('amount'), 'class' => 'k-table__num'])
                        <th class="k-cell--state">{{ translate('status') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        @php
                            $sla = $list->slaFor($order);
                            $isCod = ($order->payment_method ?? '') === 'cash_on_delivery';
                            $placedOn = $order->created_at;
                        @endphp
                        <tr data-k-goes="{{ route('seller.orders.show', $order->id) }}">
                            <td class="k-cell--pick"><input type="checkbox" value="{{ $order->id }}" data-k-row-select aria-label="{{ translate('order') }} {{ $order->id }}"></td>
                            <td class="k-cell--hour">
                                @if ($sla['deadline'])@include('seller-views.partials._due', ['at' => $sla['deadline']])
                                @else<span class="k-hour-none">{{ translate($sla['state'] === 'met' ? 'has_left_the_shop' : 'nothing_to_send') }}</span>@endif
                            </td>
                            <td class="k-cell--key">
                                <a class="k-table__key k-num" href="{{ route('seller.orders.show', $order->id) }}"><span>#{{ $order->id }}</span></a>
                                @if ($order->order_type === 'POS')<x-k.badge tone="dark" :dot="false">{{ translate('POS') }}</x-k.badge>@endif
                                @if ($placedOn)<time class="k-table__under" datetime="{{ $placedOn->toIso8601String() }}">{{ dateForItsReaders($placedOn, $placedOn->isCurrentYear() ? 'j M, H:i' : 'j M Y') }}</time>@endif
                            </td>
                            <td class="k-cell--goods">
                                <span class="k-goods">
                                    @foreach ($order->orderDetails->take(3) as $line)<img src="{{ getStorageImages(path: $pictures[$line->product_id] ?? null, type: 'backend-product') }}" alt="" width="40" height="40" loading="lazy">@endforeach
                                    <span class="k-goods__many k-num" title="{{ translate('quantity') }}">× {{ $order->orderDetails->sum('qty') }}</span>
                                </span>
                            </td>
                            <td class="k-cell--grows">
                                <strong dir="auto">{{ !$order->is_guest && $order->customer ? trim($order->customer->f_name . ' ' . $order->customer->l_name) : translate('walk_in_customer') }}</strong>
                                @if ($city = $order->deliveryCity())<span class="k-table__under" dir="auto">{{ $city }}</span>@endif
                            </td>
                            <td class="k-cell--pay">
                                <span @class(['k-pay', 'is-paid' => $order->payment_status === 'paid'])><i aria-hidden="true"></i><span class="k-pay__words"><span>{{ translate($order->payment_status === 'paid' ? 'paid' : 'unpaid') }}</span><small>{{ translate($isCod ? 'cash_on_delivery' : 'paid_online') }}</small></span></span>
                            </td>
                            <td class="k-table__num"><span class="k-num">{{ orderMoney(order: $order, amount: $order->order_amount) }}</span></td>
                            <td class="k-cell--state">
                                @include('vendor-views.order.partials._state', ['status' => $order->order_status])
                                @if ($order->deliveryMan)<span class="k-table__under" dir="auto">{{ $order->deliveryMan->f_name }}</span>@elseif ($order->shipping_type)<span class="k-table__under">{{ translate($order->shipping_type) }}</span>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <x-slot:pager><x-sc.pager :paginator="$orders" /></x-slot:pager>
            @elseif ($isNarrowed)
                <x-k.empty scene="search_none" :title="translate('no_orders_match_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all_filters') }}</a></x-slot:action>
                </x-k.empty>
            @elseif ($state === 'no_results')
                <x-k.empty :scene="in_array($currentView, ['late', 'sla_risk'], true) ? 'rings_link' : 'van'" :title="translate(in_array($currentView, ['late', 'sla_risk'], true) ? 'no_promise_is_in_danger' : 'nothing_stands_here_now')" :text="translate('all_your_orders_are_one_press_away')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.orders.index') }}">{{ translate('nav_all_orders') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="bag_empty" :title="translate('no_orders_yet')" :text="translate('orders_appear_here_as_soon_as_customers_buy')" />
            @endif
        </x-k.data-view>
    </div>
    @include('seller-views.partials._asks', ['title' => translate('which_orders_do_you_want'), 'action' => route('seller.orders.index')])
@endsection
