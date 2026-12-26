@extends('layouts.admin.app')

@use('App\Services\Markets\MarketSetup')
@use('App\Services\Storefront\StorefrontPreflight')

@php
    $code = $setup['code'];
    $title = $setup['name'] . ' · ' . $code;
    $keys = array_column($setup['steps'], 'key');
    $position = array_search($step, $keys, true);
    $current = $setup['steps'][$position];
    $isRetired = $setup['is_retired'];
    $mayDescribe = $setup['may_be_changed'] && !$isRetired;
    $mayPrepare = !$setup['is_shipped'] && !$isRetired;
    $mayPrepareItsCountry = $setup['country_is_prepared_here'] && !$isRetired;
@endphp

@section('title', $title)

@section('content')
    <div class="content container-fluid">
        <x-k.page-header :title="$title" :subtitle="translate('setup_of_the_market')">
            <x-slot:actions>
                @include('admin-views.storefronts.markets.partials._state', ['market' => $setup])
                <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.storefronts.markets.index') }}">{{ translate('register_of_markets') }}</a>
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.storefronts.markets.partials._errors')

        @if ($isRetired)
            <div class="alert alert-warning fs-12" role="note" data-retired>{{ translate('this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read') }}: {{ $setup['retired_by'] }}: {{ $setup['retired_reason'] }}</div>
        @elseif ($setup['is_shipped'])
            <div class="alert alert-info fs-12" role="note">{{ translate('the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were') }}</div>
        @elseif (!$setup['country_is_prepared_here'])
            <div class="alert alert-info fs-12" role="note">{{ translate('the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there') }}</div>
        @endif

        <div class="row g-3">
            <div class="col-lg-4 col-xl-3">
                <x-k.card :padded="false">
                    <nav class="list-group list-group-flush" style="--bs-list-group-active-bg: var(--k-accent); --bs-list-group-active-border-color: var(--k-accent); --bs-list-group-active-color: var(--k-accent-contrast)" aria-label="{{ translate('steps') }}">
                        @foreach ($setup['steps'] as $index => $one)
                            <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 {{ $one['key'] === $step ? 'active' : '' }}"
                               @if ($one['key'] === $step) aria-current="step" @endif
                               data-step="{{ $one['key'] }}" data-missing="{{ count($one['unmet']) }}"
                               href="{{ route('admin.storefronts.markets.setup', [$code, $one['key']]) }}">
                                <span><span class="k-num me-1">{{ $index + 1 }}</span> {{ $one['name'] }}</span>
                                @if ($one['prerequisites'] !== [])
                                    <x-k.badge :tone="$one['unmet'] === [] ? 'success' : 'danger'" :dot="false">{{ $one['unmet'] === [] ? translate('is_complete') : translate('is_missing') . ' ' . count($one['unmet']) }}</x-k.badge>
                                @endif
                            </a>
                        @endforeach
                    </nav>
                </x-k.card>
            </div>

            <div class="col-lg-8 col-xl-9">
                @if ($current['prerequisites'] !== [])
                    <x-k.card :title="translate('what_this_step_needs')" class="mb-3">
                        <ul class="list-unstyled p-0 mb-0">
                            @foreach ($current['prerequisites'] as $prerequisite)
                                @php $isUnmet = in_array($prerequisite, $current['unmet'], true); @endphp
                                <li class="mb-2" data-prerequisite="{{ $prerequisite }}" data-met="{{ $isUnmet ? 'no' : 'yes' }}">
                                    <x-k.badge :tone="$isUnmet ? 'danger' : 'success'" :dot="false">{{ $isUnmet ? translate('is_missing') : translate('is_complete') }}</x-k.badge>
                                    {{ StorefrontPreflight::label($prerequisite) }}
                                    @if ($isUnmet && $step === MarketSetup::REVIEW)
                                        @foreach (MarketSetup::STEPS as $key => $meets)
                                            @if (in_array($prerequisite, $meets, true))
                                                <a class="fs-12" href="{{ route('admin.storefronts.markets.setup', [$code, $key]) }}">{{ translate('go_to_the_step') }}</a>
                                            @endif
                                        @endforeach
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </x-k.card>
                @endif

                @include('admin-views.storefronts.markets.steps._' . str_replace('_', '-', $step))

                @if ($screens !== [])
                    <x-k.card :title="translate('screens_where_the_rest_is_done')" class="mb-3">
                        <div class="d-flex flex-wrap gap-2">
                            @foreach ($screens as $screen)
                                <a class="btn btn-outline-secondary btn-sm" href="{{ $screen['url'] }}">{{ $screen['label'] }}</a>
                            @endforeach
                        </div>
                    </x-k.card>
                @endif

                <div class="d-flex justify-content-between gap-2">
                    @if ($position > 0)
                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('admin.storefronts.markets.setup', [$code, $keys[$position - 1]]) }}">{{ translate('previous_step') }}</a>
                    @endif
                    @if ($position < count($keys) - 1)
                        <a class="btn btn-outline-primary btn-sm ms-auto" href="{{ route('admin.storefronts.markets.setup', [$code, $keys[$position + 1]]) }}">{{ translate('next_step') }}</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
