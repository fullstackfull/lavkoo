@extends('layouts.admin.app')

@use('App\Models\OdooDelivery')

@section('title', translate('deliveries_in_odoo'))

@php
    $states = ['draft' => ['odoo_delivery_draft', 'neutral'], 'waiting' => ['odoo_delivery_waiting', 'warning'], 'confirmed' => ['odoo_delivery_waiting', 'warning'], 'assigned' => ['odoo_delivery_ready', 'info'], 'done' => ['odoo_delivery_done', 'success'], 'cancel' => ['odoo_delivery_cancelled', 'danger']];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('deliveries_in_odoo')" :subtitle="translate('deliveries_in_odoo_help')" />
        @include('admin-views.odoo.stock-and-orders._ways')

        <x-k.data-view :title="translate('deliveries_in_odoo')" :count="$deliveries->total()" search-name="searchValue" :search-value="$number" :search-placeholder="translate('number_of_an_order_a_delivery_or_a_parcel')">
            @if ($deliveries->isEmpty())
                <x-k.empty scene="parcel" :title="translate('no_delivery_was_heard_of')" :text="translate('no_delivery_was_heard_of_help')" />
            @else
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('delivery') }}</th><th>{{ translate('order') }}</th><th class="k-table__num">{{ translate('units') }}</th><th>{{ translate('tracking_number') }}</th><th>{{ translate('state') }}</th><th>{{ translate('date') }}</th></tr></thead>
                    <tbody>
                    @foreach ($deliveries as $delivery)
                        @php [$word, $tone] = $states[$delivery->state] ?? [$delivery->state, 'neutral']; @endphp
                        <tr>
                            <td class="k-cell--key"><bdi>{{ $delivery->number ?: '#' . $delivery->remote_id }}</bdi><span class="k-table__under">{{ translate($delivery->way === OdooDelivery::BACK ? 'goods_that_came_back' : ($delivery->backorder_of ? 'the_rest_sent_later' : 'goods_that_go_out')) }}</span></td>
                            <td>@if ($delivery->sale_type === 'order')<a class="k-num" href="{{ route('admin.orders.details', ['id' => $delivery->sale_id]) }}">#{{ $delivery->sale_id }}</a>@elseif ($delivery->sale_id){{ translate('sales_on_marketplaces') }} <span class="k-num">#{{ $delivery->sale_id }}</span>@else — @endif</td>
                            <td class="k-table__num k-num">{{ collect($delivery->lines ?? [])->sum(fn (array $line): float => (float) $line['ready']) }} / {{ collect($delivery->lines ?? [])->sum(fn (array $line): float => (float) $line['asked']) }}</td>
                            <td><bdi>{{ $delivery->tracking_number ?: '—' }}</bdi>@if ($delivery->carrier)<span class="k-table__under"><bdi>{{ $delivery->carrier }}</bdi></span>@endif</td>
                            <td><x-k.badge :tone="$tone">{{ translate($word) }}</x-k.badge></td>
                            <td>{{ dateForItsReaders($delivery->done_at ?? $delivery->updated_at, 'j M Y, H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            @if ($deliveries->hasPages())<x-slot:pager>{{ $deliveries->links() }}</x-slot:pager> @endif
        </x-k.data-view>
    </div>
@endsection
