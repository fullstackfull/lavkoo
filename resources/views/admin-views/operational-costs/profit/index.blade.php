@extends('layouts.admin.app')

@use('App\Enums\Fulfillment\ProviderCode')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Services\OperationalCosts\Profit\ProfitAggregator')
@use('App\Services\OperationalCosts\Reports\CostStep')
@use('App\Services\OperationalCosts\Reports\ProfitFilters')
@use('App\Services\OperationalCosts\Reports\ProfitReportBuilder')

@section('title', translate('profitability'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $isProduct = $input->dimension === ProfitReportBuilder::DIMENSION_PRODUCT;
        $isOrder = $input->dimension === ProfitReportBuilder::DIMENSION_ORDER;
        $money = static fn ($amount): string => CostFormat::amount($amount, $currency);
        $figure = static fn ($amount): string => CostFormat::amount($amount);
        $totals = $table->totals;
        $range = ['from' => $input->period->from->toDateString(), 'to' => $input->period->to->toDateString(), 'seller' => $input->parameters()['seller']];
        $gapText = $totals->gaps->isEmpty() ? null : translate('incomplete') . ': ' . CostLabels::noExchangeRate($totals->gaps);
        $withGaps = static fn (?string ...$parts): string => CostLabels::listed(array_filter([...$parts, $gapText], static fn (?string $part): bool => $part !== null && $part !== ''));
        // A total with a gap says so in the gap note: "Complete" must never sit next to it (a product total counts no sales, so its own counters are zero).
        $completeness = static fn (int $incomplete, int $missing): ?string => $incomplete === 0 && $missing === 0 && $gapText !== null ? null : CostLabels::completeness($incomplete, $missing, hasGaps: $gapText !== null);
        $narrowed = $input->channel !== null || $input->accountId !== null || $input->provider !== null;
        $sortLink = static fn (string $sort): string => route('admin.operational-costs.profit.index', $input->parameters([
            'sort' => $sort,
            'direction' => $input->sort === $sort && !$input->ascending ? 'asc' : 'desc',
        ]));
        $digits = mb_strlen($money($totals->estimatedProfit()));
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('profitability')" :subtitle="translate('profitability_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')">
            <x-slot:actions>
                <a class="k-btn" href="{{ route('admin.operational-costs.profit.export', $input->parameters()) }}"><x-k.icon name="download" :size="16" />{{ translate('export_csv') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        <form method="GET" action="{{ route('admin.operational-costs.profit.index') }}" class="k-cost-ask" data-k-cost-ask>
            <input type="hidden" name="dimension" value="{{ $input->dimension }}">
            @include('admin-views.operational-costs.partials._months', ['period' => $input->period, 'address' => static fn (string $from, string $to): string => route('admin.operational-costs.profit.index', $input->parameters(['from' => $from, 'to' => $to]))])
            @include('admin-views.operational-costs.partials._days', ['from' => $range['from'], 'to' => $range['to'], 'required' => true])
            <span class="k-cost-ask__narrow">
                <select class="k-pick" id="filter-channel" name="channel" aria-label="{{ translate('sales_channel') }}">
                    <option value="">{{ translate('sales_channel') }}: {{ translate('all') }}</option>
                    @foreach ($channels as $channel)
                        <option value="{{ $channel->value }}" @selected($input->channel === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                    @endforeach
                </select>
                <select class="k-pick" id="filter-account" name="account" aria-label="{{ translate('channel_account') }}">
                    <option value="">{{ translate('channel_account') }}: {{ translate('all') }}</option>
                    @foreach ($accounts as $accountId => $accountName)
                        <option value="{{ $accountId }}" @selected($input->accountId === (int) $accountId)>{{ $accountName }}</option>
                    @endforeach
                </select>
                <select class="k-pick" id="filter-provider" name="provider" aria-label="{{ translate('provider') }}">
                    <option value="">{{ translate('provider') }}: {{ translate('all') }}</option>
                    @foreach ($providers as $provider)
                        <option value="{{ $provider->value }}" @selected($input->provider === $provider->value)>{{ $provider->label() }}</option>
                    @endforeach
                    <option value="{{ ProfitFilters::NO_PROVIDER }}" @selected($input->provider === ProfitFilters::NO_PROVIDER)>{{ translate('no_provider') }}</option>
                </select>
                @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => $input->seller])
                <button class="k-btn k-btn--primary" type="submit" data-k-cost-send>{{ translate('filter') }}</button>
                <a class="k-round" href="{{ route('admin.operational-costs.profit.index', ['dimension' => $input->dimension]) }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>
            </span>
        </form>

        @if ($input->period->wasInvalid)
            <p class="k-cost-word is-warning" role="alert"><x-k.icon name="calendar" :size="17" /><span>{{ translate('the_dates_were_not_valid_the_current_month_is_shown') }}</span></p>
        @endif
        @include('admin-views.operational-costs.partials._truncated-notice', ['report' => $report])
        @include('admin-views.operational-costs.partials._gaps-notice', ['gaps' => $totals->gaps])

        <section class="k-pane k-night k-stage k-fallstage" aria-label="{{ translate('from_what_was_sold_to_what_stays') }}">
            <div class="k-fallstage__figures" style="--k-digits:{{ $digits }}">
                <x-k.stat :label="translate('recognised_revenue')" :value="$money($totals->revenueKnown() ? $totals->revenue : null)" :caption="$withGaps($isProduct ? '' : translate('sales') . ': ' . $totals->orders)" />
                <x-k.stat :label="translate('estimated_cost')" :value="$money($totals->estimatedCost)" :caption="$withGaps($completeness($totals->incompleteEstimated, $totals->missingCosts))" />
                <x-k.stat :label="translate('actual_cost')" :value="$money($totals->actualCost)" :caption="$withGaps($completeness($totals->incompleteActual, $totals->missingCosts))" />
                <x-k.stat :label="translate('estimated_profit')" :value="$money($totals->estimatedProfit())" :caption="$withGaps(translate('margin') . ': ' . CostFormat::percent($totals->estimatedMarginPercent()))" />
                <x-k.stat :label="translate('actual_profit')" :value="$money($totals->actualProfit())" :caption="$withGaps(translate('margin') . ': ' . CostFormat::percent($totals->actualMarginPercent()))" />
            </div>
            <div class="k-fallstage__falls">
                @if ($table->lines === [])
                    <x-k.empty scene="bag_empty" :title="translate('no_sales_in_this_period')" :text="translate('no_sales_in_this_period_help')" />
                @elseif ($totals->revenueKnown())
                    @include('admin-views.operational-costs.partials._falls', ['falls' => $falls, 'revenue' => $totals->revenue, 'range' => $range])
                @endif
                <div class="k-fallstage__key">
                    @include('admin-views.operational-costs.partials._fills', ['unknown' => false])
                    <p><span>{{ translate('estimated_cost_includes_estimates') }}</span> <span>{{ translate('actual_cost_is_settled_charges_only') }}</span></p>
                </div>
                @if (! $totals->disputedCost->isZero())
                    <p class="k-fallstage__apart">{{ translate('disputed_costs_are_in_neither_figure') }}: <span class="k-num">{{ $money($totals->disputedCost) }}</span></p>
                @endif
            </div>
            @include('admin-views.operational-costs.partials._uncosted-notice', ['report' => $report])
        </section>

        <section class="k-pane k-gains" aria-label="{{ translate('profitability') }}">
            <header class="k-gains__head">
                <x-k.way :label="translate('who_made_the_profit')">
                    @foreach ($dimensions as $dimension)
                        <x-k.way-to :href="route('admin.operational-costs.profit.index', $input->parameters(['dimension' => $dimension]))" :open="$input->dimension === $dimension">{{ CostLabels::of('profit_dimension', $dimension) }}</x-k.way-to>
                    @endforeach
                </x-k.way>
                <span class="k-note">{{ $currency }}</span>
            </header>
            @if ($isProduct)
                <p class="k-gains__note" role="note">{{ translate('product_profit_counts_the_costs_the_ledger_holds_note') }}</p>
            @endif
            @if (count($table->lines) > $lineLimit)
                <p class="k-cost-word is-warning" role="alert"><x-k.icon name="list" :size="17" /><span>{{ CostLabels::filled(translate('only_the_first_lines_are_listed_the_totals_count_all_of_them'), ['shown' => $lineLimit, 'total' => count($table->lines)]) }}</span></p>
            @endif
            @if ($lines === [])
                <x-k.empty icon="coins" :title="translate('no_sales_in_this_period')" :text="translate('no_sales_in_this_period_help')">
                    @if ($narrowed)
                        <x-slot:action><a class="k-btn" href="{{ route('admin.operational-costs.profit.index', ['dimension' => $input->dimension] + $range) }}">{{ translate('reset') }}</a></x-slot:action>
                    @endif
                </x-k.empty>
            @else
                <div class="k-table-wrap table-responsive">
                    <table class="k-table k-table--folds k-gains__lines">
                        <thead><tr>
                            <th>{{ CostLabels::of('profit_dimension', $input->dimension) }}</th>
                            <th class="k-table__num">{{ $isProduct ? translate('units') : translate('sales') }}</th>
                            <th class="k-table__num"><a href="{{ $sortLink('revenue') }}">{{ translate('revenue') }}</a>@include('admin-views.operational-costs.partials._sorted', ['isSorted' => $input->sort === 'revenue', 'isAscending' => $input->ascending])</th>
                            <th class="k-table__num">{{ translate('estimated_cost') }}</th>
                            <th class="k-table__num">{{ translate('actual_cost') }}</th>
                            <th class="k-table__num"><a href="{{ $sortLink('estimated_profit') }}">{{ translate('estimated_profit') }}</a>@include('admin-views.operational-costs.partials._sorted', ['isSorted' => $input->sort === 'estimated_profit', 'isAscending' => $input->ascending])</th>
                            <th class="k-table__num"><a href="{{ $sortLink('actual_profit') }}">{{ translate('actual_profit') }}</a>@include('admin-views.operational-costs.partials._sorted', ['isSorted' => $input->sort === 'actual_profit', 'isAscending' => $input->ascending])</th>
                        </tr></thead>
                        <tbody>
                        @foreach ($lines as $line)
                            @php $isUncosted = $isProduct && $line->missing === 0 && $line->estimatedCost()?->isZero() && $line->actualCost()?->isZero(); @endphp
                            <tr>
                                <td class="k-cell--key">
                                    @if ($isOrder)
                                        <a href="{{ route('admin.operational-costs.profit.order', ['type' => $line->subjectType(), 'id' => $line->subjectId()]) }}">{{ $line->label }}</a>
                                        <span class="k-table__under k-gains__of"><time datetime="{{ $line->source->occurredOn }}">{{ dateForItsReaders($line->source->occurredOn, 'j M Y') }}</time><span>{{ CostLabels::channel($line->source->salesChannel) }}</span><span>{{ CostLabels::of('sale_state', $line->source->state) }}</span></span>
                                    @elseif ($isProduct)
                                        @if ($line->key === 'unallocated')
                                            {{ translate('costs_that_could_not_be_split_between_products') }}
                                        @else
                                            <span class="k-gains__product"><bdi>{{ $line->label !== '' ? $line->label : translate('product') }}</bdi> <small>#{{ $line->key }}</small></span>
                                        @endif
                                    @elseif ($input->dimension === ProfitAggregator::BY_CHANNEL)
                                        {{ CostLabels::channel($line->key) }}
                                    @else
                                        {{ CostLabels::provider($line->key) }}
                                    @endif
                                    @if (! $isUncosted && $line->estimatedCost() !== null && $line->revenue()?->isPositive())
                                        <i class="k-keeps" aria-hidden="true" style="--k-wide:{{ CostStep::share(part: $line->estimatedCost(), whole: $line->revenue()) }};--k-sure:{{ CostStep::share(part: $line->actualCost(), whole: $line->estimatedCost()) }}"><i></i></i>
                                    @elseif ($isUncosted)
                                        <span class="k-table__under k-gains__none">{{ translate('no_cost_is_recorded_for_it') }}</span>
                                    @endif
                                </td>
                                <td class="k-table__num k-num">{{ $isProduct ? $line->units : $line->orders }}</td>
                                <td class="k-table__num k-num">{{ $figure($line->revenue()) }}</td>
                                <td class="k-table__num k-num">{{ $figure($line->estimatedCost()) }}</td>
                                <td class="k-table__num k-num">{{ $figure($line->actualCost()) }}</td>
                                @if ($isProduct)
                                    <td class="k-table__num">@include('admin-views.operational-costs.partials._profit-figure', ['profit' => $line->estimatedProfit(), 'margin' => $isUncosted ? null : $line->estimatedMarginPercent(), 'completeness' => $line->missing > 0 ? CostLabels::completeness(0, $line->missing) : null, 'complete' => $line->missing === 0, 'gaps' => $line->gaps()])</td>
                                    <td class="k-table__num">@include('admin-views.operational-costs.partials._profit-figure', ['profit' => $line->actualProfit(), 'margin' => $isUncosted ? null : $line->actualMarginPercent(), 'completeness' => $line->missing > 0 ? CostLabels::completeness(0, $line->missing) : null, 'complete' => $line->missing === 0, 'gaps' => $line->gaps()])</td>
                                @else
                                    <td class="k-table__num">@include('admin-views.operational-costs.partials._profit-figure', ['profit' => $line->estimatedProfit(), 'margin' => $line->estimatedMarginPercent(), 'completeness' => $line->costed ? CostLabels::lineCompleteness($line, settled: false) : translate('nothing_recorded'), 'complete' => $line->complete(settled: false), 'gaps' => $line->gaps()])</td>
                                    <td class="k-table__num">@include('admin-views.operational-costs.partials._profit-figure', ['profit' => $line->actualProfit(), 'margin' => $line->actualMarginPercent(), 'completeness' => $line->costed ? CostLabels::lineCompleteness($line, settled: true) : translate('nothing_recorded'), 'complete' => $line->complete(settled: true), 'gaps' => $line->gaps()])</td>
                                @endif
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
