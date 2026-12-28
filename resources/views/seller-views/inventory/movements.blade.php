@extends('layouts.seller.app')

@section('title', translate('nav_movements'))

@php
    $typeUrl = fn ($type) => request()->fullUrlWithQuery(['type' => $type, 'page' => null]);
    $kinds = ['adjustment' => 'was_corrected', 'receipt' => 'came_in', 'sale' => 'was_sold', 'return' => 'came_back_to_the_stock', 'transfer' => 'changed_its_place'];
    $days = $movements->getCollection()->groupBy(fn ($movement) => $movement->created_at?->toDateString() ?? '');
    $most = max(1, (int) $movements->getCollection()->max(fn ($movement) => abs((int) $movement->qty_change)));
    $only = request('product_id') ? $movements->first()?->product : null;
@endphp

@section('content')
    <div class="k-moved">
        <x-k.page-header :title="translate('nav_movements')" :subtitle="$only?->getRawOriginal('name')" :back="route('seller.inventory.index')" :backLabel="translate('nav_inventory')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('seller.inventory.movements.export', request()->only(['type', 'product_id'])) }}"><x-k.icon name="download" :size="16" /> {{ translate('export') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <x-k.data-view :searchable="false">
            <x-slot:quick>
                <a class="k-quick" href="{{ $typeUrl(null) }}" @if (!request('type')) aria-current="true" @endif>{{ translate('all') }}</a>
                @foreach ($types as $type)
                    <a class="k-quick" href="{{ $typeUrl($type) }}" @if (request('type') === $type) aria-current="true" @endif>{{ translate($type) }}</a>
                @endforeach
            </x-slot:quick>
            <x-slot:actions><span class="k-note">{{ translate('all_the_movements') }}: <b class="k-num">{{ number_format($movements->total()) }}</b></span></x-slot:actions>
            @if (request('product_id'))
                <x-slot:filters><x-k.chip :key="translate('product')" :without="request()->fullUrlWithQuery(['product_id' => null, 'page' => null])">{{ $only?->getRawOriginal('name') ?: '#' . requestString('product_id') }}</x-k.chip></x-slot:filters>
            @endif

            @if ($state === 'normal')
                @foreach ($days as $day => $ofTheDay)
                    <section class="k-moved__day">
                        @if ($day !== '')<h2>{{ dateForItsReaders($day, 'l j F Y') }}</h2>@endif
                    </section>
                    <ul class="k-moved__list">
                        @foreach ($ofTheDay as $movement)
                            @php
                                $change = (int) $movement->qty_change;
                                $balance = $movement->balance_after === null ? null : (int) $movement->balance_after;
                                /* A movement outlives the product it describes: a deleted one leaves its number. */
                                $name = $movement->product?->getRawOriginal('name') ?: translate('a_product_that_was_deleted') . ' ' . $movement->product_id;
                            @endphp
                            <li>
                                <time datetime="{{ $movement->created_at?->toIso8601String() }}">{{ dateForItsReaders($movement->created_at, 'g:i A') }}</time>
                                <img src="{{ getStorageImages(path: $movement->product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="54" loading="lazy">
                                <span class="k-moved__what"><b dir="auto">{{ $name }}</b><small>{{ translate($movement->type === 'return' && $change < 0 ? 'was_corrected' : ($kinds[$movement->type] ?? $movement->type)) }}@if ($movement->product?->code){{ translate('list_comma') }}<bdi class="k-num" dir="ltr">{{ $movement->product->code }}</bdi>@endif</small></span>
                                <span class="k-moved__way" style="--k-many:{{ round(min(1, abs($change) / $most), 3) }}"><i class="{{ $change >= 0 ? 'is-in' : 'is-out' }}" dir="ltr">{{ $change > 0 ? '+' : '' }}{{ $change }}</i></span>
                                <span class="k-moved__left">@if ($balance !== null)<b class="k-num">{{ number_format($balance) }}</b> <small>{{ translate('were') }} {{ number_format($balance - $change) }}</small>@endif</span>
                                <span class="k-moved__why"><b>{{ $movement->reason ? translate($movement->reason) : ($movement->reference_type ? translate($movement->reference_type) . ' ' . $movement->reference_id : '') }}</b><small dir="auto">{{ translate($movement->created_by_type ?: 'system') }}@if ($movement->note) ({{ translateIfKnown($movement->note) }})@endif</small></span>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
                <x-slot:pager><x-sc.pager :paginator="$movements" /></x-slot:pager>
            @elseif ($state === 'no_results')
                <x-k.empty scene="search_none" :title="translate('no_movements_match_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.inventory.movements') }}">{{ translate('clear_all_filters') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="bottle_full" :title="translate('nothing_has_moved_yet')" :text="translate('stock_changes_appear_here_with_the_balance_they_left_behind')" />
            @endif
        </x-k.data-view>
    </div>
@endsection
