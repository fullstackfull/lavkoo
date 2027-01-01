@extends('layouts.admin.app')

@section('title', translate('stock_and_orders_with_odoo'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('stock_and_orders_with_odoo')" :subtitle="translate('stock_and_orders_with_odoo_help')" />
        @include('admin-views.odoo.stock-and-orders._ways')

        @if ($scopes->isEmpty())
            <x-k.empty scene="rings_apart" :title="translate('no_connection_with_odoo_yet')" :text="translate('no_connection_with_odoo_yet_help')">
                <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.accounting.odoo.index') }}">{{ translate('the_connection') }}</a></x-slot:action>
            </x-k.empty>
        @elseif ($shelves->isEmpty())
            <x-k.empty scene="parcel" :title="translate('no_shelf_of_the_store_yet')" :text="translate('no_shelf_of_the_store_yet_help')" />
        @else
            <div class="k-plates">
                @foreach ($shelves as ['location' => $location, 'place' => $place, 'products' => $products, 'late' => $late, 'held' => $held])
                    @php $isOpen = (bool) $place?->isOpen(); @endphp
                    <x-k.plate :name="$location->name" :lit="$isOpen" :level="2" :note="$isOpen ? translate('odoo_counts_this_shelf') : translate('the_store_counts_this_shelf')">
                        <x-slot:face><x-k.scene :name="$isOpen ? 'rings' : 'rings_apart'" :height="76" /></x-slot:face>
                        @if ($isOpen)
                            <x-k.facts lines :items="[[translate('products'), $products], [translate('kept_for_customers_who_are_paying'), $held]]" />
                            @if ($late > 0)<x-k.badge tone="danger">{{ translate('figures_that_are_too_old') }}: <span class="k-num">{{ $late }}</span></x-k.badge>@endif
                        @elseif ($place !== null)
                            <x-k.badge tone="warning">{{ translate('prepared_and_not_open') }}</x-k.badge>
                        @endif
                        <a class="k-btn k-btn--secondary" href="{{ route('admin.odoo.stock-and-orders.shelf', $location->id) }}">{{ translate('open') }}</a>
                    </x-k.plate>
                @endforeach
            </div>
        @endif
    </div>
@endsection
