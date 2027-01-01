@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', translate('bills_of_suppliers'))

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('bills_of_suppliers')" :subtitle="translate('bills_of_suppliers_help')">
            <x-slot:actions><a class="k-btn k-btn--primary" href="{{ route('admin.odoo.purchases.bills.create') }}"><x-k.icon name="plus" :size="16" />{{ translate('add_a_bill') }}</a></x-slot:actions>
        </x-k.page-header>
        @include('admin-views.odoo.purchases._ways')

        <form method="GET" class="k-pane k-cost-ask is-line">
            <select class="k-select" name="supplier_id" aria-label="{{ translate('supplier') }}"><option value="">{{ translate('every_supplier') }}</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected($supplierId === $supplier->id)>{{ $supplier->name }}</option>@endforeach</select>
            <select class="k-select" name="status" aria-label="{{ translate('state') }}"><option value="">{{ translate('every_state') }}</option>@foreach ($statuses as $one)<option value="{{ $one }}" @selected($status === $one)>{{ CostLabels::of('invoice_status', $one) }}</option>@endforeach</select>
            <button class="k-btn" type="submit">{{ translate('Filter') }}</button>
        </form>

        @if ($bills->isEmpty())
            <x-k.empty scene="receipt" :title="translate('no_bills_of_suppliers')" :text="translate('no_bills_of_suppliers_help')" />
        @else
            <ol class="k-post">
                @foreach ($bills as $bill)
                    <li class="is-{{ $bill->invoice->status }}">
                        <div class="k-post__sheet">
                            <a href="{{ route('admin.odoo.purchases.bills.show', $bill->invoice_id) }}"><bdi>{{ $bill->invoice->invoice_number }}</bdi></a>
                            <span class="k-post__state">{{ CostLabels::of('invoice_status', $bill->invoice->status) }}</span>
                            <strong class="k-num">{{ CostFormat::amount($bill->invoice->total, $bill->invoice->currency) }}</strong>
                        </div>
                        <div class="k-post__cover">
                            <h2><bdi>{{ $bill->supplier?->name }}</bdi></h2>
                            <p><span>{{ SupplyWords::of('supplier_' . $bill->kind) }}</span> <time datetime="{{ $bill->invoice->invoice_date->toDateString() }}">{{ dateForItsReaders($bill->invoice->invoice_date, 'j M Y') }}</time></p>
                            @if ($bill->due_on)<p>{{ translate('pay_until') }}: {{ dateForItsReaders($bill->due_on, 'j M Y') }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
            @if ($bills->hasPages())<footer class="k-book__foot">{{ $bills->links() }}</footer>@endif
        @endif
    </div>
@endsection
