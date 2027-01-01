@extends('layouts.admin.app')

@section('title', translate('settlement') . ' ' . $settlement->reference)

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="$settlement->reference" :subtitle="translate('settlement')"
                         :back="route('admin.marketplace.settlements.index')" :backLabel="translate('back_to_settlements')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.ledger', $settlement->seller_id) }}"><x-k.icon name="file-text" :size="16" />{{ translate('vendor_ledger') }}</a>
            </x-slot:actions>
        </x-k.page-header>
        <div class="k-statement">
            @include('admin-views.marketplace.settlements.partials._paper')
            @include('admin-views.marketplace.settlements.partials._steps')
        </div>
        @includeWhen($invoicesCommission, 'admin-views.marketplace.settlements.partials._commission-invoice')
        @include('admin-views.marketplace.settlements.partials._claimed')
        @include('admin-views.odoo.matching._papers', ['type' => 'vendor_settlement', 'record' => $settlement->id])
    </div>
@endsection
