@extends('layouts.admin.app')

@section('title', translate('batch') . ' ' . $batch->batch_number)

@section('content')
    <x-k.area name="supply" />
    <div class="content container-fluid">
        <x-k.page-header :title="($one['name'] ?? '#' . $batch->product_id)" :subtitle="translate('batch') . ': ' . ($batch->batch_number ?? '—')" :back="route('admin.marketplace.batches.index', ['product_id' => $batch->product_id])">
            @if ($follows)
                <x-slot:actions>
                    <form action="{{ route('admin.marketplace.batches.call-back', $batch->id) }}" method="post">
                        @csrf
                        <input type="hidden" name="is_called_back" value="{{ $batch->status === 'recalled' ? 0 : 1 }}">
                        @if ($batch->status === 'recalled')
                            <x-k.button type="submit" variant="secondary" icon="undo" data-k-sure="{{ translate('its_units_go_back_into_the_stock') }}">{{ translate('sell_it_again') }}</x-k.button>
                        @else
                            <x-k.button type="submit" variant="danger" icon="close" data-k-sure="{{ translate('what_is_left_of_it_leaves_the_stock') }}: {{ number_format($batch->quantity) }}">{{ translate('call_it_back') }}</x-k.button>
                        @endif
                    </form>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        <x-k.ledger class="k-batch-of" :title="translate($batch->status === 'recalled' ? 'called_back_and_not_for_sale' : 'still_on_the_shelf')" :leadLabel="translate('units')" :leadAmount="number_format($batch->quantity)" :rows="[
            ['label' => translate('expiry_date'), 'amount' => $batch->expiry_date ? dateForItsReaders($batch->expiry_date, 'j M Y') : '—'],
            ['label' => translate('units_when_it_came'), 'amount' => number_format($batch->initial_quantity)],
            ['label' => translate('units_with_customers'), 'amount' => number_format($orders->sum('units'))],
        ]" />

        <h2 class="k-title">{{ translate('orders_that_hold_it') }}</h2>
        @if ($orders->isEmpty())
            <x-k.empty scene="bag_empty" :title="translate('no_order_holds_a_unit_of_it')" />
        @else
            <ul class="k-holders">
                @foreach ($orders as ['order' => $order, 'units' => $units])
                    @php $buyer = $order->customer ? nameForItsReaders(trim($order->customer->f_name . ' ' . $order->customer->l_name)) : ($order->shipping_address_data->contact_person_name ?? null); @endphp
                    <li>
                        <a href="{{ route($order->order_type === 'POS' ? 'admin.pos.orders.details' : 'admin.orders.details', [$order->id]) }}"><b class="k-num">{{ $order->id }}</b></a>
                        <span><bdi>{{ $buyer ?: translate('guest_customer') }}</bdi>@if ($order->customer?->phone ?? $order->shipping_address_data->phone ?? null)<small class="k-num" dir="ltr">{{ $order->customer?->phone ?? $order->shipping_address_data->phone }}</small>@endif</span>
                        <span>{{ dateForItsReaders($order->created_at, 'j M Y') }}</span>
                        <span>{{ translate($order->order_status) }}</span>
                        <span>{{ translate('units') }}: <b class="k-num">{{ number_format($units) }}</b></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
