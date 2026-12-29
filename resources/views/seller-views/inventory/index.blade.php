@extends('layouts.seller.app')

@section('title', translate('nav_inventory'))

@php
    use App\Services\SellerCenter\Copy;

    $sorts = ['product' => translate('product'), 'sku' => translate('SKU'), 'available' => translate('on_the_shelf')];
    $isNarrowed = $filters->isFiltered();
    $sum = [
        ['key' => 'all', 'flask' => 100, 'value' => $summary['units_on_hand'], 'name' => translate('pieces_in_the_shop'), 'note' => Copy::line('across_n_skus', ['count' => number_format($summary['skus'])])],
        ['key' => 'low_stock', 'flask' => 22, 'value' => $summary['running_low'], 'name' => translate('running_low'), 'note' => Copy::line('at_or_under_n_units', ['count' => $summary['threshold']])],
        ['key' => 'out_of_stock', 'flask' => 0, 'value' => $summary['out_of_stock'], 'name' => translate('out_of_stock'), 'note' => translate('not_sellable_right_now')],
        ['key' => 'reserved', 'flask' => 62, 'value' => $summary['reserved'], 'name' => translate('reserved'), 'note' => translate('held_by_open_orders')],
    ];
    $mayChange = app(\App\Services\Marketplace\OpenDoors::class)->may('products.manage');
@endphp

