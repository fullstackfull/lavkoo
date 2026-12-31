@extends('layouts.admin.app')

@section('title', translate('fulfilment'))

@php
    $stations = ['pending' => ['waits_on_the_table', 'hourglass'], 'picking' => ['being_gathered', 'scan'], 'packed' => ['packed_up', 'catalog'], 'ready' => ['waits_for_the_driver', 'truck']];
    $does = ['picking' => 'start_gathering', 'packed' => 'it_is_packed', 'ready' => 'it_is_ready', 'shipped' => 'it_has_left'];
    $states = [...array_map(static fn (array $station): string => $station[0], $stations), 'shipped' => 'it_left', 'canceled' => 'it_was_stopped'];
    $byStatus = $fulfillments->groupBy('status');
    $gone = $fulfillments->whereIn('status', ['shipped', 'canceled']);
    $onTheTable = $fulfillments->count() - $gone->count();
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('fulfilment')" :subtitle="translate($ordersFollow ? 'an_order_goes_out_with_its_last_parcel' : 'pick_pack_and_ship_orders_this_does_not_change_the_order_status')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-parcel" aria-controls="new-parcel"><x-k.icon name="plus" :size="16" />{{ translate('put_an_order_on_the_table') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        <form method="get" class="k-sieve">
            <div class="k-sieve__which">
                <x-k.choose for="parcel-status" look="words" :label="translate('which_parcels')">
                    <x-k.choice value="">{{ translate('all') }}</x-k.choice>
                    @foreach ($states as $state => $word)<x-k.choice :value="$state">{{ translate($word) }}</x-k.choice>@endforeach
                </x-k.choose>
                <select name="status" id="parcel-status" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('which_parcels') }}">
                    <option value="">{{ translate('all_statuses') }}</option>
                    @foreach ($states as $state => $word)<option value="{{ $state }}" @selected($status === $state)>{{ translate($word) }}</option>@endforeach
                </select>
            </div>
        </form>

        @if ($fulfillments->isEmpty())
            <x-k.empty scene="parcel_pack" :title="translate($status ? 'no_parcel_stands_here' : 'the_table_is_empty')" :text="translate('put_an_order_on_the_table_and_take_it_from_station_to_station')" />
        @endif

        @if ($onTheTable)
            <section class="k-pane k-night k-stage k-bench-of" aria-label="{{ translate('fulfilment_queue') }}">
                <ol>
                    @foreach ($stations as $station => [$word, $icon])
                        @continue($status && $status !== $station)
                        @php $here = $byStatus[$station] ?? collect(); @endphp
                        <li @class(['is-busy' => $here->isNotEmpty()])>
                            <h2><x-k.icon :name="$icon" :size="20" /><span>{{ translate($word) }}</span><b class="k-num">{{ $here->count() }}</b></h2>
                            <ul>@foreach ($here as $f)@include('admin-views.marketplace.partials.supply._parcel')@endforeach</ul>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        @if ($gone->isNotEmpty())
            <section class="k-left">
                <h2 class="k-title">{{ translate('left_the_table') }}</h2>
                <ul>
                    @foreach ($gone as $f)
                        <li @class(['is-stopped' => $f->status === 'canceled'])>
                            <x-k.icon :name="$f->status === 'shipped' ? 'truck' : 'close'" :size="19" />
                            <span><b>{{ translate('order') }}: <span class="k-num">{{ $f->order_id }}</span></b><small class="k-num">{{ $f->reference }}</small></span>
                            <span>{{ translate($states[$f->status]) }}@if ($f->shipped_at)<small>{{ dateForItsReaders($f->shipped_at, 'j M Y') }}</small>@endif</span>
                            <span>@if ($f->tracking_number)<bdi>{{ $f->carrier }}</bdi><small class="k-num">{{ $f->tracking_number }}</small>@endif</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($paginator && $paginator->hasPages()){{ $paginator->links() }}@endif
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-parcel" aria-labelledby="new-parcel-title" @if ($errors->any()) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-parcel-title">{{ translate('put_an_order_on_the_table') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.fulfillments.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('order_id')" for="parcel-order" required :error="$errors->first('order_id')"><input type="number" name="order_id" id="parcel-order" class="form-control" min="1" required value="{{ old('order_id') }}" inputmode="numeric"></x-k.field>
            <x-k.field :label="translate('packed_in')" for="parcel-warehouse" :error="$errors->first('warehouse_id')">
                <select name="warehouse_id" id="parcel-warehouse" class="form-control">
                    <option value="">{{ translate('not_said') }}</option>
                    @foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected((string) old('warehouse_id') === (string) $w->id)>{{ $w->name }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.field :label="translate('seller_id')" for="parcel-seller" :hint="translate('only_for_the_part_of_one_shop_in_the_order')" :error="$errors->first('seller_id')"><input type="number" name="seller_id" id="parcel-seller" class="form-control" min="1" value="{{ old('seller_id') }}" inputmode="numeric"></x-k.field>
            <button class="k-btn k-btn--primary">{{ translate('put_it_on_the_table') }}</button>
        </form>
    </div>
@endsection
