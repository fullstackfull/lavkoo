@extends('layouts.admin.app')

@section('title', translate('odoo_trade_title'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_trade_title')" :back="route('admin.accounting.odoo.index')" />
        <x-k.empty scene="rings_apart" :title="translate('odoo_trade_not_open')" :text="translate('odoo_trade_not_open_help')" />
    </div>
@endsection
