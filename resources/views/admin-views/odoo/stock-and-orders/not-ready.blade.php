@extends('layouts.admin.app')

@section('title', translate('stock_and_orders_with_odoo'))

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('stock_and_orders_with_odoo')" />
        <x-k.empty scene="rings_apart" :title="translate('this_part_is_not_installed_yet')" :text="translate('this_part_is_not_installed_yet_help')" />
    </div>
@endsection
