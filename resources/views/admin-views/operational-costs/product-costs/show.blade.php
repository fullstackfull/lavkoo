@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Models\InventoryCostLayer')
@use('App\Services\OperationalCosts\Reports\CostStep')
@use('App\Services\OperationalCosts\Support\Money')

@section('title', translate('cost_layer') . ' #' . $layer->id)

@section('content')
    <x-k.area name="costs" script />
    @php
        $named = $product?->name ?? $productName ?? '#' . $layer->product_id;
        $received = Money::of(max(1, (int) $layer->quantity_received));
        $shareOf = static fn (int $units): string => CostStep::share(part: Money::of($units), whole: $received);
        $counted = $consumptions->whereNull('reversed_at');
        $told = (int) $counted->sum('quantity') + (int) $layer->quantity_remaining;
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('cost_layer') . ' #' . $layer->id" :subtitle="$named" :back="route('admin.operational-costs.product-costs.index')" :back-label="translate('product_costs')" />

        @include('admin-views.operational-costs.partials._module-state')

        <div class="k-layer">
            <section class="k-layer__glass" aria-label="{{ translate('the_layer_as_it_empties') }}">
                <div class="k-layer__stand">
                    <ol style="--k-gone:{{ $shareOf(max(0, (int) $layer->quantity_received - $told)) }}">
                        @foreach ($counted->reverse() as $consumption)
                            <li class="is-taken" style="--k-units:{{ $shareOf((int) $consumption->quantity) }}" data-k-tip="{{ CostLabels::of('consumer_type', $consumption->consumer_type) }}: {{ $consumption->quantity }}"></li>
                        @endforeach
                        @if ($layer->quantity_remaining > 0)<li class="is-left" style="--k-units:{{ $shareOf((int) $layer->quantity_remaining) }}"></li>@endif
                    </ol>
                </div>
                <div class="k-layer__says">
                    <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="104" height="124" loading="lazy">
                    <h2 dir="auto">{{ $named }}</h2>
                    <p class="k-layer__state"><strong class="k-num">{{ $layer->quantity_remaining }} / {{ $layer->quantity_received }}</strong><span>{{ translate('quantity_remaining_of_received') }}</span></p>
                    <p @class(['k-layer__status', 'is-over' => $layer->status !== InventoryCostLayer::OPEN])>{{ CostLabels::of('layer_status', $layer->status) }}</p>
                    <dl>
                        <div><dt>{{ translate('what_is_left_is_worth') }}</dt><dd class="k-num">{{ CostFormat::amount($beside->whole()->times((int) $layer->quantity_remaining), $layer->currency) }}</dd></div>
                        <div><dt>{{ translate('what_came_in_was_worth') }}</dt><dd class="k-num">{{ CostFormat::amount($beside->whole()->times((int) $layer->quantity_received), $layer->currency) }}</dd></div>
                    </dl>
                </div>
            </section>

            <div class="k-layer__facts">
                <section class="k-layer__unit" aria-labelledby="one-unit">
                    <h2 id="one-unit">{{ translate('one_unit') }}</h2>
                    @include('admin-views.operational-costs.partials._beside-price', ['beside' => $beside, 'currency' => $layer->currency])
                    @if ($layer->original_currency)
                        <p>{{ translate('paid_in') }}: <span class="k-num">{{ CostFormat::amount($layer->original_unit_cost, $layer->original_currency) }}</span>, {{ translate('rate') }}: <span class="k-num">{{ CostFormat::figure($layer->fx_rate) }}</span></p>
                    @endif
                    @if ($beside->price !== null)<small>{{ translate('selling_price_before_any_discount') }}</small>@endif
                </section>

                <section class="k-layer__came" aria-labelledby="came-from">
                    <h2 id="came-from">{{ translate('where_the_layer_came_from') }}</h2>
                    <p>{{ CostLabels::listed(array_filter([CostLabels::of('layer_source', $layer->source_type), $layer->source_ref ? CostLabels::layerReference($layer->source_ref) : null, $layer->supplier_name])) }}</p>
                    <dl>
                        <div><dt>{{ translate('received') }}</dt><dd><time datetime="{{ $layer->received_at?->toDateString() }}">{{ dateForItsReaders($layer->received_at, $layer->received_at?->format('H:i') === '00:00' ? 'j M Y' : 'j M Y, g:i a') }}</time></dd></div>
                        <div><dt>{{ translate('location') }}</dt><dd dir="auto">{{ $location?->name ?? '#' . $layer->inventory_location_id }}</dd></div>
                        <div><dt>{{ translate('product_id') }}</dt><dd class="k-num">#{{ $layer->product_id }}</dd></div>
                        @if ($layer->variant_key !== '')<div><dt>{{ translate('variant_key') }}</dt><dd dir="auto">{{ $layer->variant_key }}</dd></div>@endif
                        <div><dt>{{ translate('books_of') }}</dt><dd>@include('admin-views.operational-costs.partials._seller', ['seller' => $layer->seller_id])</dd></div>
                    </dl>
                </section>
            </div>
        </div>

        <section class="k-taken" aria-labelledby="taken">
            <header><h2 id="taken">{{ translate('units_taken_from_this_layer') }}</h2><p>{{ translate('a_layer_is_never_edited_its_cost_reaches_the_books_when_a_sale_takes_units_from_it') }}</p></header>
            @if ($consumptions->isEmpty())
                <x-k.empty scene="shelf" :title="translate('nothing_has_been_taken_from_this_layer')" :text="translate('nothing_has_been_taken_from_this_layer_help')" />
            @else
                <ol>
                    @foreach ($consumptions as $consumption)
                        <li @class(['is-back' => $consumption->reversed_at !== null])>
                            <b class="k-taken__units k-num">{{ $consumption->reversed_at ? '+' : '−' }}{{ $consumption->quantity }}</b>
                            <span class="k-taken__bar" aria-hidden="true" style="--k-units:{{ $shareOf((int) $consumption->quantity) }}"><i></i></span>
                            <div class="k-taken__who">
                                <b>{{ CostLabels::of('consumer_type', $consumption->consumer_type) }} #{{ $consumption->consumer_id }}</b>
                                <p><time datetime="{{ $consumption->consumed_at?->toIso8601String() }}">{{ dateForItsReaders($consumption->consumed_at, 'j M Y, g:i a') }}</time>
                                    @if ($consumption->generation > 1)<span>{{ translate('generation') }} {{ $consumption->generation }}</span>@endif</p>
                            </div>
                            <div class="k-taken__cost"><b class="k-num">{{ CostFormat::amount($consumption->total_cost, $consumption->currency) }}</b>
                                @if ($consumption->reversed_at)
                                    <span>{{ translate('put_back') }}: <time datetime="{{ $consumption->reversed_at->toIso8601String() }}">{{ dateForItsReaders($consumption->reversed_at, 'j M Y') }}</time></span>
                                @else
                                    <span>{{ translate('counted') }}</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                    <li class="is-first"><b class="k-taken__units k-num">+{{ $layer->quantity_received }}</b><span class="k-taken__bar" aria-hidden="true" style="--k-units:100"><i></i></span>
                        <div class="k-taken__who"><b>{{ translate('came_into_stock') }}</b><p><time datetime="{{ $layer->received_at?->toDateString() }}">{{ dateForItsReaders($layer->received_at, 'j M Y') }}</time></p></div>
                        <div class="k-taken__cost"><b class="k-num">{{ CostFormat::amount($beside->whole()->times((int) $layer->quantity_received), $layer->currency) }}</b></div>
                    </li>
                </ol>
                @if ($consumptionCount > $consumptionLimit)
                    <p class="k-cost-help">{{ CostLabels::filled(translate('only_the_latest_rows_are_listed'), ['shown' => $consumptionLimit, 'total' => $consumptionCount]) }}</p>
                @endif
            @endif
        </section>
    </div>
@endsection
