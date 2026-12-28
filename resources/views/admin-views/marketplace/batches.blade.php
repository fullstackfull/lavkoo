@extends('layouts.admin.app')

@section('title', translate('batches_and_expiry'))

@php
    $names = ['past' => translate('their_day_has_passed'), 'soon' => translate('their_day_comes_soon'), 'later' => translate('there_is_time'), 'no_day' => translate('without_a_day'), 'used_up' => translate('used_up')];
    $said = ['past' => translate('take_them_off_the_shelf'), 'soon' => translate('within_days') . ': ' . $horizon];
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('batches_and_expiry')" :subtitle="translate('batches_track_expiry_they_do_not_change_sellable_stock')">
            <x-slot:actions>
                <button type="button" class="k-btn k-btn--primary" data-bs-toggle="offcanvas" data-bs-target="#new-batch" aria-controls="new-batch"><x-k.icon name="plus" :size="16" />{{ translate('record_a_batch') }}</button>
            </x-slot:actions>
        </x-k.page-header>

        <form method="get" class="k-sieve">
            <div class="k-sieve__which">
                <x-k.choose for="batch-filter" look="words" :label="translate('which_batches')">
                    <x-k.choice value="all">{{ translate('all') }}</x-k.choice>
                    <x-k.choice value="expired">{{ translate('expired') }}: <span class="k-num">{{ number_format($expiredCount) }}</span></x-k.choice>
                    <x-k.choice value="expiring">{{ translate('expiring') }}: <span class="k-num">{{ number_format($expiringCount) }}</span></x-k.choice>
                    <x-k.choice value="active">{{ translate('still_on_the_shelf') }}</x-k.choice>
                </x-k.choose>
                <select name="filter" id="batch-filter" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('which_batches') }}">
                    @foreach (['all', 'active', 'expiring', 'expired'] as $f)<option value="{{ $f }}" @selected($filter === $f)>{{ translate($f) }}</option>@endforeach
                </select>
            </div>
            <div class="k-sieve__goods">
                <label class="visually-hidden" for="batch-of">{{ translate('product') }}</label>
                @include('admin-views.marketplace.partials.supply._find', ['id' => 'batch-of', 'value' => $productId, 'known' => $goods[$productId] ?? null, 'goes' => true])
                <button class="k-round" aria-label="{{ translate('filter') }}"><x-k.icon name="search" :size="18" /></button>
            </div>
        </form>

        <div class="k-shelves">
        @forelse ($shelves as $shelf => $standing)
            <section @class(['k-shelf-of', 'is-' . $shelf, 'is-short' => $standing->count() < 3, 'k-pane k-night' => $shelf === 'past'])>
                <h2>{{ $names[$shelf] }}@isset($said[$shelf])<small>{{ $said[$shelf] }}</small>@endisset</h2>
                <ul>@foreach ($standing as $b)@include('admin-views.marketplace.partials.supply._batch')@endforeach</ul>
            </section>
        @empty
            <x-k.empty scene="bottle_full" :title="translate($productId || $filter !== 'all' ? 'no_batch_is_like_this' : 'no_batches_yet')" :text="translate('write_down_the_day_a_delivery_expires_and_it_stands_here_in_its_place')">
                @if ($productId || $filter !== 'all')
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('admin.marketplace.batches.index') }}">{{ translate('show_all') }}</a></x-slot:action>
                @endif
            </x-k.empty>
        @endforelse
        </div>
        @if ($paginator && $paginator->hasPages()){{ $paginator->links() }}@endif
    </div>

    <div class="offcanvas offcanvas-end" tabindex="-1" id="new-batch" aria-labelledby="new-batch-title" @if ($errors->any()) data-k-sent-back @endif>
        <div class="offcanvas-header">
            <h2 class="offcanvas-title" id="new-batch-title">{{ translate('record_a_batch') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('close') }}"></button>
        </div>
        <form class="offcanvas-body k-newone" action="{{ route('admin.marketplace.batches.store') }}" method="post">
            @csrf
            <x-k.field :label="translate('which_product')" for="new-batch-product" required :error="$errors->first('product_id')">
                @include('admin-views.marketplace.partials.supply._find', ['id' => 'new-batch-product', 'value' => old('product_id', $productId), 'known' => $goods[old('product_id', $productId)] ?? null, 'required' => true])
            </x-k.field>
            <x-k.field :label="translate('expiry_date')" for="new-batch-day" name="new-batch-day-name" :hint="translate('as_it_is_printed_on_the_box')" :error="$errors->first('expiry_date')">
                <label class="k-day k-day--field"><b class="k-day__said">{{ translate('choose_a_day') }}</b><x-k.icon name="calendar" :size="16" /><input type="date" name="expiry_date" id="new-batch-day" value="{{ old('expiry_date') }}" aria-label="{{ translate('expiry_date') }}"></label>
            </x-k.field>
            <div class="k-newone__two">
                <x-k.field :label="translate('quantity')" for="new-batch-quantity" required :error="$errors->first('quantity')">
                    <input type="number" name="quantity" id="new-batch-quantity" class="form-control" min="0" value="{{ old('quantity', 0) }}" required inputmode="numeric">
                </x-k.field>
                <x-k.field :label="translate('batch_number')" for="new-batch-number" :error="$errors->first('batch_number')">
                    <input type="text" name="batch_number" id="new-batch-number" class="form-control" maxlength="120" value="{{ old('batch_number') }}" dir="ltr">
                </x-k.field>
            </div>
            <x-k.field :label="translate('note')" for="new-batch-note" :error="$errors->first('note')">
                <input type="text" name="note" id="new-batch-note" class="form-control" maxlength="512" value="{{ old('note') }}">
            </x-k.field>
            <button class="k-btn k-btn--primary">{{ translate('put_it_on_the_shelf') }}</button>
        </form>
    </div>
@endsection
