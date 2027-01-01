@extends('layouts.admin.app')

@section('title', translate('how_sales_are_told'))

@php
    $choices = static fn (string $field): mixed => old($field, $values[$field]);
    $missingWords = ['confirm_when' => 'when_a_sale_is_confirmed_in_odoo', 'unrecorded_tax' => 'a_sale_without_a_recorded_tax', 'discount_product_id' => 'service_for_discounts', 'shipping_product_id' => 'service_for_delivery'];
@endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('how_sales_are_told')" :subtitle="translate('how_sales_are_told_help')" />
        @include('admin-views.odoo.stock-and-orders._ways')

        @if ($scopes->isEmpty())
            <x-k.empty scene="rings_apart" :title="translate('no_connection_with_odoo_yet')" :text="translate('no_connection_with_odoo_yet_help')" />
        @else
            @include('admin-views.odoo.stock-and-orders._scope', ['page' => route('admin.odoo.stock-and-orders.sales')])
            @if ($missing !== [])
                <x-k.word tone="warning">{{ translate('still_to_be_decided') }}: {{ implode('، ', array_map(fn (string $name): string => translate($missingWords[$name]), $missing)) }}</x-k.word>
            @endif
            @error('version')<x-k.word tone="danger">{{ $message }}</x-k.word>@enderror
            <form method="POST" action="{{ route('admin.odoo.stock-and-orders.sales.save') }}" class="k-sheet" id="sale-settings">
                @csrf
                <input type="hidden" name="scope" value="{{ $chosen }}">
                <input type="hidden" name="version" value="{{ $version }}">

                <x-k.part :title="translate('the_life_of_a_sale')" :lead="translate('the_life_of_a_sale_help')">
                    <x-k.line :label="translate('when_a_sale_is_confirmed_in_odoo')" for="confirm_when" :hint="translate('when_a_sale_is_confirmed_in_odoo_help')">
                        <select class="k-select" id="confirm_when" name="confirm_when"><option value="">{{ translate('not_decided') }}</option>@foreach (['never' => 'a_person_confirms_it_there', 'placed' => 'as_soon_as_it_is_placed', 'paid' => 'once_it_is_paid'] as $choice => $word)<option value="{{ $choice }}" @selected($choices('confirm_when') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                    </x-k.line>
                    <x-k.line :label="translate('a_confirmed_sale_is_changed_here')" for="change_confirmed">
                        <select class="k-select" id="change_confirmed" name="change_confirmed"><option value="">{{ translate('not_decided') }}</option>@foreach (['aside' => 'a_person_decides', 'again' => 'cancel_it_there_and_write_it_again'] as $choice => $word)<option value="{{ $choice }}" @selected($choices('change_confirmed') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                    </x-k.line>
                    <x-k.line :label="translate('a_confirmed_sale_is_cancelled_here')" for="cancel_confirmed">
                        <select class="k-select" id="cancel_confirmed" name="cancel_confirmed"><option value="">{{ translate('not_decided') }}</option>@foreach (['aside' => 'a_person_decides', 'cancel' => 'cancel_it_there_too'] as $choice => $word)<option value="{{ $choice }}" @selected($choices('cancel_confirmed') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                    </x-k.line>
                </x-k.part>

                <x-k.part :title="translate('which_other_sales_are_told')" :lead="translate('which_other_sales_are_told_help')">
                    @foreach (['tells_seller' => 'sales_of_sellers', 'tells_till' => 'sales_at_the_till', 'tells_marketplace' => 'sales_on_marketplaces'] as $field => $word)
                        <x-k.line :label="translate($word)" :for="$field" kind="switch"><input class="k-switch" type="checkbox" id="{{ $field }}" name="{{ $field }}" value="1" @checked($choices($field))></x-k.line>
                    @endforeach
                </x-k.part>

                <x-k.part :title="translate('amounts_of_a_sale')" :lead="translate('amounts_of_a_sale_help')">
                    <x-k.line :label="translate('service_for_discounts')" for="discount_product_id" :hint="translate('service_for_discounts_help')">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'discount_product_id', 'options' => $names['services'], 'value' => $values['discount_product_id']])</x-k.line>
                    <x-k.line :label="translate('service_for_delivery')" for="shipping_product_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'shipping_product_id', 'options' => $names['services'], 'value' => $values['shipping_product_id']])</x-k.line>
                    <x-k.line :label="translate('a_sale_without_a_recorded_tax')" for="unrecorded_tax" :hint="translate('a_sale_without_a_recorded_tax_help')">
                        <select class="k-select" id="unrecorded_tax" name="unrecorded_tax"><option value="">{{ translate('not_decided') }}</option>@foreach (['hold' => 'a_person_decides', 'none' => 'tell_it_without_a_tax', 'number' => 'tell_it_with_this_tax'] as $choice => $word)<option value="{{ $choice }}" @selected($choices('unrecorded_tax') === $choice)>{{ translate($word) }}</option>@endforeach</select>
                    </x-k.line>
                    <div data-k-when="unrecorded_tax=number">
                        <x-k.line :label="translate('number_of_the_tax_in_odoo')" for="unrecorded_tax_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'unrecorded_tax_id', 'options' => [], 'value' => $values['unrecorded_tax_id']])</x-k.line>
                    </div>
                    <x-k.line :label="translate('how_far_the_totals_may_differ')" for="total_may_differ" :hint="translate('how_far_the_totals_may_differ_help')">
                        <input class="k-input" type="number" min="0" max="1" step="0.001" dir="ltr" id="total_may_differ" name="total_may_differ" value="{{ $choices('total_may_differ') }}">
                        @error('total_may_differ')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                    </x-k.line>
                </x-k.part>

                <x-k.part :title="translate('where_a_sale_is_written')">
                    <x-k.line :label="translate('contact_for_guests')" for="guest_partner_id" :hint="translate('contact_for_guests_help')">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'guest_partner_id', 'options' => [], 'value' => $values['guest_partner_id']])</x-k.line>
                    <x-k.line :label="translate('contact_for_marketplaces')" for="channel_partner_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'channel_partner_id', 'options' => [], 'value' => $values['channel_partner_id']])</x-k.line>
                    <x-k.line :label="translate('warehouse_in_odoo')" for="warehouse_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'warehouse_id', 'options' => $names['warehouses'], 'value' => $values['warehouse_id']])</x-k.line>
                    <x-k.line :label="translate('price_list_in_odoo')" for="pricelist_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'pricelist_id', 'options' => $names['price_lists'], 'value' => $values['pricelist_id']])</x-k.line>
                    <x-k.line :label="translate('sales_team_in_odoo')" for="team_id">@include('admin-views.odoo.stock-and-orders._named', ['name' => 'team_id', 'options' => $names['teams'], 'value' => $values['team_id']])</x-k.line>
                </x-k.part>

                <x-k.part :title="translate('sales_that_begin_in_odoo')" :lead="translate('sales_that_begin_in_odoo_help')">
                    <x-k.line :label="translate('field_with_the_mark')" for="mark_field" :hint="translate('field_with_the_mark_help')">
                        <input class="k-input" dir="ltr" maxlength="61" id="mark_field" name="mark_field" value="{{ $choices('mark_field') }}" placeholder="x_shop">
                        @error('mark_field')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                    </x-k.line>
                    <x-k.line :label="translate('mark_of_this_shop')" for="mark_value">
                        <input class="k-input" dir="ltr" maxlength="100" id="mark_value" name="mark_value" value="{{ $choices('mark_value') }}">
                        @error('mark_value')<span class="k-field__error" role="alert">{{ $message }}</span>@enderror
                    </x-k.line>
                    <x-k.line :label="translate('make_orders_of_marked_sales')" for="makes_orders" kind="switch" :hint="translate('make_orders_of_marked_sales_help')"><input class="k-switch" type="checkbox" id="makes_orders" name="makes_orders" value="1" @checked($choices('makes_orders'))></x-k.line>
                </x-k.part>
                <x-k.save form="sale-settings"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></x-k.save>
            </form>
        @endif
    </div>
@endsection
