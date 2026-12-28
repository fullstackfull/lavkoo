@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\CostClass')
@use('App\Enums\OperationalCosts\CostComponent')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Services\OperationalCosts\Reports\CostStep')

@section('title', translate('profit_of_a_sale') . ' ' . $document->reference)

@section('content')
    <x-k.area name="costs" script />
    @php
        $costed = $result->buckets !== [];
        $money = static fn ($amount): string => CostFormat::amount($amount, $currency);
        $moneyIfCosted = static fn ($amount): string => $money($costed ? $amount : null);
        $missing = count($result->missingComponents);
        $pending = count($result->pendingActualComponents);
        $drillNotes = array_map(static fn (string $note): array => array_pad(explode(':', $note, 2), 2, null), $result->notes);
        $gapsText = $result->gaps->isEmpty() ? null : CostLabels::noExchangeRate($result->gaps);
        $heaviest = array_reduce($result->buckets, static fn ($most, $bucket) => $most === null ? $bucket->estimated : $most->max($bucket->estimated));
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('profit_of_a_sale') . ' ' . $document->reference" :subtitle="CostLabels::listed([CostLabels::channel($document->salesChannel), CostLabels::of('sale_state', $document->state), dateForItsReaders($result->occurredOn, 'j M Y')])" :back="route('admin.operational-costs.profit.index')" :back-label="translate('profitability')">
            <x-slot:actions>
                <a class="k-btn" href="{{ route('admin.operational-costs.entries.index', ['from' => '', 'to' => '', 'q' => $document->reference, 'seller' => 'all']) }}"><x-k.icon name="table" :size="16" />{{ translate('cost_entries') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        @if ($drillNotes !== [] || !$result->revenueTrusted || !$costed)
            <div class="k-cost-word is-warning" role="alert">
                <x-k.icon name="alert" :size="18" />
                <div>
                    <b>{{ translate('this_figure_is_less_than_certain') }}</b>
                    <ul>
                        @unless ($costed)
                            <li>{{ translate('no_costs_recorded_for_this_sale') }}</li>
                        @endunless
                        @foreach ($drillNotes as [$note, $detail])
                            <li>{{ CostLabels::of('profit_note', $note) }}@if ($detail !== null) ({{ CostComponent::tryFrom($detail) ? translate(CostComponent::from($detail)->labelKey()) : $detail }})@endif</li>
                        @endforeach
                        @if ($gapsText !== null)
                            <li>{{ $gapsText }}</li>
                        @endif
                    </ul>
                </div>
            </div>
        @endif

        <div class="k-onesale">
            <section class="k-onesale__paper" aria-label="{{ translate('how_the_revenue_is_made_up') }}">
                <h2>{{ translate('how_the_revenue_is_made_up') }}</h2>
                <ul class="k-onesale__lines" aria-label="{{ translate('lines_of_the_sale') }}">
                    @foreach ($document->lines as $line)
                        <li>
                            <span class="k-onesale__of"><b class="k-num">{{ $line->quantity }}</b><i aria-hidden="true">×</i></span>
                            <span class="k-onesale__name">
                                @if ($line->productId)<bdi>{{ $products[$line->productId] ?? translate('product') }}</bdi> <small>#{{ $line->productId }}</small>@else{{ translate('product') }}@endif
                                @if ($line->variantKey !== '')<small>{{ $line->variantKey }}</small>@endif
                                @if (! $line->refunded->isZero())<small class="is-back">{{ translate('refunded') }}: <span class="k-num">{{ CostFormat::amount($line->refunded, $document->currency) }}</span></small>@endif
                            </span>
                            <span class="k-num">{{ CostFormat::amount($line->revenue) }}</span>
                        </li>
                    @endforeach
                </ul>
                <dl>
                    <div><dt>{{ translate('goods_sold') }}</dt><dd class="k-num">{{ CostFormat::amount($document->linesRevenue(), $document->currency) }}</dd></div>
                    <div><dt>{{ translate('shipping_charged_to_the_customer') }}</dt><dd class="k-num">{{ CostFormat::amount($document->shippingCharged, $document->currency) }}</dd></div>
                    <div><dt>{{ translate('discounts_on_the_whole_order') }}</dt><dd class="k-num">{{ CostFormat::amount($document->orderDiscounts, $document->currency) }}</dd></div>
                    <div><dt>{{ translate('refunds') }}</dt><dd class="k-num">{{ CostFormat::amount($document->refundsTotal(), $document->currency) }}</dd></div>
                    <div class="is-sum"><dt>{{ translate('net_revenue') }}</dt><dd class="k-num">{{ CostFormat::amount($document->netRevenue(), $document->currency) }}</dd></div>
                </dl>
                <p role="note">{{ translate('a_marketplace_payout_is_not_revenue_note') }}</p>
            </section>

            <section class="k-pane k-night k-stage k-onesale__stage" aria-label="{{ translate('from_what_was_sold_to_what_stays') }}">
                <div class="k-onesale__figures">
                    <x-k.stat :label="translate('recognised_revenue')" :value="$money($result->revenueKnown() ? $result->revenue : null)" :caption="$document->isCancelled() ? translate('a_cancelled_sale_has_no_revenue') : (! $result->revenueKnown() ? translate('incomplete') . ': ' . CostLabels::noExchangeRate($result->gaps) : '')" />
                    <x-k.stat :label="translate('estimated_cost')" :value="$moneyIfCosted($result->estimatedCost)" :caption="$costed ? CostLabels::completeness($result->estimatedComplete() ? 0 : 1, $missing, 0) : translate('nothing_recorded')" />
                    <x-k.stat :label="translate('actual_cost')" :value="$moneyIfCosted($result->actualCost)" :caption="$costed ? CostLabels::completeness($result->actualComplete() ? 0 : 1, $missing, $pending) : translate('nothing_recorded')" />
                    <x-k.stat :label="translate('estimated_profit')" :value="$moneyIfCosted($result->estimatedProfit())" :caption="$costed ? translate('margin') . ': ' . CostFormat::percent($result->estimatedMarginPercent()) : ''" />
                    <x-k.stat :label="translate('actual_profit')" :value="$moneyIfCosted($result->actualProfit())" :caption="$costed ? translate('margin') . ': ' . CostFormat::percent($result->actualMarginPercent()) : ''" />
                </div>
                @if (! $costed)
                    <x-k.empty scene="receipt" :title="translate('no_costs_recorded_for_this_sale')" :text="translate('no_costs_recorded_for_this_sale_help')" />
                @else
                    @if ($result->revenueKnown())
                        @include('admin-views.operational-costs.partials._falls', ['falls' => $falls, 'revenue' => $result->revenue])
                    @endif
                    <div class="k-fallstage__key">
                        @include('admin-views.operational-costs.partials._fills', ['unknown' => false])
                        @if (!$result->disputedCost->isZero())
                            <p class="k-fallstage__apart">{{ translate('disputed_costs_are_in_neither_figure') }}: <span class="k-num">{{ $money($result->disputedCost) }}</span></p>
                        @endif
                    </div>
                @endif
            </section>
        </div>

        @if ($returns !== null && $returns['items'] !== [])
            <x-k.pane class="k-sheeted" :title="translate('returned_units')" id="returned-units">
                <p class="k-cost-help">{{ translate('return_decisions_help') }}</p>
                @foreach ($returns['items'] as $item)
                    @include('admin-views.operational-costs.partials._return-decision', ['line' => $item['line'], 'standing' => $item['standing'], 'locations' => $returns['locations'], 'canDecide' => $returns['canDecide']])
                @endforeach
            </x-k.pane>
        @endif

        @if ($costed)
            <x-k.pane class="k-sheeted k-tolls" :title="translate('costs_by_component')">
                <ul class="k-tolls__list">
                    @foreach ($result->buckets as $bucket)
                        @php $costComponent = CostComponent::tryFrom($bucket->component); @endphp
                        <li style="--k-wide:{{ $heaviest?->isPositive() ? CostStep::share(part: $bucket->estimated, whole: $heaviest) : '0' }};--k-sure:{{ $bucket->estimated->isPositive() ? CostStep::share(part: $bucket->actual, whole: $bucket->estimated) : '0' }}">
                            <span class="k-tolls__name"><b>{{ $costComponent ? translate($costComponent->labelKey()) : $bucket->component }}</b><small>{{ CostClass::tryFrom($bucket->costClass) ? translate(CostClass::from($bucket->costClass)->labelKey()) : $bucket->costClass }}</small></span>
                            <i class="k-cost-bar" aria-hidden="true"><i></i></i>
                            <span class="k-tolls__figure"><small>{{ translate('estimated') }}</small><b class="k-num">{{ $money($bucket->estimated) }}</b></span>
                            <span class="k-tolls__figure"><small>{{ translate('actual') }}</small><b class="k-num">{{ $money($bucket->actual) }}</b></span>
                            <span class="k-tolls__open">
                                @if ($bucket->missing > 0)<span class="is-unknown">{{ translate('missing') }}: {{ $bucket->missing }}</span>@endif
                                @if ($bucket->pendingActual > 0)<span>{{ translate('pending') }}: {{ $bucket->pendingActual }}</span>@endif
                                @if ($bucket->disputed > 0)<span class="is-contested">{{ translate('disputed') }}: {{ $bucket->disputed }}</span>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-k.pane>
        @endif

        @if (count($entries) > 0)
            <x-k.pane class="k-sheeted k-behind" :title="translate('the_cost_entries_behind_this_result')">
                <div class="k-table-wrap table-responsive">
                    <table class="k-table k-table--folds">
                        <thead><tr>
                            <th>{{ translate('component') }}</th><th>{{ translate('state') }}</th><th class="k-table__num">{{ translate('amount') }}</th>
                            <th class="k-table__num">{{ translate('base_amount') }}</th><th>{{ translate('source') }}</th><th>#</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td class="k-cell--key">{{ $entry->component() ? translate($entry->component()->labelKey()) : $entry->cost_component }}</td>
                                <td>@include('admin-views.operational-costs.partials._cost-state', ['state' => $entry->state])</td>
                                <td class="k-table__num">@include('admin-views.operational-costs.partials._entry-amount', ['entry' => $entry])</td>
                                <td class="k-table__num k-num">{{ CostFormat::amount($entry->base_amount, $entry->base_currency) }}</td>
                                <td>{{ CostLabels::of('entry_source', $entry->source) }}</td>
                                <td><a class="k-num" href="{{ route('admin.operational-costs.entries.show', $entry->id) }}">#{{ $entry->id }}</a></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-k.pane>
        @endif
    </div>
@endsection
