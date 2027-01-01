@extends('layouts.admin.app')

@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', translate('goods_sent_by_suppliers'))

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('goods_sent_by_suppliers')" :subtitle="translate('goods_sent_by_suppliers_help')" />
        @include('admin-views.odoo.purchases._ways')

        <form method="POST" action="{{ route('admin.odoo.purchases.switches.save') }}" class="k-pane k-sheet" id="supply-switches">
            @csrf
            @foreach ($switches as $switch => $isOn)
                <x-k.line :label="SupplyWords::of($switch)" :hint="SupplyWords::of($switch . '_help')" :for="$switch" kind="switch">
                    <input class="k-switch" type="checkbox" id="{{ $switch }}" name="{{ $switch }}" value="1" @checked($isOn)>
                </x-k.line>
            @endforeach
            <x-k.save form="supply-switches"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></x-k.save>
        </form>

        @if ($switches[\App\Services\DirectSupply\Support\SupplySwitches::SOURCES])
            <x-k.pane class="k-sheeted" :title="translate('closed_books')">
                <p class="k-cost-help">{{ translate('closed_books_help') }}</p>
                <form method="POST" action="{{ route('admin.odoo.purchases.switches.close') }}" class="k-fields">
                    @csrf
                    @include('admin-views.odoo.purchases._day', ['name' => 'closed_until', 'label' => translate('closed_until'), 'isNeeded' => true])
                    @include('admin-views.odoo.purchases._company')
                    <div class="k-row"><button class="k-btn" type="submit">{{ translate('close_the_books') }}</button></div>
                </form>
                @if ($closed->isNotEmpty())
                    <x-k.facts lines :items="$closed->map(fn ($row): array => [$companies[$row->legal_entity_id] ?? translate('every_company'), dateForItsReaders($row->closed_until, 'j M Y')])->all()" />
                @endif
            </x-k.pane>
        @endif
    </div>
@endsection
