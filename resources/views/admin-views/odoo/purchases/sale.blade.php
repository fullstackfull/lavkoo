@extends('layouts.admin.app')

@use('App\Enums\DirectSupply\DirectOrderState')
@use('App\Enums\DirectSupply\GoodsSource')
@use('App\Enums\DirectSupply\SupplyRole')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Services\DirectSupply\MarginOfLines')
@use('App\Services\DirectSupply\Data\LineMargin')
@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', translate('sale') . ' #' . $sale->subjectId)

@section('content')
    <x-k.area name="costs" script />
    @php
        $address = [$sale->subjectType, $sale->subjectId];
        $costName = static fn (string $kind): string => $kind === MarginOfLines::CREATOR ? translate('creator_commission') : CostLabels::component($kind);
        $asked = $orders->flatMap(fn ($order) => $order->state === DirectOrderState::CalledOff->value ? [] : $order->lines->map(fn ($line): string => $line->line_type . ':' . $line->line_id))->all();
        $toAsk = $sources->filter(fn ($source, string $key): bool => $source->source === GoodsSource::SupplierDirect->value && !in_array($key, $asked, true));
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate($sale->subjectType === 'order' ? 'order_of_the_shop' : 'order_of_a_channel') . ' ' . ($sale->reference ?: '#' . $sale->subjectId)" :subtitle="CostLabels::channel($sale->salesChannel)" :back="route('admin.odoo.purchases.orders.index')" :back-label="translate('requests_to_suppliers')" />
        @include('admin-views.odoo.purchases._ways')

        <section class="k-beside" aria-label="{{ translate('lines_of_the_sale') }}">
            <h2>{{ translate('lines_of_the_sale') }}</h2>
            <p class="k-cost-help">{{ translate('lines_of_the_sale_help') }}</p>
            <ol>
                @foreach ($sale->lines as $line)
                    @php
                        $key = $line->targetType . ':' . $line->targetId;
                        $source = $sources[$key] ?? null;
                        $margin = $margins[$key] ?? null;
                    @endphp
                    <li>
                        <div class="k-beside__theirs">
                            <span class="k-beside__no">{{ $loop->iteration }}</span>
                            <div><b><bdi>{{ $products[$line->productId] ?? $line->sku ?? $key }}</bdi></b>
                                <small><span>{{ translate('quantity') }}: <span class="k-num">{{ $line->quantity }}</span></span>@if ($line->sku)<bdi>{{ $line->sku }}</bdi>@endif</small>
                                <small><b>{{ $source ? GoodsSource::from($source->source)->label() : translate('goods_source_unknown') }}</b>@if ($source?->supplier) <bdi>{{ $source->supplier->name }}</bdi>@endif @if ($source?->role) <span>{{ SupplyRole::from($source->role)->label() }}</span>@endif</small></div>
                            <strong class="k-num">{{ CostFormat::amount($line->revenue, $sale->currency) }}</strong>
                        </div>
                        <div class="k-beside__between">
                            <b class="k-num">{{ CostFormat::amount($margin?->margin(), $margin?->currency) }}</b>
                            <em>{{ SupplyWords::of('margin_of_line_' . ($margin?->state() ?? LineMargin::UNKNOWN)) }}</em>
                        </div>
                        <div class="k-beside__ours">
                            @if ($margin)
                                <x-k.facts lines :items="collect($margin->costs)->map(fn (array $cost, string $kind): array => [$costName($kind), $cost['amount'] === null ? translate('not_known_yet') : sideBySide([CostFormat::amount($cost['amount'], $margin->currency), $cost['state'] === LineMargin::ESTIMATED ? translate('estimated') : null])])->values()->all()" />
                            @endif
                        </div>
                        @unless (in_array($key, $asked, true))
                            <form method="POST" action="{{ route('admin.odoo.purchases.sales.source', $address) }}" class="k-beside__decide is-line">
                                @csrf
                                <input type="hidden" name="line" value="{{ $key }}">
                                <select class="k-select" name="source" required aria-label="{{ translate('where_the_goods_come_from') }}">
                                    @foreach ($choices as $choice)<option value="{{ $choice->value }}" @selected($source?->source === $choice->value)>{{ $choice->label() }}</option>@endforeach
                                </select>
                                <select class="k-select" name="supplier_id" aria-label="{{ translate('supplier') }}">
                                    <option value="">{{ translate('no_supplier') }}</option>
                                    @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected($source?->supplier_id === $supplier->id)>{{ $supplier->name }}</option>@endforeach
                                </select>
                                <input class="k-input" name="note" maxlength="500" aria-label="{{ translate('note') }}" placeholder="{{ translate('note') }}">
                                <button class="k-btn" type="submit">{{ translate('save') }}</button>
                            </form>
                        @endunless
                    </li>
                @endforeach
            </ol>
        </section>

        @if ($toAsk->isNotEmpty() && !$sale->isCancelled())
            <x-k.pane class="k-sheeted" :title="translate('suppliers_not_asked_yet')">
                <p class="k-cost-help">{{ translate('suppliers_not_asked_yet_help') }}</p>
                <form method="POST" action="{{ route('admin.odoo.purchases.sales.prepare', $address) }}" class="k-fields">
                    @csrf
                    @foreach ($sale->lines as $line)
                        @php $key = $line->targetType . ':' . $line->targetId; @endphp
                        @continue(!$toAsk->has($key))
                        <x-k.field :label="sideBySide([translate('cost_of_one'), $products[$line->productId] ?? $line->sku ?? $key])" :for="'cost-' . $loop->index" :hint="$toAsk[$key]->supplier?->name">
                            <input class="k-input" type="number" min="0" step="any" id="cost-{{ $loop->index }}" name="unit_costs[{{ $key }}]" value="{{ old('unit_costs.' . $key) }}">
                        </x-k.field>
                    @endforeach
                    <x-k.field :label="translate('Currency')" for="currency" :error="$errors->first('currency')"><input class="k-input" id="currency" name="currency" value="{{ old('currency', $sale->currency) }}" maxlength="3" dir="ltr"></x-k.field>
                    <div class="k-row"><button class="k-btn k-btn--primary" type="submit">{{ translate('prepare_the_requests') }}</button></div>
                </form>
            </x-k.pane>
        @endif

        @if ($orders->isNotEmpty())
            <x-k.pane class="k-sheeted" :title="translate('requests_to_suppliers')">
                <x-k.facts lines class="is-requests">
                    @foreach ($orders as $order)
                        <div><dt><a href="{{ route('admin.odoo.purchases.orders.show', $order->id) }}"><bdi>{{ $order->reference }}</bdi></a> <bdi>{{ $order->supplier?->name }}</bdi></dt><dd><x-k.badge :tone="DirectOrderState::from($order->state)->tone()">{{ DirectOrderState::from($order->state)->label() }}</x-k.badge></dd></div>
                    @endforeach
                </x-k.facts>
            </x-k.pane>
        @endif
    </div>
@endsection
