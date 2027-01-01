@extends('layouts.admin.app')

@section('title', translate('m5azn_products'))

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('m5azn_products')" :subtitle="translate('m5azn_products_subtitle')" :back="$page->url('admin.fulfillment-providers.show', ['m5azn'])">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="settings" :href="$page->url('admin.fulfillment-providers.show', ['m5azn'])">{{ translate('settings') }}</x-k.button>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.sync', ['m5azn', 'products']) }}">@csrf
                    <button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="refresh" :size="17" />{{ translate('sync_products_now') }}</button></form>
                <form method="POST" action="{{ $page->url('admin.fulfillment-providers.m5azn.import-all') }}">@csrf
                    <button class="k-btn k-btn--primary" type="submit" @disabled(!$catalogMapVerified || !$config->bool('import_enabled'))><x-k.icon name="download" :size="17" />{{ translate('import_all_pending') }}</button></form>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.fulfillment.partials._account-choice', ['route' => 'admin.fulfillment-providers.m5azn.products'])
        @unless ($catalogMapVerified)
            <p class="k-can"><x-k.icon name="search" :size="20" /><span>{{ translate('m5azn_catalog_map_unverified') }}
                <a href="{{ $page->url('admin.fulfillment-providers.show', ['m5azn']) }}#field-maps">{{ translate('verify_field_map') }}</a></span></p>
        @endunless

        @include('admin-views.fulfillment.partials._supplied-products', [
            'listAt' => static fn (array $with): string => $page->url('admin.fulfillment-providers.m5azn.products', $with),
            'takeAt' => static fn (int $item): string => $page->url('admin.fulfillment-providers.m5azn.import', [$item]),
        ])
    </div>
@endsection
