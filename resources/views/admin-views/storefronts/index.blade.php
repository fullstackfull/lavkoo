@extends('layouts.admin.app')

@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontLifecycle')
@use('App\Services\Storefront\StorefrontPermissionService')

@section('title', translate('storefronts'))

@section('content')
    @php
        $sent = collect($storefronts)->pluck('country')->first(fn (string $country): bool => str_ends_with((string) old('_step'), '-' . $country));
        $asksForAHand = collect($storefronts)->first(fn (array $storefront): bool => $storefront['unmet'] !== [] || $storefront['status']['state'] !== StorefrontLifecycle::ACTIVE);
        $opened = $sent ?? $asksForAHand['country'] ?? $storefronts[0]['country'] ?? null;
        $selling = collect($storefronts)->filter(fn (array $storefront): bool => $storefront['is_reachable'] && $storefront['status']['state'] === StorefrontLifecycle::ACTIVE)->count();
    @endphp
    <x-k.area name="markets" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('storefronts')" :subtitle="translate('a_storefront_is_a_draft_until_a_person_says_it_is_ready_and_sells_only_while_it_is_active')">
            @if ($registerIsOn)
                <x-slot:actions>
                    <x-k.button icon="list" :href="route('admin.storefronts.markets.index')">{{ translate('register_of_markets') }}</x-k.button>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        @include('admin-views.storefronts.partials._several-countries')

        @unless ($storefrontsAreOn)
            <details class="k-deed" @if ($errors->any() || $sent) open @endif><summary><x-k.icon name="list" :size="19" />{{ translate('prepare_the_countries_before_it_is_turned_on') }}</summary>
            <x-k.word tone="warning"><p role="note" title="GCC_STOREFRONTS_ENABLED">{{ translate('storefronts_are_switched_off_so_nothing_reads_these_decisions_yet') }}</p></x-k.word>
        @endunless
        @include('admin-views.storefronts.markets.partials._errors')

        {{-- The street: a door for every market, lit where it sells, half shut where it stands still, and only as far built as its papers are where it never opened. --}}
        <section class="k-night k-pane k-stage k-street" aria-label="{{ translate('storefronts') }}">
            <p class="k-street__said"><b class="k-num">{{ $selling }}</b><span>{{ translate('markets_that_sell_now') }}</span></p>
            <nav class="k-street__doors" style="--k-doors: {{ count($storefronts) }}" data-k-street>
                @foreach ($storefronts as $storefront)
                    @php
                        $country = $storefront['country'];
                        $state = $storefront['status']['state'];
                        $isOpen = $state === StorefrontLifecycle::ACTIVE && $storefront['is_reachable'];
                    @endphp
                    <a @class(['k-gate', 'is-' . $state, 'is-open' => $isOpen, 'is-chosen' => $country === $opened]) href="#storefront-{{ $country }}" data-k-gate="{{ $country }}" @if ($country === $opened) aria-current="true" @endif>
                        <span class="k-gate__arch" style="--k-built: {{ max(12, 100 - count($storefront['unmet']) * 11) }}%" aria-hidden="true"><i></i><i></i></span>
                        <x-k.flag :market="$country" :size="24" />
                        <b dir="auto">{{ StorefrontChoice::nameOf(country: $country) }}</b>
                        <span class="k-gate__state">{{ translate('storefront_state_' . $state) }}</span>
                        @if ($storefront['unmet'] !== [])<small>{{ translate('still_missing') }}: <span class="k-num">{{ count($storefront['unmet']) }}</span></small>@endif
                    </a>
                @endforeach
            </nav>
        </section>

        @foreach ($storefronts as $storefront)
            @php
                $canChangeTheLifecycle = StorefrontPermissionService::canFor(StorefrontPermissionService::LIFECYCLE, $storefront['country']);
                $canOpenTheLegalTexts = StorefrontPermissionService::canFor(StorefrontPermissionService::LEGAL_WRITE, $storefront['country'])
                    || StorefrontPermissionService::canFor(StorefrontPermissionService::LEGAL_APPROVE, $storefront['country']);
            @endphp
            @include('admin-views.storefronts.partials._storefront-card', ['isShown' => $storefront['country'] === $opened])
        @endforeach
        @unless ($storefrontsAreOn)
            </details>
        @endunless
    </div>
@endsection
