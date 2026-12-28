@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\SellerScope')

@section('title', translate('operational_costs_overview'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $range = ['from' => $period->from->toDateString(), 'to' => $period->to->toDateString(), 'seller' => SellerScope::parameter($seller)];
        $money = static fn ($amount): string => CostFormat::amount($amount, $currency);
        $waiting = [
            ['icon' => 'help', 'count' => $missingCount, 'text' => translate('missing_costs'), 'note' => translate('in_this_period'), 'href' => route('admin.operational-costs.entries.index', ['view' => 'missing'] + $range)],
            ['icon' => 'receipt', 'count' => $unapprovedInvoices, 'text' => translate('unapproved_invoices'), 'note' => translate('all_periods'), 'href' => route('admin.operational-costs.invoices.index', ['status' => 'unapproved', 'seller' => $range['seller']])],
            ['icon' => 'scale', 'count' => $openDifferences, 'text' => translate('open_reconciliation_differences'), 'note' => translate('all_periods'), 'href' => route('admin.operational-costs.invoices.index', ['differences' => 1, 'seller' => $range['seller']])],
            ['icon' => 'flag', 'count' => $disputedEntries, 'text' => translate('disputed_entries'), 'note' => translate('all_periods'), 'href' => route('admin.operational-costs.entries.index', ['state' => 'disputed', 'from' => '', 'to' => '', 'seller' => $range['seller']])],
            ['icon' => 'undo', 'count' => $awaitingReturns, 'text' => translate('returned_units_awaiting_a_decision'), 'note' => translate('all_periods'), 'href' => route('admin.operational-costs.returns.index')],
        ];
        $digits = mb_strlen($money($totals->estimatedCost));
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('operational_costs_overview')" :subtitle="translate('operational_costs_overview_subtitle')">
            <x-slot:actions>
                <a class="k-btn" href="{{ route('admin.operational-costs.reports.index') }}"><x-k.icon name="download" :size="16" />{{ translate('cost_reports') }}</a>
                <a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.profit.index', $range) }}">{{ translate('profitability') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        <form method="GET" action="{{ route('admin.operational-costs.index') }}" class="k-cost-ask" data-k-cost-ask>
            @include('admin-views.operational-costs.partials._months', ['period' => $period, 'address' => static fn (string $from, string $to): string => route('admin.operational-costs.index', ['from' => $from, 'to' => $to, 'seller' => $range['seller']])])
            @include('admin-views.operational-costs.partials._days', ['from' => $range['from'], 'to' => $range['to'], 'required' => true])
            @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => $seller])
            <button class="k-btn k-btn--primary" type="submit" data-k-cost-send>{{ translate('filter') }}</button>
            <a class="k-round" href="{{ route('admin.operational-costs.index') }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>
        </form>

        @if ($period->wasInvalid)
            <p class="k-cost-word is-warning" role="alert"><x-k.icon name="calendar" :size="17" /><span>{{ translate('the_dates_were_not_valid_the_current_month_is_shown') }}</span></p>
        @endif
        @include('admin-views.operational-costs.partials._truncated-notice', ['report' => $report])
        @include('admin-views.operational-costs.partials._gaps-notice', ['gaps' => $totals->gaps])

        <div class="k-cost-front">
            <section class="k-pane k-kinds" aria-label="{{ translate('costs_by_kind') }}" data-k-kinds>
                <header class="k-kinds__head">
                    <h2 class="k-title">{{ translate('costs_by_kind') }}</h2>
                    @include('admin-views.operational-costs.partials._fills')
                </header>
                <div class="k-kinds__sum" style="--k-digits:{{ $digits }}">
                    <p><span>{{ translate('estimated_cost') }}</span><b class="k-num">{{ $money($totals->estimatedCost) }}</b></p>
                    <p><span>{{ translate('actual_cost') }}</span><b class="k-num">{{ $money($totals->actualCost) }}</b></p>
                    @if (! $totals->disputedCost->isZero())
                        <p class="is-apart"><span>{{ translate('disputed_costs_are_in_neither_figure') }}</span><b class="k-num">{{ $money($totals->disputedCost) }}</b></p>
                    @endif
                </div>
                @if ($falls->steps === [])
                    <x-k.empty scene="bottle_empty" :title="translate('no_cost_is_recorded_in_this_period')" :text="translate('no_cost_is_recorded_in_this_period_help')">
                        <x-slot:action><a class="k-btn" href="{{ route('admin.operational-costs.invoices.create') }}">{{ translate('add_an_invoice') }}</a></x-slot:action>
                    </x-k.empty>
                @else
                    <div class="k-vials" role="group" aria-label="{{ translate('costs_by_kind') }}">
                        @foreach ($falls->steps as $step)
                            @include('admin-views.operational-costs.partials._vial', ['step' => $step, 'heaviest' => $falls->heaviest(), 'isOpen' => $step->key === $falls->heaviestFirst()[0]->key, 'turn' => $loop->index])
                        @endforeach
                    </div>
                    @foreach ($falls->steps as $step)
                        <section class="k-vial-parts" id="kind-{{ $step->key }}" data-k-vial-parts @if ($step->key !== $falls->heaviestFirst()[0]->key) hidden @endif aria-label="{{ $kinds[$step->key] }}">
                            <ul>
                                @foreach ($step->components as $part)
                                    @include('admin-views.operational-costs.partials._part-of-a-kind', ['part' => $part, 'whole' => $step, 'range' => $range])
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                @endif
                <p class="k-kinds__note" role="note">{{ translate('estimated_and_actual_are_never_added_together_note') }}</p>
            </section>

            <section class="k-cost-queue" aria-label="{{ translate('what_needs_attention') }}">
                <h2 class="k-title">{{ translate('what_needs_attention') }}</h2>
                <ul>
                    @foreach ($waiting as $item)
                        <li>
                            <a href="{{ $item['href'] }}" @class(['is-nothing' => (int) $item['count'] === 0])>
                                <span class="k-cost-queue__sign"><x-k.icon :name="$item['icon']" :size="18" /></span>
                                <span class="k-cost-queue__words">{{ $item['text'] }}<small>{{ $item['note'] }}</small></span>
                                <b class="k-num">{{ $item['count'] }}</b>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        <section class="k-pane k-night k-stays" aria-label="{{ translate('profit_in_this_period') }}">
            <header><h2 class="k-title">{{ translate('profit_in_this_period') }}</h2><a class="k-round" href="{{ route('admin.operational-costs.profit.index', $range) }}" aria-label="{{ translate('profitability') }}" data-k-tip="{{ translate('profitability') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a></header>
            <dl class="k-stays__figures">
                <div>
                    <dt>{{ translate('recognised_revenue') }}</dt>
                    <dd class="k-num">{{ $money($totals->revenueKnown() ? $totals->revenue : null) }}</dd>
                    <dd class="k-stays__more"><span>{{ translate('sales') }}: {{ $totals->orders }}</span></dd>
                </div>
                <div>
                    <dt>{{ translate('estimated_profit') }}</dt>
                    <dd class="k-num">{{ $money($totals->estimatedProfit()) }}</dd>
                    <dd class="k-stays__more"><span>{{ translate('margin') }}: {{ CostFormat::percent($totals->estimatedMarginPercent()) }}</span><span>{{ CostLabels::completeness($totals->incompleteEstimated, $totals->missingCosts, hasGaps: ! $totals->gaps->isEmpty()) }}</span></dd>
                </div>
                <div>
                    <dt>{{ translate('actual_profit') }}</dt>
                    <dd class="k-num">{{ $money($totals->actualProfit()) }}</dd>
                    <dd class="k-stays__more"><span>{{ translate('margin') }}: {{ CostFormat::percent($totals->actualMarginPercent()) }}</span><span>{{ CostLabels::completeness($totals->incompleteActual, $totals->missingCosts, hasGaps: ! $totals->gaps->isEmpty()) }}</span></dd>
                </div>
            </dl>
            @include('admin-views.operational-costs.partials._uncosted-notice', ['report' => $report])
        </section>

        <section class="k-pane k-made-by" aria-label="{{ translate('who_made_the_profit') }}" data-k-made-by>
            <header class="k-made-by__head">
                <div class="k-segments" data-k-segments role="group" aria-label="{{ translate('who_made_the_profit') }}" hidden>
                    <button type="button" aria-pressed="true" aria-controls="made-by-channel">{{ translate('by_sales_channel') }}</button>
                    <button type="button" aria-pressed="false" aria-controls="made-by-provider">{{ translate('by_provider') }}</button>
                </div>
                <span class="k-note">{{ $currency }}</span>
            </header>
            @include('admin-views.operational-costs.partials._profit-breakdown', ['title' => translate('by_sales_channel'), 'lines' => $byChannel, 'kind' => 'channel'])
            @include('admin-views.operational-costs.partials._profit-breakdown', ['title' => translate('by_provider'), 'lines' => $byProvider, 'kind' => 'provider'])
        </section>

        <div class="k-cost-foot">
            <section class="k-whys" aria-label="{{ translate('biggest_reasons_costs_are_missing') }}">
                <h2 class="k-title">{{ translate('biggest_reasons_costs_are_missing') }}</h2>
                @forelse ($missingReasons as $row)
                    @if ($loop->first)<ul>@endif
                    <li style="--k-turn:{{ $loop->index }}">
                        <span class="k-whys__rings" aria-hidden="true">@for ($ring = 0; $ring < min(12, (int) $row->total); $ring++)<i></i>@endfor</span>
                        <b class="k-num">{{ $row->total }}</b>
                        @if ($row->missing_reason)
                            <a href="{{ route('admin.operational-costs.entries.index', ['view' => 'missing', 'reason' => $row->missing_reason] + $range) }}">{{ CostLabels::of('missing_reason', $row->missing_reason) }}</a>
                        @else
                            <span>{{ translate('no_reason_recorded') }}</span>
                        @endif
                    </li>
                    @if ($loop->last)</ul>@endif
                @empty
                    <x-k.empty icon="check" :title="translate('no_missing_costs_in_this_period')" :text="translate('no_missing_costs_in_this_period_help')" />
                @endforelse
            </section>

            <nav class="k-ledgers" aria-label="{{ translate('the_cost_books') }}">
                <h2 class="k-title">{{ translate('the_cost_books') }}</h2>
                <ul>
                    <li><a href="{{ route('admin.operational-costs.entries.index', $range) }}"><span>{{ translate('cost_entries') }}</span></a></li>
                    <li><a href="{{ route('admin.operational-costs.invoices.index') }}"><span>{{ translate('invoices') }}</span></a><a class="k-round" href="{{ route('admin.operational-costs.invoices.create') }}" aria-label="{{ translate('add_an_invoice') }}" data-k-tip="{{ translate('add_an_invoice') }}"><x-k.icon name="plus" :size="17" /></a></li>
                    <li><a href="{{ route('admin.operational-costs.contracts.index') }}"><span>{{ translate('cost_contracts') }}</span></a></li>
                    <li><a href="{{ route('admin.operational-costs.product-costs.index') }}"><span>{{ translate('product_costs') }}</span></a></li>
                </ul>
            </nav>
        </div>
    </div>
@endsection
