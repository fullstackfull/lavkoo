@extends('layouts.admin.app')

@section('title', translate('inventory_adjustments'))

@php
    $kinds = ['adjustment', 'receipt', 'sale', 'return', 'transfer'];
    $chosenDirection = old('direction', 'decrease');
    $chosenReason = old('reason', $reasons[0]);
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('inventory_adjustments')" :subtitle="translate('what_was_counted_and_what_was_put_right_with_its_reason')" />

        <form class="k-pane k-recount" action="{{ route('admin.marketplace.inventory-adjustments.adjust') }}" method="post" data-k-recount data-stock="{{ $product?->current_stock }}">
            @csrf
            <div class="k-recount__ask">
                <x-k.field :label="translate('which_product')" for="count-product" required :error="$errors->first('product_id')">
                    @include('admin-views.marketplace.partials.supply._find', ['id' => 'count-product', 'value' => old('product_id', $productId), 'known' => $product ? $goods[$product->id] ?? null : null, 'required' => true])
                </x-k.field>
                @if ($product && count($goods[$product->id]['kinds'] ?? []) > 1)
                    <x-k.field :label="translate('kind_of_it')" for="count-kind" required :error="$errors->first('variant')">
                        @include('admin-views.marketplace.partials.supply._which-kind', ['kinds' => $goods[$product->id]['kinds'], 'id' => 'count-kind'])
                    </x-k.field>
                @endif
                <div class="k-recount__two">
                    <x-k.field :label="translate('Direction')" for="count-direction" name="count-direction-name">
                        <x-k.choose for="count-direction" look="words" :label="translate('Direction')">
                            <x-k.choice value="increase" :chosen="$chosenDirection === 'increase'"><x-k.icon name="plus" :size="15" />{{ translate('increase') }}</x-k.choice>
                            <x-k.choice value="decrease" :chosen="$chosenDirection === 'decrease'"><x-k.icon name="minus" :size="15" />{{ translate('decrease') }}</x-k.choice>
                        </x-k.choose>
                        <select name="direction" id="count-direction" class="form-control">
                            <option value="increase" @selected($chosenDirection === 'increase')>{{ translate('increase') }}</option>
                            <option value="decrease" @selected($chosenDirection === 'decrease')>{{ translate('decrease') }}</option>
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('by_how_many')" for="count-quantity" required :error="$errors->first('quantity')">
                        <input type="number" name="quantity" id="count-quantity" class="form-control" min="1" value="{{ old('quantity', 1) }}" required inputmode="numeric">
                    </x-k.field>
                </div>
                <x-k.field :label="translate('why')" for="count-reason" :error="$errors->first('reason')">
                    <x-k.choose for="count-reason" look="words" :label="translate('why')" class="k-recount__reasons">
                        @foreach ($reasons as $reason)<x-k.choice :value="$reason" :chosen="$chosenReason === $reason">{{ translate($reason) }}</x-k.choice>@endforeach
                    </x-k.choose>
                    <select name="reason" id="count-reason" class="form-control">
                        @foreach ($reasons as $r)<option value="{{ $r }}" @selected($chosenReason === $r)>{{ translate($r) }}</option>@endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('note')" for="count-note" :hint="translate('it_stays_in_the_book_beside_the_change')" :error="$errors->first('note')">
                    <input type="text" name="note" id="count-note" class="form-control" maxlength="512" value="{{ old('note') }}">
                </x-k.field>
                <button class="k-btn k-btn--primary">{{ translate('write_it_into_the_book') }}</button>
            </div>
            <div class="k-recount__bottle k-night" aria-live="polite">
                <svg viewBox="0 0 150 230" width="150" height="230" aria-hidden="true">
                    <defs><clipPath id="count-glass"><path d="M22 96q0-26 28-32h50q28 6 28 32v106q0 18-18 18H40q-18 0-18-18Z" /></clipPath></defs>
                    <path class="k-recount__cap" d="M55 10h40q5 0 5 5v29H50V15q0-5 5-5Z" /><path class="k-recount__neck" d="M56 44h38v20H56Z" />
                    <g clip-path="url(#count-glass)"><rect class="k-recount__glass" x="20" y="60" width="110" height="162" /><rect class="k-recount__was" x="20" y="66" width="110" height="156" data-k-was /><rect class="k-recount__is" x="20" y="66" width="110" height="156" data-k-is /></g>
                    <path class="k-recount__edge" d="M22 96q0-26 28-32h50q28 6 28 32v106q0 18-18 18H40q-18 0-18-18Z" />
                </svg>
                <dl>
                    <div><dt>{{ translate('on_hand_now') }}</dt><dd class="k-num" data-k-now>{{ $product ? number_format($product->current_stock) : '—' }}</dd></div>
                    <div class="is-then"><dt>{{ translate('and_then') }}</dt><dd class="k-num" data-k-then>—</dd></div>
                </dl>
                <p data-k-too-much hidden>{{ translate('adjustment_would_make_stock_negative') }}</p>
            </div>
        </form>

        <section class="k-book">
            <form method="get" class="k-book__ask">
                <h2 class="k-title">{{ translate('movement_history') }}</h2>
                <div class="k-book__which">
                    <x-k.choose for="book-type" look="words" :label="translate('type')">
                        <x-k.choice value="">{{ translate('all') }}</x-k.choice>
                        @foreach ($kinds as $kind)<x-k.choice :value="$kind">{{ translate($kind) }}</x-k.choice>@endforeach
                    </x-k.choose>
                    <select name="type" id="book-type" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('type') }}">
                        <option value="">{{ translate('all_types') }}</option>
                        @foreach ($kinds as $kind)<option value="{{ $kind }}" @selected($movementType === $kind)>{{ translate($kind) }}</option>@endforeach
                    </select>
                </div>
                <div class="k-book__goods">
                    <label class="visually-hidden" for="book-product">{{ translate('product') }}</label>
                    @include('admin-views.marketplace.partials.supply._find', ['id' => 'book-product', 'value' => $productId, 'known' => $product ? $goods[$product->id] ?? null : null, 'goes' => true])
                    <button class="k-round" aria-label="{{ translate('filter') }}"><x-k.icon name="search" :size="18" /></button>
                </div>
            </form>

            @forelse ($days as $day => $entries)
                <div class="k-book__day">
                    <h3>@if ($day === now()->toDateString()){{ translate('today') }}@elseif ($day === now()->subDay()->toDateString()){{ translate('yesterday') }}@else{{ dateForItsReaders($day, 'j M Y') }}@endif</h3>
                    <ol>
                        @foreach ($entries as $movement)@include('admin-views.marketplace.partials.supply._movement')@endforeach
                    </ol>
                </div>
            @empty
                <x-k.empty scene="receipt" :title="translate('no_movements_recorded_yet')" :text="translate('every_change_of_the_stock_is_written_here_by_itself')" />
            @endforelse
            @if ($movements && $movements->hasPages()){{ $movements->links() }}@endif
        </section>
    </div>
@endsection
