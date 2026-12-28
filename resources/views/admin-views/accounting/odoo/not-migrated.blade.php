@extends('layouts.admin.app')

@section('title', translate('Odoo_Accounting'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Odoo_Accounting')" />
        <section class="k-pane k-night k-stage k-books is-apart" aria-labelledby="k-books-name">
            <div class="k-books__pair"><x-k.scene name="rings_apart" :height="150" /></div>
            <h2 id="k-books-name">{{ translate('odoo_migration_not_run') }}</h2>
            <p>{{ translate('odoo_migration_not_run_help') }}</p>
            <div class="k-copy"><span class="k-copy__name">{{ translate('the_first_step') }}</span><code id="odoo-first-step" dir="ltr">php artisan migrate --path=database/migrations/{{ $migration }}.php</code><button type="button" class="k-btn k-btn--secondary k-btn--sm copy-to-clipboard" data-id="#odoo-first-step"><x-k.icon name="copy" :size="15" />{{ translate('copy') }}</button></div>
        </section>
        <p class="k-books__note">{{ translate('odoo_accounting_subtitle') }}</p>
    </div>
@endsection
