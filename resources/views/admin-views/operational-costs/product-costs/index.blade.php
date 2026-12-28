@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Models\InventoryCostLayer')
@use('App\Services\OperationalCosts\Reports\CostStep')
@use('App\Services\OperationalCosts\Support\Money')

@section('title', translate('product_costs'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $narrowed = $filters['q'] !== null || $filters['location'] !== null || $filters['open'];
        $worth = $layers->getCollection()->mapWithKeys(static fn ($layer): array => [$layer->id => $beside[$layer->id]->whole()->times(max(1, (int) $layer->quantity_received))]);
        $heaviest = $worth->reduce(static fn (Money $most, Money $one): Money => $most->max($one), Money::zero());
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('product_costs')" :subtitle="translate('product_costs_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')" />

        @include('admin-views.operational-costs.partials._module-state')

        <section class="k-stocked" aria-label="{{ translate('stock_value_at_cost') }}">
            <div class="k-stocked__worth">
                <h2>{{ translate('stock_value_at_cost') }}</h2>
                <strong class="k-num">{{ CostFormat::amount($stock['value'], $currency) }}</strong>
                <p><span>{{ translate('units_in_stock_at_cost') }}:</span> <b class="k-num">{{ $stock['units'] }}</b></p>
                <small>{{ translate('landed_cost_included') }}</small>
            </div>
            @if ($layers->isNotEmpty())
                <div class="k-stocked__shelf">
                    <ol>
                        @foreach ($layers->reverse() as $layer)
                            @php $named = $products->get($layer->product_id)?->name ?? $productNames[$layer->product_id] ?? '#' . $layer->product_id; @endphp
                            <li style="--k-worth:{{ CostStep::share(part: $worth[$layer->id], whole: $heaviest) }};--k-left:{{ CostStep::share(part: Money::of((int) $layer->quantity_remaining), whole: Money::of(max(1, (int) $layer->quantity_received))) }};--k-turn:{{ $loop->index }}">
                                <a href="{{ route('admin.operational-costs.product-costs.show', $layer->id) }}" aria-label="{{ $named }}" data-k-tip="{{ $named }}"><i></i></a>
                            </li>
                        @endforeach
                    </ol>
                    <p>{{ translate('each_box_is_a_cost_layer_as_wide_as_its_value_and_filled_with_what_is_left') }}</p>
                </div>
            @endif
        </section>

        @if ($withoutACost['count'] > 0)
            <section class="k-costless" aria-labelledby="costless">
                <header><h2 id="costless">{{ translate('goods_in_stock_without_a_cost') }}: <b class="k-num">{{ $withoutACost['count'] }}</b></h2><p>{{ translate('goods_in_stock_without_a_cost_help') }}</p></header>
                <ul>
                    @foreach ($withoutACost['first'] as $product)
                        <li>
                            <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="62" loading="lazy">
                            <span><b dir="auto">{{ $product->name }}</b><small>{{ translate('units_in_stock_at_cost') }}: <span class="k-num">{{ (int) $product->current_stock }}</span></small></span>
                            <a class="k-btn" href="#receiving" data-k-cost-of="{{ $product->id }}" data-k-named="{{ $product->name }}">{{ translate('record_its_cost') }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <details class="k-receiving" id="receiving" @if ($errors->any()) open @endif>
            <summary class="k-btn k-btn--primary"><x-k.icon name="plus" :size="17" />{{ translate('record_a_purchase_cost') }}</summary>
            @include('admin-views.operational-costs.partials._purchase-form', ['locations' => $locations, 'currencyCodes' => $currencyCodes, 'sourceTypes' => $sourceTypes])
        </details>

        <section class="k-batches" aria-labelledby="batches">
            <h2 id="batches">{{ translate('cost_layers') }}</h2>
            <form method="GET" action="{{ route('admin.operational-costs.product-costs.index') }}" class="k-cost-ask k-book-ask">
                <label class="k-book-ask__find" for="filter-q"><x-k.icon name="search" :size="17" /><span class="visually-hidden">{{ translate('search') }}</span>
                    <input id="filter-q" name="q" value="{{ $filters['q'] }}" placeholder="{{ translate('product_sku_or_reference') }}" autocomplete="off"></label>
                <select class="k-pick" id="filter-location" name="location" aria-label="{{ translate('location') }}">
                    <option value="">{{ translate('location') }}: {{ translate('all') }}</option>
                    @foreach ($locations as $location)
                        <option value="{{ $location->id }}" @selected($filters['location'] === (int) $location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
                @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => $filters['seller']])
                <label class="k-book-ask__past" for="filter-open"><input class="form-check-input" type="checkbox" id="filter-open" name="open" value="1" @checked($filters['open'])>{{ translate('open_layers_only') }}</label>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('filter') }}</button>
                <a class="k-round" href="{{ route('admin.operational-costs.product-costs.index') }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>
            </form>

            @if ($layers->isEmpty())
                @if ($narrowed)
                    <x-k.empty scene="search_none" :title="translate('nothing_here_matches_the_filters')" :text="translate('nothing_here_matches_the_filters_help')" />
                @else
                    <x-k.empty scene="shelf" :title="translate('no_cost_layers_yet')" :text="translate('no_cost_layers_yet_help')" />
                @endif
            @else
                <p class="k-batches__reads"><span><i></i>{{ translate('unit_cost') }}</span><span class="is-way-in"><i></i>{{ translate('landed_cost_per_unit') }}</span><span class="is-price"><i></i>{{ translate('selling_price_before_any_discount') }}</span></p>
                <ol class="k-batches__list">
                    @foreach ($layers as $layer)
                        @php
                            $product = $products->get($layer->product_id);
                            $isOpen = $layer->status === InventoryCostLayer::OPEN;
                        @endphp
                        <li @class(['is-over' => !$isOpen])>
                            <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="56" height="66" loading="lazy">
                            <div class="k-batches__what">
                                <a href="{{ route('admin.operational-costs.product-costs.show', $layer->id) }}" dir="auto">{{ $product?->name ?? $productNames[$layer->product_id] ?? '#' . $layer->product_id }}</a>
                                <p>
                                    @if ($layer->variant_key !== '')<b dir="auto">{{ $layer->variant_key }}</b>@endif
                                    <span dir="auto">{{ $locationNames[$layer->inventory_location_id] ?? '#' . $layer->inventory_location_id }}</span>
                                    <time datetime="{{ $layer->received_at?->toDateString() }}">{{ dateForItsReaders($layer->received_at, 'j M Y') }}</time>
                                    @if ($filters['seller'] !== 0)<span>@include('admin-views.operational-costs.partials._seller', ['seller' => $layer->seller_id])</span>@endif
                                </p>
                                <p>
                                    <span>{{ CostLabels::of('layer_source', $layer->source_type) }}</span>
                                    @if ($layer->source_ref)<bdi>{{ CostLabels::layerReference($layer->source_ref) }}</bdi>@endif
                                    @if ($layer->supplier_name)<bdi>{{ $layer->supplier_name }}</bdi>@endif
                                    @if ($layer->sku)<bdi>{{ $layer->sku }}</bdi>@endif
                                </p>
                            </div>
                            <div class="k-batches__left">
                                <b class="k-num">{{ $layer->quantity_remaining }} / {{ $layer->quantity_received }}</b>
                                <small>{{ $isOpen ? translate('quantity_remaining_of_received') : CostLabels::of('layer_status', $layer->status) }}</small>
                            </div>
                            <div class="k-batches__unit">
                                @include('admin-views.operational-costs.partials._beside-price', ['beside' => $beside[$layer->id], 'currency' => $layer->currency])
                                @if ($layer->original_currency)
                                    <p>{{ translate('paid_in') }}: <span class="k-num">{{ CostFormat::amount($layer->original_unit_cost, $layer->original_currency) }}</span>, {{ translate('rate') }}: <span class="k-num">{{ CostFormat::figure($layer->fx_rate) }}</span></p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
                {{ $layers->links() }}
            @endif
        </section>

        <aside class="k-counted-so" aria-label="{{ translate('how_goods_are_counted') }}">
            <p><x-k.icon name="layers" :size="20" /><span><b>{{ translate('a_purchase_is_stock_not_an_expense') }}</b> {{ translate('a_purchase_is_stock_not_an_expense_help') }}</span></p>
            <p><x-k.icon name="truck" :size="20" /><span><b>{{ translate('moving_stock_is_a_transfer_not_a_sale') }}</b> {{ translate('moving_stock_is_a_transfer_not_a_sale_help') }}</span></p>
        </aside>
    </div>
@endsection
