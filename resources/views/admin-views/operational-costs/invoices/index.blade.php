@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\InvoiceFilters')

@section('title', translate('invoices_and_reconciliation'))

@section('content')
    <x-k.area name="costs" script />
    @php $narrowed = $filters->provider || $filters->kind || $filters->possibleDuplicates || $filters->openDifferences; @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('invoices_and_reconciliation')" :subtitle="translate('invoices_and_reconciliation_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')">
            <x-slot:actions>
                <a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.invoices.create') }}"><x-k.icon name="plus" :size="16" />{{ translate('add_an_invoice') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        <form method="GET" action="{{ route('admin.operational-costs.invoices.index') }}" class="k-cost-ask k-book-ask">
            <label class="k-book-ask__find" for="filter-q"><x-k.icon name="search" :size="17" /><span class="visually-hidden">{{ translate('search') }}</span>
                <input id="filter-q" name="q" value="{{ $filters->search }}" placeholder="{{ translate('invoice_number_or_company') }}" autocomplete="off"></label>
            @include('admin-views.operational-costs.partials._days', ['from' => $filters->from?->toDateString(), 'to' => $filters->to?->toDateString()])
            <select class="k-pick" id="filter-status" name="status" aria-label="{{ translate('status') }}">
                <option value="">{{ translate('status') }}: {{ translate('all') }}</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status }}" @selected($filters->status === $status)>{{ $status === InvoiceFilters::UNAPPROVED ? translate('not_approved_yet') : CostLabels::of('invoice_status', $status) }}</option>
                @endforeach
            </select>
            <button class="k-btn" type="submit">{{ translate('filter') }}</button>
            <a class="k-round" href="{{ route('admin.operational-costs.invoices.index') }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>
            <details class="k-book-ask__more" @if ($narrowed) open @endif>
                <summary><x-k.icon name="filter" :size="15" />{{ translate('more_ways_to_narrow_the_list') }}</summary>
                <div>
                    <x-k.field :label="translate('company_code')" for="filter-provider">
                        <select class="k-select" id="filter-provider" name="provider">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($providers as $provider)
                                <option value="{{ $provider }}" @selected($filters->provider === $provider)>{{ $provider }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('invoice_kind')" for="filter-kind">
                        <select class="k-select" id="filter-kind" name="kind">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($kinds as $kind)
                                <option value="{{ $kind }}" @selected($filters->kind === $kind)>{{ CostLabels::of('invoice_kind', $kind) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <p class="k-book-ask__whose">
                        @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => $filters->seller])
                        <label class="k-book-ask__past" for="filter-duplicate"><input class="form-check-input" type="checkbox" id="filter-duplicate" name="duplicate" value="1" @checked($filters->possibleDuplicates)>{{ translate('possible_duplicates_only') }}</label>
                        <label class="k-book-ask__past" for="filter-differences"><input class="form-check-input" type="checkbox" id="filter-differences" name="differences" value="1" @checked($filters->openDifferences)>{{ translate('with_open_differences_only') }}</label>
                    </p>
                </div>
            </details>
        </form>

        @if ($invoices->isEmpty() && ($filters->search || $filters->status || $filters->from || $filters->to || $narrowed))
            <x-k.empty scene="search_none" :title="translate('nothing_here_matches_the_filters')" :text="translate('nothing_here_matches_the_filters_help')" />
        @elseif ($invoices->isEmpty())
            <x-k.empty scene="receipt" :title="translate('no_invoices_yet')" :text="translate('no_invoices_yet_help')">
                <x-slot:action>
                    <a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.invoices.create') }}">{{ translate('add_an_invoice') }}</a>
                </x-slot:action>
            </x-k.empty>
        @else
            <ol class="k-post">
                @foreach ($invoices as $invoice)
                    @php $come = $lines[$invoice->id]; @endphp
                    <li class="is-{{ $invoice->status }}">
                        <div class="k-post__sheet">
                            <a href="{{ route('admin.operational-costs.invoices.show', $invoice->id) }}"><bdi>{{ $invoice->invoice_number }}</bdi></a>
                            <span class="k-post__state">{{ CostLabels::of('invoice_status', $invoice->status) }}</span>
                            <strong class="k-num">{{ CostFormat::amount($invoice->total, $invoice->currency) }}</strong>
                        </div>
                        <div class="k-post__cover">
                            <h2><bdi>{{ $invoice->party_name }}</bdi></h2>
                            <p><span>{{ CostLabels::invoiceKind($invoice->kind) }}</span> <time datetime="{{ $invoice->invoice_date->toDateString() }}">{{ dateForItsReaders($invoice->invoice_date, 'j M Y') }}</time></p>
                            @if ($invoice->period_start && $invoice->period_end)
                                <p>{{ translate('period') }}: <span>{{ dateForItsReaders($invoice->period_start, 'j M Y') }}</span> – <span>{{ dateForItsReaders($invoice->period_end, 'j M Y') }}</span></p>
                            @endif
                            <div class="k-post__lines">
                                <span>{{ CostLabels::counted($invoice->items_count, translate('number_of_lines')) }}</span>
                                <ul>
                                    @foreach ($come['states'] as $match => $count)
                                        <li class="is-{{ $match }}" style="--k-lines:{{ $count }}">{{ CostLabels::counted($count, CostLabels::of('invoice_item_match', $match)) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                            @if ($come['waiting'] > 0)
                                <p class="k-post__waits"><x-k.icon name="alert" :size="15" />{{ CostLabels::counted($come['waiting'], translate('open_reconciliation_differences')) }}</p>
                            @endif
                            @if ($invoice->duplicate_of_id)
                                <p class="k-post__waits"><x-k.icon name="copy" :size="15" /><span>{{ translate('looks_like_invoice') }} <a href="{{ route('admin.operational-costs.invoices.show', $invoice->duplicate_of_id) }}">#{{ $invoice->duplicate_of_id }}</a></span></p>
                            @endif
                            @if ($invoice->seller_id !== 0)
                                <p>{{ translate('books_of') }}: @include('admin-views.operational-costs.partials._seller', ['seller' => $invoice->seller_id])</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
            @if ($invoices->hasPages())
                <footer class="k-book__foot">{{ $invoices->links() }}</footer>
            @endif
        @endif
    </div>
@endsection
