@extends('layouts.admin.app')

@use('App\Services\Markets\MarketSetup')
@use('App\Services\Markets\WhatAMarketNeeds')
@use('App\Services\Storefront\StorefrontPreflight')

@php
    $code = $setup['code'];
    $title = translate('setup_of_the_market') . ': ' . $setup['name'];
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
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="$title" :back="route('admin.storefronts.markets.index')" :backLabel="translate('register_of_markets')">
            <x-slot:actions>
                @include('admin-views.storefronts.markets.partials._state', ['market' => $setup])
                <x-k.flag :market="$code" :size="40" />
            </x-slot:actions>
        </x-k.page-header>

        {{-- The road to the opening: a stop for every step, and the door it leads to, which opens on the page of the storefronts and never here. --}}
        <nav class="k-night k-pane k-toward" aria-label="{{ translate('steps') }}">
            <svg viewBox="0 0 800 60" preserveAspectRatio="none" aria-hidden="true"><path d="M50 42C100 42 100 18 150 18S200 42 250 42 300 18 350 18 400 42 450 42 500 18 550 18 600 42 650 42 700 18 750 18" fill="none" stroke="currentColor" stroke-width="2" stroke-dasharray="2 7" stroke-linecap="round" vector-effect="non-scaling-stroke"/></svg>
            <ol>
                @foreach ($setup['steps'] as $index => $one)
                    <li>
                        <a @class(['is-missing' => $one['unmet'] !== [], 'is-done' => $one['unmet'] === [] && $one['prerequisites'] !== []])
                           @if ($one['key'] === $step) aria-current="step" @endif
                           data-step="{{ $one['key'] }}" data-missing="{{ count($one['unmet']) }}"
                           href="{{ route('admin.storefronts.markets.setup', [$code, $one['key']]) }}">
                            <i class="k-num" aria-hidden="true">@if ($one['key'] === MarketSetup::REVIEW)<x-k.icon name="arch" :size="20" />@elseif ($one['unmet'] === [] && $one['prerequisites'] !== [])<x-k.icon name="check" :size="18" />@else{{ $index + 1 }}@endif</i>
                            <b>{{ $one['name'] }}</b>
                            @if ($one['prerequisites'] === [])
                                <small>{{ translate('nothing_is_required_here') }}</small>
                            @else
                                <small>{{ $one['unmet'] === [] ? translate('is_complete') : translate('is_missing') }}@if ($one['unmet'] !== []): <span class="k-num">{{ count($one['unmet']) }}</span>@endif</small>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ol>
        </nav>

        @include('admin-views.storefronts.markets.partials._errors')
        @if ($isRetired)
            <x-k.word tone="warning"><p role="note" data-retired>{{ translate('this_market_is_retired_nobody_can_reach_it_and_everything_that_happened_there_can_still_be_read') }}: <bdi>{{ $setup['retired_by'] }}</bdi>: <span dir="auto">{{ $setup['retired_reason'] }}</span></p></x-k.word>
        @elseif ($setup['is_shipped'])
            <p class="k-toward__note" role="note"><x-k.icon name="info" :size="17" />{{ translate('the_configuration_describes_this_market_so_its_country_currency_and_companies_are_prepared_the_way_they_always_were') }}</p>
        @elseif (!$setup['country_is_prepared_here'])
            <p class="k-toward__note" role="note"><x-k.icon name="info" :size="17" />{{ translate('the_company_the_tax_and_the_ways_to_pay_of_this_country_are_shared_with_its_first_shop_and_are_prepared_there') }}</p>
        @endif

        @foreach ($notes as $note)
            <p class="k-toward__note" role="note" data-note><x-k.icon name="info" :size="17" />{{ $note }}</p>
        @endforeach

        <div @class(['k-stop', 'is-last' => $step === MarketSetup::REVIEW])>
            <div class="k-stop__work">
                @include('admin-views.storefronts.markets.steps._' . str_replace('_', '-', $step))
            </div>
            <aside class="k-stop__beside">
                @if ($current['prerequisites'] !== [])
                    <h2 class="k-title">{{ translate('what_this_step_needs') }}</h2>
                    <ul class="k-needs">
                        @foreach ($current['prerequisites'] as $prerequisite)
                            @php $isUnmet = in_array($prerequisite, $current['unmet'], true); @endphp
                            <li data-prerequisite="{{ $prerequisite }}" data-met="{{ $isUnmet ? 'no' : 'yes' }}">
                                <x-k.icon :name="$isUnmet ? 'close-circle' : 'check-circle'" :size="19" />
                                <span>{{ StorefrontPreflight::label($prerequisite) }}<span class="visually-hidden">: {{ $isUnmet ? translate('is_missing') : translate('is_complete') }}</span>@if ($isUnmet && !$setup['is_shipped'])<small>{{ translate('the_say_is_with') }}: {{ WhatAMarketNeeds::approverOf($prerequisite) }}</small>@endif</span>
                                @if ($isUnmet && $step === MarketSetup::REVIEW)
                                    @foreach (MarketSetup::STEPS as $key => $meets)
                                        @if (in_array($prerequisite, $meets, true))
                                            <a href="{{ route('admin.storefronts.markets.setup', [$code, $key]) }}">{{ translate('go_to_the_step') }}</a>
                                        @endif
                                    @endforeach
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($screens !== [])
                    <h2 class="k-title">{{ translate('screens_where_the_rest_is_done') }}</h2>
                    <ul class="k-elsewhere">
                        @foreach ($screens as $screen)
                            <li><a href="{{ $screen['url'] }}">{{ $screen['label'] }}<x-k.icon name="chevron-end" :size="16" :directional="true" /></a></li>
                        @endforeach
                    </ul>
                @endif
            </aside>
        </div>

        <nav class="k-onward">
            @if ($position > 0)
                <a href="{{ route('admin.storefronts.markets.setup', [$code, $keys[$position - 1]]) }}"><small>{{ translate('previous_step') }}</small><b>{{ $setup['steps'][$position - 1]['name'] }}</b></a>
            @endif
            @if ($position < count($keys) - 1)
                <a class="is-next" href="{{ route('admin.storefronts.markets.setup', [$code, $keys[$position + 1]]) }}"><small>{{ translate('next_step') }}</small><b>{{ $setup['steps'][$position + 1]['name'] }}</b></a>
            @endif
        </nav>
    </div>
@endsection
