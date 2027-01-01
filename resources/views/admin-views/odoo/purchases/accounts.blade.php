@extends('layouts.admin.app')

@section('title', translate('accounts_of_suppliers'))

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('accounts_of_suppliers')" :subtitle="translate('accounts_of_suppliers_help')" />
        @include('admin-views.odoo.purchases._ways')

        @forelse ($accounts as $account)
            <x-k.pane :title="$account['supplier']->name" :href="route('admin.odoo.purchases.accounts.show', $account['supplier']->id)">
                @foreach ($account['balances'] as $balance)
                    @include('admin-views.odoo.purchases._balance')
                @endforeach
            </x-k.pane>
        @empty
            <x-k.empty scene="receipt" :title="translate('no_accounts_of_suppliers')" :text="translate('no_accounts_of_suppliers_help')" />
        @endforelse

        @if ($suppliers->isNotEmpty())
            <x-k.pane class="k-sheeted" :title="translate('open_the_account_of_a_supplier')">
                <div class="k-row">@foreach ($suppliers as $supplier)<a class="k-btn k-btn--sm" href="{{ route('admin.odoo.purchases.accounts.show', $supplier->id) }}">{{ $supplier->name }}</a>@endforeach</div>
            </x-k.pane>
        @endif
    </div>
@endsection
