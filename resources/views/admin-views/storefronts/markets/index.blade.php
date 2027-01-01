@extends('layouts.admin.app')

@use('App\Services\Markets\MarketSetup')

@section('title', translate('register_of_markets'))

@section('content')
    <x-k.area name="markets" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('register_of_markets')" :subtitle="translate('a_market_is_added_here_as_a_draft_and_sells_only_when_everything_it_needs_is_on_record_and_a_person_activates_it')" :back="route('admin.storefronts.index')" :backLabel="translate('storefronts')">
            <x-slot:actions>
                @if ($mayLayDrafts)
                    <x-k.button icon="layers" :href="route('admin.storefronts.markets.drafts')">{{ translate('drafts_of_new_markets') }}</x-k.button>
                @endif
                @if ($mayAddAMarket)
                    <x-k.button variant="primary" icon="plus" :href="route('admin.storefronts.markets.create')">{{ translate('add_a_market') }}</x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @unless ($registerIsOn)
            <x-k.word tone="warning"><p role="note" data-register="off">{{ translate('the_register_of_markets_is_switched_off_so_the_markets_are_the_ones_of_the_configuration') }}</p></x-k.word>
        @endunless
        @include('admin-views.storefronts.markets.partials._errors')

        {{-- The wall behind the desk of a hotel: a clock for every country, its money, and how far it has come on the road to its opening. --}}
        <ol class="k-register">
            @foreach ($markets as $market)
                @php
                    $zone = $market['market']['timezone'] ?? null;
                    $now = $zone ? now()->setTimezone($zone) : null;
                    $unmet = $market['unmet'];
                @endphp
                <li @class(['is-retired' => $market['is_retired']]) data-market="{{ $market['code'] }}" data-state="{{ $market['is_retired'] ? 'retired' : $market['state'] }}">
                    <span @class(['k-clock', 'is-night' => $now && ($now->hour < 6 || $now->hour >= 18)]) style="--k-hour: {{ $now ? $now->hour % 12 * 30 + $now->minute / 2 : 0 }}deg; --k-minute: {{ $now ? $now->minute * 6 : 0 }}deg" aria-hidden="true"><i></i><i></i></span>
                    <span class="k-register__time">
                        @if ($now)<b>{{ dateForItsReaders(date: $now->format('Y-m-d H:i'), format: 'g:i A') }}</b><small dir="ltr">{{ $zone }}</small>@endif
                    </span>
                    <span class="k-register__who">
                        <x-k.flag :market="$market['code']" :size="38" />
                        <span>
                            <strong dir="auto">{{ $market['name'] }}</strong>
                            @if ($market['is_landing'])<small class="is-first">{{ translate('served_first') }}</small>@endif
                            @if (($market['market']['country'] ?? $market['code']) !== $market['code'])<small>{{ translate('a_second_shop') }}: <bdi>{{ $market['market']['country'] }}</bdi></small>@endif
                        </span>
                    </span>
                    <span class="k-register__money"><i aria-hidden="true"></i><b class="k-num">{{ $market['market']['currency'] ?? '' }}</b></span>
                    <span class="k-register__state">@include('admin-views.storefronts.markets.partials._state', ['market' => $market])
                        <small>
                            @if ($market['unmet'] === [])
                                {{ translate('all_that_is_needed_is_there') }}
                            @else
                                {{ translate('still_missing') }}: <span class="k-num">{{ count($market['unmet']) }}</span>
                            @endif
                        </small>
                    </span>
                    <span class="k-register__road" role="group" aria-label="{{ translate('steps') }}">
                        @foreach (MarketSetup::STEPS as $step => $meets)
                            @php
                                $isTheEnd = $step === MarketSetup::REVIEW;
                                $missing = $isTheEnd ? count($unmet) : count(array_intersect($meets, $unmet));
                            @endphp
                            <a @class(['is-missing' => $missing > 0, 'is-done' => $missing === 0 && ($meets !== [] || $isTheEnd)]) href="{{ route('admin.storefronts.markets.setup', [$market['code'], $step]) }}" data-k-tip="{{ MarketSetup::nameOf($step) }}{{ $missing > 0 ? ', ' . translate('is_missing') . ' ' . $missing : '' }}" aria-label="{{ MarketSetup::nameOf($step) }}"></a>
                        @endforeach
                    </span>
                    <a class="k-round" href="{{ route('admin.storefronts.markets.setup', $market['code']) }}" aria-label="{{ translate('setup_of_the_market') }}: {{ $market['name'] }}" data-k-tip="{{ translate('setup_of_the_market') }}"><x-k.icon name="chevron-end" :directional="true" /></a>
                </li>
            @endforeach
        </ol>
        <ul class="k-register__key">
            <li class="is-done">{{ translate('is_complete') }}</li>
            <li class="is-missing">{{ translate('is_missing') }}</li>
            <li>{{ translate('nothing_is_required_here') }}</li>
        </ul>
    </div>
@endsection
