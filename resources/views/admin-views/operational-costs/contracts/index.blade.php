@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\SellerScope')
@use('App\Enums\OperationalCosts\ContractStatus')
@use('App\Services\OperationalCosts\ContractService')

@section('title', translate('cost_contracts'))

@section('content')
    <x-k.area name="costs" script />
    @php $narrowed = $filters['party_type'] || $filters['provider'] || $filters['seller'] !== SellerScope::PLATFORM; @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('cost_contracts')" :subtitle="translate('cost_contracts_subtitle')" :back="route('admin.operational-costs.index')" :back-label="translate('operational_costs_overview')">
            <x-slot:actions>
                <a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.contracts.create') }}"><x-k.icon name="plus" :size="16" />{{ translate('new_contract') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        <form method="GET" action="{{ route('admin.operational-costs.contracts.index') }}" class="k-cost-ask k-book-ask">
            <label class="k-book-ask__find" for="filter-q"><x-k.icon name="search" :size="17" /><span class="visually-hidden">{{ translate('search') }}</span>
                <input id="filter-q" name="q" value="{{ $filters['q'] }}" placeholder="{{ translate('company_reference_or_code') }}" autocomplete="off"></label>
            <select class="k-pick" id="filter-status" name="status" aria-label="{{ translate('status') }}">
                <option value="">{{ translate('status') }}: {{ translate('all') }}</option>
                @foreach (ContractStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ translate($status->labelKey()) }}</option>
                @endforeach
            </select>
            <button class="k-btn" type="submit">{{ translate('filter') }}</button>
            <a class="k-round" href="{{ route('admin.operational-costs.contracts.index') }}" aria-label="{{ translate('reset') }}" data-k-tip="{{ translate('reset') }}"><x-k.icon name="undo" :size="17" /></a>
            <details class="k-book-ask__more" @if ($narrowed) open @endif>
                <summary><x-k.icon name="filter" :size="15" />{{ translate('more_ways_to_narrow_the_list') }}</summary>
                <div>
                    <x-k.field :label="translate('kind_of_company')" for="filter-party-type">
                        <select class="k-select" id="filter-party-type" name="party_type">
                            <option value="">{{ translate('all') }}</option>
                            @foreach (ContractService::PARTY_TYPES as $partyType)
                                <option value="{{ $partyType }}" @selected($filters['party_type'] === $partyType)>{{ CostLabels::of('party_type', $partyType) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('company_code')" for="filter-provider">
                        <select class="k-select" id="filter-provider" name="provider">
                            <option value="">{{ translate('all') }}</option>
                            @foreach ($providers as $provider)
                                <option value="{{ $provider }}" @selected($filters['provider'] === $provider)>{{ $provider }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <p class="k-book-ask__whose">
                        @include('admin-views.operational-costs.partials._seller-filter', ['sellers' => $sellers, 'selected' => $filters['seller']])
                    </p>
                </div>
            </details>
        </form>

        @if ($contracts->isEmpty() && ($filters['q'] || $filters['status'] || $narrowed))
            <x-k.empty scene="search_none" :title="translate('nothing_here_matches_the_filters')" :text="translate('nothing_here_matches_the_filters_help')" />
        @elseif ($contracts->isEmpty())
            <x-k.empty scene="rings_link" :title="translate('no_contracts_yet')" :text="translate('no_contracts_yet_help')">
                <x-slot:action>
                    <a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.contracts.create') }}">{{ translate('new_contract') }}</a>
                </x-slot:action>
            </x-k.empty>
        @else
            <section class="k-terms" style="--k-today:{{ $line->today() }}" aria-label="{{ translate('cost_contracts') }}">
                <div class="k-terms__days" aria-hidden="true">
                    <div>
                        @foreach ($line->marks() as $mark)
                            @continue(abs($mark['at'] - $line->today()) < 11 || $mark['at'] > 90)
                            <span style="--k-at:{{ $mark['at'] }}">{{ dateForItsReaders($mark['day'], 'M Y') }}</span>
                        @endforeach
                        <b>{{ translate('today') }}</b>
                    </div>
                </div>
                @foreach ($contracts->groupBy('root_id') as $versions)
                    @php $newest = $versions->first(); @endphp
                    <article class="k-terms__with">
                        <header>
                            <h2><bdi>{{ $newest->party_name }}</bdi></h2>
                            <p><span>{{ CostLabels::of('party_type', $newest->party_type) }}</span> <span dir="ltr">{{ $newest->provider_code }}</span></p>
                            @if ($newest->reference)<p><span>{{ translate('contract_reference') }}: <bdi>{{ $newest->reference }}</bdi></span></p>@endif
                            @if ($filters['seller'] !== SellerScope::PLATFORM)<p><span>{{ translate('books_of') }}: @include('admin-views.operational-costs.partials._seller', ['seller' => $newest->seller_id])</span></p>@endif
                        </header>
                        <ol>
                            @foreach ($versions as $contract)
                                @php $place = $line->place($contract); @endphp
                                <li class="is-{{ $contract->status->value }}">
                                    <a href="{{ route('admin.operational-costs.contracts.show', $contract->id) }}">
                                        <span class="k-terms__said">
                                            <b>v{{ $contract->version }}</b>
                                            <strong>{{ translate($contract->status->labelKey()) }}</strong>
                                            @include('admin-views.operational-costs.partials._from-to', ['from' => $contract->effective_from, 'to' => $contract->effective_to])
                                        </span>
                                        <span class="k-terms__rules">
                                            <span>{{ $contract->currency }}</span>
                                            <span @class(['is-none' => $contract->rules_count === 0])>{{ translate('price_rules') }}: {{ $contract->rules_count }}</span>
                                        </span>
                                        <i @class(['k-terms__bar', 'runs-on' => $place['runs_on']]) style="--k-at:{{ $place['at'] }};--k-wide:{{ $place['wide'] }}" aria-hidden="true"></i>
                                    </a>
                                </li>
                            @endforeach
                        </ol>
                    </article>
                @endforeach
            </section>
            {{ $contracts->links() }}
            <p class="k-cost-help">{{ translate('a_contract_starts_as_a_draft_with_no_price_in_it_note') }}</p>
        @endif
    </div>
@endsection
