@extends('layouts.admin.app')

@section('title', $order->reference)

@php
    $asked = (int) $order->items->sum('qty_ordered');
    $came = (int) $order->items->sum('qty_received');
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$order->supplier->name ?? $order->reference" :subtitle="translate('purchase_order') . ' ' . $order->reference" :back="route('admin.marketplace.purchase-orders.index')" />

        <section class="k-pane k-night k-stage k-lading">
            @include('admin-views.marketplace.partials.supply._paper-road', ['o' => $order, 'said' => true])
            <div class="k-lading__now">
                <div>
                    <p>{{ translate('pieces_that_came') }}</p>
                    <strong><span class="k-num">{{ number_format($came) }}</span> <small>{{ lcfirst(translate('of')) }} <span class="k-num">{{ number_format($asked) }}</span></small></strong>
                    @if ($order->expected_at)<p>{{ translate($order->canReceive() && $order->expected_at->lt(today()) ? 'it_was_expected_on' : 'expected_on') }} {{ dateForItsReaders($order->expected_at, 'j M Y') }}</p>@endif
                </div>
                <div class="k-lading__do">
                    @if ($order->status === 'draft')
                        <form action="{{ route('admin.marketplace.purchase-orders.place', $order->id) }}" method="post">
                            @csrf <button class="k-btn k-btn--primary">{{ translate('order_it_now') }}</button>
                        </form>
                    @endif
                    @if ($order->canReceive())
                        <form action="{{ route('admin.marketplace.purchase-orders.receive', $order->id) }}" method="post">
                            @csrf <input type="hidden" name="receive_all" value="1">
                            <button class="k-btn k-btn--primary" data-k-sure="{{ translate('add_all_of_it_to_the_stock') }}">{{ translate('all_of_it_has_come') }}</button>
                        </form>
                    @endif
                    @if ($order->status !== 'received' && $order->status !== 'canceled')
                        <form action="{{ route('admin.marketplace.purchase-orders.cancel', $order->id) }}" method="post">
                            @csrf <button class="k-btn k-btn--secondary" data-k-sure="{{ translate('call_this_order_off') }}">{{ translate('cancel_order') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        </section>

        <h2 class="k-title">{{ translate('ordered_and_come') }}</h2>
        <ol class="k-checked">
            @foreach ($order->items as $item)
                @php $one = $goods[$item->product_id] ?? null; @endphp
                <li @class(['k-checked__line', 'is-whole' => $item->outstanding() === 0, 'is-part' => $item->qty_received > 0 && $item->outstanding() > 0])>
                    @include('admin-views.marketplace.partials.supply._goods', ['number' => $item->product_id, 'called' => $item->description ?: ($item->product_id ? translate('product_no_longer_available') : '—'), 'beside' => implode(' ', array_filter([$item->variant, $item->sku])) ?: null])
                    <div class="k-checked__count">
                        <p><b class="k-num">{{ number_format($item->qty_received) }}</b> {{ lcfirst(translate('of')) }} <span class="k-num">{{ number_format($item->qty_ordered) }}</span>@if ($item->outstanding() > 0)<small>{{ translate('outstanding') }}: <span class="k-num">{{ number_format($item->outstanding()) }}</span></small>@else<small><x-k.icon name="check" :size="14" />{{ translate('complete') }}</small>@endif</p>
                        <span class="k-checked__bar" aria-hidden="true"><i style="--k-part:{{ $item->qty_ordered > 0 ? round($item->qty_received / $item->qty_ordered, 4) : 0 }}"></i></span>
                    </div>
                    <div class="k-checked__money">
                        <b>{{ amountWithCode(amount: $item->line_total, currencyCode: $order->currency) }}</b>
                        <small>{{ translate('one_costs') }} {{ amountWithCode(amount: $item->unit_cost, currencyCode: $order->currency) }}</small>
                    </div>
                    @if ($order->canReceive())
                        @if ($item->outstanding() > 0)
                            <form class="k-checked__take" action="{{ route('admin.marketplace.purchase-orders.receive', $order->id) }}" method="post">
                                @csrf
                                <input type="hidden" name="item_id" value="{{ $item->id }}">
                                @include('admin-views.marketplace.partials.supply._which-kind', ['kinds' => $one['kinds'] ?? [], 'known' => $item->variant])
                                <input type="number" name="qty" class="form-control" min="1" max="{{ $item->outstanding() }}" value="{{ $item->outstanding() }}" inputmode="numeric" aria-label="{{ translate('how_many_came') }}">
                                @if ($follows)
                                    <input type="text" name="batch_number" class="form-control" maxlength="120" dir="ltr" placeholder="{{ translate('batch_number') }}" aria-label="{{ translate('batch_number') }}">
                                    <input type="date" name="expiry_date" class="form-control" aria-label="{{ translate('expiry_date') }}" title="{{ translate('expiry_date') }}">
                                    @if ($warehouses->count() > 1)
                                        <select name="warehouse_id" class="form-control" aria-label="{{ translate('warehouse') }}">
                                            @foreach ($warehouses as $warehouseId => $name)<option value="{{ $warehouseId }}">{{ $name }}</option>@endforeach
                                        </select>
                                    @endif
                                @endif
                                <button class="k-btn k-btn--secondary">{{ translate('they_came') }}</button>
                            </form>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
        <p class="k-lading__sum"><span>{{ translate('total') }}</span><b>{{ amountWithCode(amount: $order->total, currencyCode: $order->currency) }}</b>@if (blank($order->currency))<small>{{ translate('currency') }}: {{ translate('not_said') }}</small>@endif</p>
        @if ($order->notes)<p class="k-lading__note"><b>{{ translate('notes') }}</b><bdi>{{ $order->notes }}</bdi></p>@endif
        @include('admin-views.odoo.matching._papers', ['type' => 'purchase_order', 'record' => $order->id])
    </div>
@endsection
