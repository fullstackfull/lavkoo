@extends('layouts.admin.app')

@section('title', translate('vendor_settlements'))

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('vendor_settlements')" :subtitle="translate('every_figure_here_comes_from_the_vendor_ledger_and_nothing_is_paid_without_approval')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="offcanvas" data-bs-target="#payment-terms-drawer" aria-controls="payment-terms-drawer">
                    <x-k.icon name="file-text" :size="16" />{{ translate('payment_terms') }}
                </button>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.marketplace.settlements.partials._chain')

        @include('admin-views.marketplace.settlements.partials._bank-file')

        @if ($settlements->isEmpty())
            <x-k.empty scene="receipt" :title="translate('no_settlements_yet')"
                       :text="$status ? translate('no_settlement_stands_here_now_look_at_another_step') : translate('a_statement_is_drawn_for_every_shop_whose_money_is_free_to_be_paid')">
                @if ($status)
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.settlements.index') }}">{{ translate('all_settlements') }}</a></x-slot:action>
                @endif
            </x-k.empty>
        @else
            @include('admin-views.marketplace.settlements.partials._statements')
        @endif

        @include('admin-views.marketplace.settlements.partials._terms')
    </div>
@endsection
