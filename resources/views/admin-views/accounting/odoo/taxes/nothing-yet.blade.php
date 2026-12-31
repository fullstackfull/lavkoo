@extends('layouts.admin.app')

@section('title', translate('tax_of_odoo'))

@section('content')
    <x-k.area name="odoo-taxes" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_of_odoo')" />
        <section class="k-pane k-night k-stage k-tax" aria-labelledby="k-tax-name">
            <x-k.scene name="rings_apart" :height="150" />
            <div>
                <h2 id="k-tax-name">{{ translate($isReady ? 'tax_no_company_yet' : 'tax_tables_are_not_there') }}</h2>
                <p>{{ translate($isReady ? 'tax_no_company_yet_help' : 'tax_tables_are_not_there_help') }}</p>
            </div>
        </section>
        <p class="k-tax__note">{{ translate('tax_changes_no_price') }}</p>
    </div>
@endsection
