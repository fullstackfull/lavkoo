@extends('layouts.admin.app')

@section('title', translate('tax_of_odoo'))

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_of_odoo')" />
        <x-k.empty scene="rings_apart" :title="translate($isReady ? 'tax_no_company_yet' : 'tax_tables_are_not_there')" :text="translate($isReady ? 'tax_no_company_yet_help' : 'tax_tables_are_not_there_help')" />
    </div>
@endsection