@section('content')
    <div class="k-cellar">
        <x-k.page-header :title="translate('nav_inventory')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('seller.inventory.movements') }}"><x-k.icon name="history" :size="16" /> {{ translate('what_moved_it') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        <nav class="k-cellar__sum" aria-label="{{ translate('nav_inventory') }}">
            @foreach ($sum as $one)
                <a @class(['k-cellar__one', 'is-none' => !$one['value']]) href="{{ $one['key'] === 'all' ? route('seller.inventory.index') : route('seller.inventory.index', ['view' => $one['key']]) }}" @if ($currentView === $one['key']) aria-current="page" @endif>
                    <i @class(['k-flask is-large', 'is-low' => $one['key'] === 'low_stock']) style="--k-full:{{ $one['flask'] }}" aria-hidden="true"></i>
                    <span><b class="k-num">{{ number_format($one['value']) }}</b><em>{{ $one['name'] }}</em><small>{{ $one['note'] }}</small></span>
                </a>
            @endforeach
        </nav>

        <x-k.data-view searchName="q" :searchValue="request('q', '')" :searchPlaceholder="translate('name_sku_barcode')">
            <x-slot:actions>@include('seller-views.partials._asks-open')</x-slot:actions>
            @if ($isNarrowed && $filters->chips())
                <x-slot:filters>@include('seller-views.partials._narrowed')</x-slot:filters>
            @endif

            @if ($state === 'normal')
                <table class="k-table k-table--folds k-table--card">
                    <thead>
                    <tr>
                        <th class="k-cell--flask"></th>
                        @include('seller-views.partials._sorts', ['key' => 'product', 'name' => translate('product'), 'class' => 'k-cell--grows'])
                        @include('seller-views.partials._sorts', ['key' => 'available', 'name' => translate('on_the_shelf'), 'class' => 'k-table__num'])
                        <th class="k-table__num">{{ translate('reserved') }}</th>
                        <th class="k-table__num">{{ translate('together') }}</th>
                        <th class="k-table__num">{{ translate('sells_a_day') }}</th>
                        <th>{{ translate('lasts_until') }} <button type="button" class="k-help" data-k-tip="{{ translate('disclaimer_coverage') }}" aria-label="{{ translate('disclaimer_coverage') }}">?</button></th>
                        <th class="k-cell--do"></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($products as $product)
                        @php
                            $available = (int) $product->current_stock;
                            $held = $reserved[$product->id] ?? 0;
                            $daily = $velocity[$product->id] ?? 0.0;
                            $cover = $list->coverage($available, $daily);
                            $standing = $list->stateFor($available, $cover, $summary['threshold'])['state'];
                            /* A bottle is full with four times the shop's own low mark in it and with a month of sales: of the two the emptier is drawn. */
                            $full = $available <= 0 ? 0 : max(6, min(100, (int) round($available / max(1, $summary['threshold'] * 4) * 100), $cover === null ? 100 : (int) round($cover / 30 * 100)));
                            $editUrl = $mayChange ? url('vendor/products/update/' . $product->id) : url('vendor/products/view/' . $product->id);
                        @endphp
                        <tr data-k-goes="{{ $editUrl }}">
                            <td class="k-cell--flask"><span class="k-cellar__face"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="56" loading="lazy"><i @class(['k-flask', 'is-low' => $standing !== 'healthy']) style="--k-full:{{ $full }}" aria-hidden="true"></i></span></td>
                            <td class="k-cell--grows"><a href="{{ $editUrl }}" dir="auto">{{ $product->getRawOriginal('name') }}</a>@if ($product->code)<span class="k-table__under"><bdi class="k-num" dir="ltr">{{ $product->code }}</bdi></span>@endif</td>
                            <td class="k-table__num k-cell--first"><span class="k-num">{{ number_format($available) }}</span></td>
                            <td class="k-table__num k-cell--quiet">@if ($held > 0)<span class="k-num">{{ number_format($held) }}</span>@endif</td>
                            <td class="k-table__num k-cell--quiet"><span class="k-num">{{ number_format($available + $held) }}</span></td>
                            <td class="k-table__num k-cell--quiet">@if ($daily > 0)<span class="k-num">{{ number_format($daily, 1) }}</span>@endif</td>
                            <td class="k-cell--runs">
                                <span @class(['k-runs', 'is-soon' => $standing !== 'healthy'])>
                                    @if ($available <= 0)<b>{{ translate('is_sold_out') }}</b>
                                    @elseif ($cover === null)<small>{{ translate('nobody_bought_it_lately') }}</small>
                                    @elseif ($cover > 365)<b>{{ translate('more_than_a_year') }}</b>
                                    @else<b>{{ dateForItsReaders(now()->addDays((int) floor($cover)), 'j F') }}</b><small>{{ $cover < 1 ? translate('less_than_a_day') : Copy::duration((int) floor($cover) * 1440) }}</small>@endif
                                </span>
                            </td>
                            <td class="k-cell--do"><div class="k-does">@if ($mayChange)<a class="k-btn k-btn--secondary k-btn--sm" href="{{ $editUrl }}">{{ translate($available <= 0 ? 'restock' : 'adjust') }}</a>@endif<a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" href="{{ route('seller.inventory.movements', ['product_id' => $product->id]) }}" title="{{ translate('what_moved_it') }}" aria-label="{{ translate('what_moved_it') }}"><x-k.icon name="history" :size="16" /></a></div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <x-slot:pager><x-sc.pager :paginator="$products" /></x-slot:pager>
            @elseif ($isNarrowed)
                <x-k.empty scene="search_none" :title="translate('no_stock_matches_these_filters')" :text="translate('adjust_or_clear_the_filters_to_see_more')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ $filters->urlClearAll() }}">{{ translate('clear_all_filters') }}</a></x-slot:action>
                </x-k.empty>
            @elseif ($state === 'no_results')
                <x-k.empty scene="bottle_full" :title="translate($currentView === 'reserved' ? 'nothing_is_held_by_an_order' : 'every_bottle_is_full_enough')" :text="translate('nothing_to_do_here_now')">
                    <x-slot:action><a class="k-btn k-btn--secondary" href="{{ route('seller.inventory.index') }}">{{ translate('all_products') }}</a></x-slot:action>
                </x-k.empty>
            @else
                <x-k.empty scene="bottle_empty" :title="translate('no_stock_to_track_yet')" :text="translate('physical_products_appear_here_with_their_cover_and_their_movements')" />
            @endif
        </x-k.data-view>
    </div>
    @include('seller-views.partials._asks', ['title' => translate('which_products_do_you_want'), 'action' => route('seller.inventory.index')])
@endsection
