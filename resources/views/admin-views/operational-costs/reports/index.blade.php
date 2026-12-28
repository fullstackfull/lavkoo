@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\InvoiceFilters')
@use('App\Services\OperationalCosts\Reports\ProfitFilters')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\SellerScope')

@section('title', translate('cost_reports'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('cost_reports')" :subtitle="translate('cost_reports_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')" />

        @include('admin-views.operational-costs.partials._module-state')

        <div class="k-questions">
            <article aria-labelledby="report-profit">
                @include('admin-views.operational-costs.partials._file-drawn', ['report' => 'profit', 'columns' => [translate('name'), translate('revenue'), translate('estimated_cost'), translate('actual_profit')]])
                <div>
                    <h2 id="report-profit">{{ translate('question_what_was_left_of_the_sales') }}</h2>
                    <p><b>{{ CostLabels::of('report_title', 'profit') }}</b> {{ CostLabels::of('report_help', 'profit') }}</p>
                    <form method="GET" action="{{ route('admin.operational-costs.reports.export', 'profit') }}">
                        <div class="k-questions__asks">
                            <label class="k-day k-cost-day" for="profit-from">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('from')])<input type="date" id="profit-from" name="from" value="{{ $from }}" required></label>
                            <label class="k-day k-cost-day" for="profit-to">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('to')])<input type="date" id="profit-to" name="to" value="{{ $to }}" required></label>
                            <label class="k-questions__by" for="profit-dimension"><span>{{ translate('group_by') }}</span>
                                <select class="k-pick" id="profit-dimension" name="dimension">
                                    @foreach ($dimensions as $dimension)
                                        <option value="{{ $dimension }}">{{ CostLabels::of('profit_dimension', $dimension) }}</option>
                                    @endforeach
                                </select></label>
                            <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="download" :size="16" />{{ translate('download_csv') }}</button>
                        </div>
                        <details class="k-book-ask__more">
                            <summary><x-k.icon name="filter" :size="15" />{{ translate('more_ways_to_narrow_the_list') }}</summary>
                            <div>
                                <x-k.field :label="translate('sales_channel')" for="profit-channel">
                                    <select class="k-select" id="profit-channel" name="channel">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($channels as $channel)
                                            <option value="{{ $channel->value }}">{{ translate($channel->labelKey()) }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <x-k.field :label="translate('channel_account')" for="profit-account">
                                    <select class="k-select" id="profit-account" name="account">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($accounts as $accountId => $accountName)
                                            <option value="{{ $accountId }}">{{ $accountName }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <x-k.field :label="translate('provider')" for="profit-provider">
                                    <select class="k-select" id="profit-provider" name="provider">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($fulfillmentProviders as $provider)
                                            <option value="{{ $provider->value }}">{{ $provider->label() }}</option>
                                        @endforeach
                                        <option value="{{ ProfitFilters::NO_PROVIDER }}">{{ translate('no_provider') }}</option>
                                    </select>
                                </x-k.field>
                            </div>
                        </details>
                    </form>
                </div>
            </article>

            <article aria-labelledby="report-entries">
                @include('admin-views.operational-costs.partials._file-drawn', ['report' => 'entries', 'columns' => [translate('date'), translate('component'), translate('state'), translate('amount')]])
                <div>
                    <h2 id="report-entries">{{ translate('question_what_did_everything_cost') }}</h2>
                    <p><b>{{ CostLabels::of('report_title', 'entries') }}</b> {{ CostLabels::of('report_help', 'entries') }}</p>
                    <form method="GET" action="{{ route('admin.operational-costs.reports.export', 'entries') }}">
                        <div class="k-questions__asks">
                            <label class="k-day k-cost-day" for="entries-from">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('from')])<input type="date" id="entries-from" name="from" value="{{ $from }}"></label>
                            <label class="k-day k-cost-day" for="entries-to">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('to')])<input type="date" id="entries-to" name="to" value="{{ $to }}"></label>
                            @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => SellerScope::PLATFORM])
                            <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="download" :size="16" />{{ translate('download_csv') }}</button>
                        </div>
                        <details class="k-book-ask__more">
                            <summary><x-k.icon name="filter" :size="15" />{{ translate('more_ways_to_narrow_the_list') }}</summary>
                            <div>
                                <x-k.field :label="translate('component')" for="entries-component">
                                    <select class="k-select" id="entries-component" name="component">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($components as $costComponent)
                                            <option value="{{ $costComponent->value }}">{{ translate($costComponent->labelKey()) }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <x-k.field :label="translate('state')" for="entries-state">
                                    <select class="k-select" id="entries-state" name="state">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($states as $state)
                                            <option value="{{ $state->value }}">{{ translate($state->labelKey()) }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <x-k.field :label="translate('provider')" for="entries-provider">
                                    <select class="k-select" id="entries-provider" name="provider">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($providers as $provider)
                                            <option value="{{ $provider }}">{{ CostLabels::provider($provider) }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <x-k.field :label="translate('sales_channel')" for="entries-channel">
                                    <select class="k-select" id="entries-channel" name="channel">
                                        <option value="">{{ translate('all') }}</option>
                                        @foreach ($channels as $channel)
                                            <option value="{{ $channel->value }}">{{ translate($channel->labelKey()) }}</option>
                                        @endforeach
                                    </select>
                                </x-k.field>
                                <p class="k-book-ask__whose"><label class="k-book-ask__past" for="entries-history"><input class="form-check-input" type="checkbox" id="entries-history" name="history" value="1">{{ translate('include_history_replaced_entries') }}</label></p>
                            </div>
                        </details>
                    </form>
                </div>
            </article>

            <article aria-labelledby="report-missing">
                @include('admin-views.operational-costs.partials._file-drawn', ['report' => 'missing', 'columns' => [translate('date'), translate('component'), translate('missing_reason'), translate('amount')]])
                <div>
                    <h2 id="report-missing">{{ translate('question_which_costs_are_still_unknown') }}</h2>
                    <p><b>{{ CostLabels::of('report_title', 'missing') }}</b> {{ CostLabels::of('report_help', 'missing') }}</p>
                    <form method="GET" action="{{ route('admin.operational-costs.reports.export', 'missing') }}">
                        <div class="k-questions__asks">
                            <label class="k-day k-cost-day" for="missing-from">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('from')])<input type="date" id="missing-from" name="from" value="{{ $from }}"></label>
                            <label class="k-day k-cost-day" for="missing-to">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('to')])<input type="date" id="missing-to" name="to" value="{{ $to }}"></label>
                            <label class="k-questions__by" for="missing-provider"><span>{{ translate('provider') }}</span>
                                <select class="k-pick" id="missing-provider" name="provider">
                                    <option value="">{{ translate('all') }}</option>
                                    @foreach ($providers as $provider)
                                        <option value="{{ $provider }}">{{ CostLabels::provider($provider) }}</option>
                                    @endforeach
                                </select></label>
                            <label class="k-questions__by" for="missing-seller"><span>{{ translate('books_of') }}</span>
                                <select class="k-pick" id="missing-seller" name="seller">
                                    @foreach ($sellers as $sellerOption)
                                        <option value="{{ $sellerOption }}">{{ SellerScope::label($sellerOption) }}</option>
                                    @endforeach
                                    <option value="{{ SellerScope::ALL }}">{{ translate('all_sellers') }}</option>
                                </select></label>
                            <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="download" :size="16" />{{ translate('download_csv') }}</button>
                        </div>
                    </form>
                </div>
            </article>

            <article aria-labelledby="report-invoices">
                @include('admin-views.operational-costs.partials._file-drawn', ['report' => 'invoices', 'columns' => [translate('invoice_number'), translate('Company_Name'), translate('total'), translate('status')]])
                <div>
                    <h2 id="report-invoices">{{ translate('question_what_did_the_companies_bill') }}</h2>
                    <p><b>{{ CostLabels::of('report_title', 'invoices') }}</b> {{ CostLabels::of('report_help', 'invoices') }}</p>
                    <form method="GET" action="{{ route('admin.operational-costs.reports.export', 'invoices') }}">
                        <div class="k-questions__asks">
                            <label class="k-questions__by" for="invoices-from"><span>{{ translate('invoice_date_from') }}</span>
                                <span class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => ''])<input type="date" id="invoices-from" name="from"></span></label>
                            <label class="k-questions__by" for="invoices-to"><span>{{ translate('invoice_date_to') }}</span>
                                <span class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => ''])<input type="date" id="invoices-to" name="to"></span></label>
                            <label class="k-questions__by" for="invoices-provider"><span>{{ translate('company_code') }}</span>
                                <select class="k-pick" id="invoices-provider" name="provider">
                                    <option value="">{{ translate('all') }}</option>
                                    @foreach ($invoiceProviders as $provider)
                                        <option value="{{ $provider }}">{{ $provider }}</option>
                                    @endforeach
                                </select></label>
                            <label class="k-questions__by" for="invoices-status"><span>{{ translate('status') }}</span>
                                <select class="k-pick" id="invoices-status" name="status">
                                    <option value="">{{ translate('all') }}</option>
                                    @foreach ($invoiceStatuses as $status)
                                        <option value="{{ $status }}">{{ $status === InvoiceFilters::UNAPPROVED ? translate('not_approved_yet') : CostLabels::of('invoice_status', $status) }}</option>
                                    @endforeach
                                </select></label>
                            <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="download" :size="16" />{{ translate('download_csv') }}</button>
                        </div>
                    </form>
                </div>
            </article>
        </div>

        <p class="k-cost-help">{{ translate('exports_note_utf8_excel_and_formulas') }}</p>
    </div>
@endsection
