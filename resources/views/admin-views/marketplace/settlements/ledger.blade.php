@extends('layouts.admin.app')

@section('title', translate('vendor_ledger') . ' #' . $sellerId)

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('vendor_ledger')" :subtitle="translate('every_financial_event_for_this_vendor_as_an_immutable_entry')"
                         :back="route('admin.marketplace.settlements.index')" :backLabel="translate('back_to_settlements')">
            <x-slot:actions>@include('admin-views.marketplace.partials._shop', ['id' => $sellerId])</x-slot:actions>
        </x-k.page-header>
        @include('admin-views.marketplace.settlements.partials._account')
        @includeWhen($days !== null, 'admin-views.marketplace.settlements.partials._days')
        @include('admin-views.marketplace.settlements.partials._book')
    </div>
@endsection
