@extends('layouts.admin.app')

@use('App\Enums\DirectSupply\DirectOrderState')
@use('App\Enums\DirectSupply\SupplyRole')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')

@section('title', translate('requests_to_suppliers'))

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('requests_to_suppliers')" :subtitle="translate('requests_to_suppliers_help')" />
        @include('admin-views.odoo.purchases._ways')

        <form method="GET" action="{{ route('admin.odoo.purchases.sales.find') }}" class="k-pane k-cost-ask is-line">
            <label class="k-cost-ask__whose" for="sale-number">{{ translate('open_a_sale') }}</label>
            <select class="k-select" name="sale_type" aria-label="{{ translate('kind_of_sale') }}">
                <option value="order">{{ translate('order_of_the_shop') }}</option>
                <option value="channel_order" @selected(old('sale_type') === 'channel_order')>{{ translate('order_of_a_channel') }}</option>
            </select>
            <input class="k-input" id="sale-number" name="number" value="{{ old('number') }}" maxlength="120" required placeholder="{{ translate('order_number') }}">
            <button class="k-btn k-btn--primary" type="submit">{{ translate('open') }}</button>
        </form>

        <x-k.data-view :title="translate('requests_to_suppliers')" :count="$orders->total()" :search-placeholder="translate('our_number_or_theirs')">
            <x-slot:tabs>
                <a class="k-tab" href="{{ route('admin.odoo.purchases.orders.index', array_filter(['supplier_id' => $supplierId])) }}" @if ($state === null) aria-current="page" @endif>{{ translate('all') }}</a>
                @foreach (DirectOrderState::cases() as $one)
                    @if (($counts[$one->value] ?? 0) > 0)
                        <a class="k-tab" href="{{ route('admin.odoo.purchases.orders.index', array_filter(['state' => $one->value, 'supplier_id' => $supplierId])) }}" @if ($state === $one) aria-current="page" @endif>{{ $one->label() }} <span class="k-tab__count k-num">{{ $counts[$one->value] }}</span></a>
                    @endif
                @endforeach
            </x-slot:tabs>
            @if ($orders->isEmpty())
                <x-k.empty scene="parcel" :title="translate('no_requests_to_suppliers')" :text="translate('no_requests_to_suppliers_help')" />
            @else
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('request') }}</th><th>{{ translate('supplier') }}</th><th>{{ translate('sale') }}</th><th>{{ translate('tracking_number') }}</th><th>{{ translate('state') }}</th></tr></thead>
                    <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td class="k-cell--key"><a href="{{ route('admin.odoo.purchases.orders.show', $order->id) }}"><bdi>{{ $order->reference }}</bdi></a>@if ($order->supplier_order_number)<span class="k-table__under"><bdi>{{ $order->supplier_order_number }}</bdi></span>@endif</td>
                            <td><bdi>{{ $order->supplier?->name }}</bdi><span class="k-table__under">{{ SupplyRole::from($order->role)->label() }}</span></td>
                            <td><a href="{{ route('admin.odoo.purchases.sales.show', [$order->sale_type, $order->sale_id]) }}">{{ translate($order->sale_type === 'order' ? 'order_of_the_shop' : 'order_of_a_channel') }} <span class="k-num">#{{ $order->sale_id }}</span></a>@if ($order->sales_channel)<span class="k-table__under">{{ CostLabels::channel($order->sales_channel) }}</span>@endif</td>
                            <td><bdi>{{ $order->tracking_number ?: '—' }}</bdi></td>
                            <td><x-k.badge :tone="DirectOrderState::from($order->state)->tone()">{{ DirectOrderState::from($order->state)->label() }}</x-k.badge></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @if ($orders->hasPages())<x-slot:pager>{{ $orders->links() }}</x-slot:pager> @endif
        </x-k.data-view>
    </div>
@endsection
