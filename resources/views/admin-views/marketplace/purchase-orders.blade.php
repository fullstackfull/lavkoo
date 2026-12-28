@extends('layouts.admin.app')

@section('title', translate('purchase_orders'))

@php
    $states = ['draft' => 'it_is_written', 'ordered' => 'it_is_ordered', 'partially_received' => 'some_of_it_came', 'received' => 'all_of_it_came', 'canceled' => 'it_was_called_off'];
    $stops = $arrivals->groupBy(static fn (array $arrival): string => $arrival['order']->expected_at?->toDateString() ?? '');
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('purchase_orders')" :subtitle="translate('what_you_ordered_from_your_suppliers_and_when_it_comes')">
            <x-slot:actions>
                <a href="{{ route('admin.marketplace.suppliers.index') }}" class="k-btn k-btn--secondary">{{ translate('suppliers') }}</a>
                <a href="{{ route('admin.marketplace.purchase-orders.create') }}" class="k-btn k-btn--primary"><x-k.icon name="plus" :size="16" />{{ translate('new_purchase_order') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @if ($arrivals->isNotEmpty())
            <section class="k-pane k-night k-stage k-coming" aria-labelledby="coming-title">
                <h2 id="coming-title">{{ translate('what_is_coming') }}</h2>
                <ol>
                    @foreach ($stops as $day => $loads)
                        <li @class(['is-late' => $loads->first()['late'], 'is-some-day' => $day === ''])>
                            <strong>@if ($day === ''){{ translate('without_a_day') }}@elseif ($day === now()->toDateString()){{ translate('today') }}@else{{ dateForItsReaders($day, 'j M') }}@endif</strong>
                            <small>@if ($loads->first()['late']){{ translate('it_should_have_come') }}@elseif ($day !== '' && $day !== now()->toDateString()){{ dateForItsReaders($day, 'l') }}@endif</small>
                            @foreach ($loads as $load)
                                <a class="k-crate" href="{{ route('admin.marketplace.purchase-orders.show', $load['order']->id) }}">
                                    <span class="k-crate__goods" aria-hidden="true">
                                        @forelse (array_slice($load['products'], 0, 3) as $product)<img src="{{ $goods[$product]['picture'] ?? '' }}" alt="" width="40" height="48" loading="lazy">@empty<x-k.icon name="catalog" :size="22" />@endforelse
                                    </span>
                                    <b><bdi>{{ $load['order']->supplier->name ?? $load['order']->reference }}</bdi></b>
                                    <span>{{ translate('pieces') }}: <b class="k-num">{{ number_format($load['pieces']) }}</b></span>
                                </a>
                            @endforeach
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        <form method="get" class="k-sieve">
            <div class="k-sieve__which">
                <x-k.choose for="order-status" look="words" :label="translate('which_orders')">
                    <x-k.choice value="">{{ translate('all') }}</x-k.choice>
                    @foreach ($states as $state => $word)<x-k.choice :value="$state">{{ translate($word) }}</x-k.choice>@endforeach
                </x-k.choose>
                <select name="status" id="order-status" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('which_orders') }}">
                    <option value="">{{ translate('all_statuses') }}</option>
                    @foreach ($states as $state => $word)<option value="{{ $state }}" @selected($status === $state)>{{ translate($word) }}</option>@endforeach
                </select>
            </div>
        </form>

        @forelse ($orders as $o)
            @if ($loop->first)<ul class="k-sheets">@endif
            <li @class(['k-sheet-of', 'is-off' => $o->status === 'canceled'])>
                <a class="k-sheet-of__name" href="{{ route('admin.marketplace.purchase-orders.show', $o->id) }}"><b><bdi>{{ $o->supplier->name ?? translate('supplier') }}</bdi></b><small class="k-num">{{ $o->reference }}</small></a>
                @include('admin-views.marketplace.partials.supply._paper-road')
                <span class="k-sheet-of__when">@if ($o->expected_at && ! in_array($o->status, ['received', 'canceled'], true))<small>{{ translate('expected_on') }}</small>{{ dateForItsReaders($o->expected_at, 'j M Y') }}@elseif ($o->received_at)<small>{{ translate('it_came_on') }}</small>{{ dateForItsReaders($o->received_at, 'j M Y') }}@endif</span>
                <span class="k-sheet-of__sum"><small>{{ translate('total') }}</small>{{ amountWithCode(amount: $o->total, currencyCode: $o->currency) }}@if (blank($o->currency))<small>{{ translate('currency') }}: {{ translate('not_said') }}</small>@endif</span>
            </li>
            @if ($loop->last)</ul>@endif
        @empty
            <x-k.empty scene="receipt" :title="translate($status ? 'no_order_stands_here' : 'no_purchase_orders_yet')" :text="translate($status ? 'choose_another_place_on_the_road' : 'write_down_what_you_need_and_from_whom')">
                <x-slot:action><a href="{{ route('admin.marketplace.purchase-orders.' . ($status ? 'index' : 'create')) }}" class="k-btn k-btn--secondary">{{ translate($status ? 'show_all' : 'new_purchase_order') }}</a></x-slot:action>
            </x-k.empty>
        @endforelse
        @if ($paginator && $paginator->hasPages()){{ $paginator->links() }}@endif
    </div>
@endsection
