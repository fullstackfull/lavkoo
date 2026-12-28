@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\CostState')
@use('App\Http\Controllers\Admin\OperationalCosts\EntryActions')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\EntryFilters')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')

@section('title', translate('cost_entries'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $classTab = !in_array($filters->view, [EntryFilters::VIEW_ALL, EntryFilters::VIEW_MISSING], true);
        $narrowed = $filters->component || $filters->costClass || $filters->provider || $filters->salesChannel || $filters->accountId || $filters->subjectType || $filters->includeHistory;
        $day = null;
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('cost_entries')" :subtitle="translate('cost_entries_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')">
            <x-slot:actions>
                <a class="k-btn" href="{{ route('admin.operational-costs.reports.index') }}"><x-k.icon name="download" :size="16" />{{ translate('cost_reports') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        <form method="GET" action="{{ route('admin.operational-costs.entries.index') }}" class="k-cost-ask k-book-ask">
            <input type="hidden" name="view" value="{{ $filters->view }}">
            <label class="k-book-ask__find" for="filter-q"><x-k.icon name="search" :size="17" /><span class="visually-hidden">{{ translate('search_by_reference') }}</span>
                <input id="filter-q" name="q" value="{{ $filters->search }}" placeholder="{{ translate('search_by_reference') }}" autocomplete="off"></label>
            @include('admin-views.operational-costs.partials._days', ['from' => $filters->from?->toDateString(), 'to' => $filters->to?->toDateString()])
            @if ($filters->view !== EntryFilters::VIEW_MISSING)
                <select class="k-pick" id="filter-state" name="state" aria-label="{{ translate('state') }}">
                    <option value="">{{ translate('state') }}: {{ translate('all') }}</option>
                    @foreach ($states as $state)
                        <option value="{{ $state->value }}" @selected($filters->state === $state)>{{ translate($state->labelKey()) }}</option>
                    @endforeach
                </select>
            @endif
            <button class="k-btn k-btn--primary" type="submit">{{ translate('filter') }}</button>
            <a class="k-round" href="{{ route('admin.operational-costs.entries.index', ['view' => $filters->view]) }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>
            <details class="k-book-ask__more" @if ($narrowed) open @endif>
                <summary><x-k.icon name="filter" :size="15" />{{ translate('more_ways_to_narrow_the_list') }}</summary>
                <div>
                    <x-k.field :label="translate('component')" for="filter-component">
                        <select class="k-select" id="filter-component" name="component">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($components as $costComponent)
                                <option value="{{ $costComponent->value }}" @selected($filters->component === $costComponent)>{{ translate($costComponent->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    @unless ($classTab)
                        <x-k.field :label="translate('cost_class')" for="filter-class">
                            <select class="k-select" id="filter-class" name="class">
                                <option value="">{{ translate('all') }}</option>
                                @foreach ($classes as $class)
                                    <option value="{{ $class->value }}" @selected($filters->costClass === $class)>{{ translate($class->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </x-k.field>
                    @endunless
                    <x-k.field :label="translate('provider')" for="filter-provider">
                        <select class="k-select" id="filter-provider" name="provider">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($providers as $provider)
                                <option value="{{ $provider }}" @selected($filters->provider === $provider)>{{ CostLabels::provider($provider) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('sales_channel')" for="filter-channel">
                        <select class="k-select" id="filter-channel" name="channel">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($channels as $channel)
                                <option value="{{ $channel->value }}" @selected($filters->salesChannel === $channel->value)>{{ translate($channel->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('channel_account')" for="filter-account">
                        <select class="k-select" id="filter-account" name="account">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($accounts as $accountId => $accountName)
                                <option value="{{ $accountId }}" @selected($filters->accountId === (int) $accountId)>{{ $accountName }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('subject_type')" for="filter-subject">
                        <select class="k-select" id="filter-subject" name="subject">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($subjectTypes as $subjectType)
                                <option value="{{ $subjectType }}" @selected($filters->subjectType === $subjectType)>{{ CostLabels::of('entry_subject', $subjectType) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <p class="k-book-ask__whose">
                        @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => $filters->seller])
                        <label class="k-book-ask__past" for="filter-history"><input class="form-check-input" type="checkbox" id="filter-history" name="history" value="1" @checked($filters->includeHistory)>{{ translate('include_history_replaced_entries') }}</label>
                    </p>
                    <p class="k-cost-help">{{ translate('period_date_range_note') }}@if ($filters->from === null && $filters->to === null) {{ translate('every_date_is_shown') }}@endif</p>
                </div>
            </details>
        </form>

        <section class="k-pane k-book" aria-label="{{ translate('cost_entries') }}">
            @if ($summary !== [])
                <ul class="k-book__ribbons" style="--k-ribbons:{{ count($summary) }}" aria-label="{{ translate('totals_of_the_entries_listed') }}">
                    @foreach ($summary as $line)
                        <li class="is-{{ $line['state']->value }}">
                            @include('admin-views.operational-costs.partials._cost-state', ['state' => $line['state']])
                            <div>
                                <span class="k-num">{{ CostLabels::counted($line['entries'], translate('entries_in_the_book')) }}</span>
                                @if ($line['state'] === CostState::Missing)
                                    <span class="k-book__none">{{ translate('no_amount_a_missing_cost_is_not_a_zero') }}</span>
                                @else
                                    @foreach ($line['totals'] as $totalCurrency => $total)
                                        <strong class="k-num">{{ CostFormat::amount($total, $totalCurrency) }}</strong>
                                    @endforeach
                                    @if ($line['unconverted'] > 0)<small class="is-warning">{{ CostLabels::filled(translate('entries_left_out_no_exchange_rate'), ['count' => $line['unconverted']]) }}</small>@endif
                                    @if ($line['state'] === CostState::Disputed)<small>{{ translate('in_no_total_until_resolved') }}</small>@endif
                                    @if ($line['state'] === CostState::Estimated)<small>{{ translate('still_waiting_for_the_real_charge') }}</small>@endif
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            <x-k.way class="k-book__marks" :label="translate('cost_entries')">
                @foreach ($views as $view)
                    <x-k.way-to :href="route('admin.operational-costs.entries.index', $filters->parameters(['view' => $view, 'class' => null]))" :open="$filters->view === $view">{{ CostLabels::of('entries_view', $view) }}</x-k.way-to>
                @endforeach
            </x-k.way>

            @if ($entries->isEmpty())
                <x-k.empty scene="search_none" :title="translate('no_cost_entries_here')" :text="translate('no_cost_entries_here_help')" />
            @else
                <div class="k-table-wrap table-responsive">
                    <table class="k-table k-table--folds k-book__lines">
                        <thead><tr>
                            <th>{{ translate('component') }}</th><th>{{ translate('subject') }}</th><th>{{ translate('cost_came_from') }}</th>
                            <th>{{ translate('state') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th><span class="visually-hidden">{{ translate('action') }}</span></th>
                        </tr></thead>
                        <tbody>
                        @foreach ($entries as $entry)
                            @php
                                $drill = $entry->external_order_mapping_id !== null ? ['channel_order', $entry->external_order_mapping_id] : ($entry->order_id !== null ? ['order', $entry->order_id] : null);
                                $begins = $day !== $entry->period_date->toDateString();
                                $day = $entry->period_date->toDateString();
                            @endphp
                            @if ($begins)<tr class="k-book__day"><th colspan="6" scope="rowgroup"><time datetime="{{ $day }}">{{ dateForItsReaders($entry->period_date, 'j M Y') }}</time></th></tr>@endif
                            <tr @class(['text-muted' => !$entry->is_effective])>
                                <td class="k-cell--key"><b>{{ $entry->component() ? translate($entry->component()->labelKey()) : $entry->cost_component }}</b>
                                    <span class="k-table__under">{{ CostLabels::provider($entry->provider) }}</span></td>
                                <td><div>
                                    @if ($drill)
                                        <a href="{{ route('admin.operational-costs.profit.order', ['type' => $drill[0], 'id' => $drill[1]]) }}">{{ CostLabels::of('entry_subject', $entry->subject_type) }} #{{ $entry->subject_id }}</a>
                                    @else
                                        {{ CostLabels::of('entry_subject', $entry->subject_type) }} #{{ $entry->subject_id }}
                                    @endif
                                    <span class="k-table__under k-book__of">@if ($entry->sales_channel)<span>{{ CostLabels::channel($entry->sales_channel) }}</span>@endif @if ($entry->external_reference) <bdi>{{ $entry->external_reference }}</bdi>@endif @if ($entry->seller_id !== 0) <span>@include('admin-views.operational-costs.partials._seller', ['seller' => $entry->seller_id])</span>@endif</span>
                                </div></td>
                                <td><div>{{ CostLabels::of('entry_source', $entry->source) }}
                                    <span class="k-table__under k-book__of">
                                        @if ($entry->contract_id)<a href="{{ route('admin.operational-costs.contracts.show', $entry->contract_id) }}"><bdi>{{ $contracts[$entry->contract_id] ?? '#' . $entry->contract_id }} v{{ $entry->contract_version }}</bdi></a>@endif
                                        @if ($entry->allocation_status !== 'not_applicable')<span>{{ CostLabels::of('allocation_status', $entry->allocation_status) }}</span>@endif
                                    </span>
                                </div></td>
                                <td><div>
                                    @include('admin-views.operational-costs.partials._cost-state', ['state' => $entry->state])
                                    @unless ($entry->is_effective)
                                        <span class="k-table__under">{{ translate('replaced_by') }} @if ($entry->superseded_by_id)<a href="{{ route('admin.operational-costs.entries.show', $entry->superseded_by_id) }}">#{{ $entry->superseded_by_id }}</a>@endif</span>
                                    @endunless
                                    @if ($entry->approved_at)<span class="k-table__under">{{ translate('approved') }}</span>@endif
                                </div></td>
                                <td class="k-table__num">@include('admin-views.operational-costs.partials._entry-amount', ['entry' => $entry])
                                    @if ($entry->base_amount !== null && $entry->base_currency !== $entry->currency)<span class="k-table__under">{{ translate('base_amount') }}: <span class="k-num">{{ CostFormat::amount($entry->base_amount, $entry->base_currency) }}</span></span>@endif
                                </td>
                                <td class="k-book__acts">
                                    <div>
                                        @if (EntryActions::allows(EntryActions::APPROVE, $entry))
                                            <form method="POST" action="{{ route('admin.operational-costs.entries.approve', $entry->id) }}">@csrf
                                                <button class="k-round" type="submit" aria-label="{{ translate('approve') }}" data-k-tip="{{ translate('approve') }}"><x-k.icon name="check" :size="17" /></button></form>
                                        @endif
                                        <a class="k-round" href="{{ route('admin.operational-costs.entries.show', $entry->id) }}" aria-label="{{ translate('view') }} #{{ $entry->id }}" data-k-tip="{{ translate('view') }}"><x-k.icon name="chevron-end" :size="17" :directional="true" /></a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($entries->hasPages())
                <footer class="k-book__foot">{{ $entries->links() }}</footer>
            @endif
        </section>
    </div>
@endsection
