@use('App\Services\Shipping\CrossBorderPolicy')
@use('App\Services\Storefront\StorefrontChoice')
@use('App\Services\Storefront\StorefrontResolver')
@extends('layouts.admin.app')

@section('title', translate('cross_border_selling'))

@section('content')
@if (!StorefrontResolver::fromConfig()->isEnabled())
    <x-k.area name="delivery" />
    @include('admin-views.shipping._between-countries-is-off', ['title' => translate('cross_border_selling')])
@else
    @php
        $written = collect($recorded)->keyBy(fn (object $pair): string => $pair->source_country . $pair->destination_country);
        $nameOf = fn (string $country): string => StorefrontChoice::nameOf(country: $country);
        $openOnes = collect($sources)->sum(fn (string $source): int => collect($destinations)->filter(fn (string $destination): bool => $destination !== $source && CrossBorderPolicy::allows($source, $destination))->count());
    @endphp
    <x-k.area name="delivery" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('cross_border_selling')" :subtitle="translate('cross_border_selling_subtitle')" />

        @include('admin-views.partials._session-answer')

        @if ($errors->any())
            <x-k.word tone="danger">{{ $errors->first() }}</x-k.word>
        @endif

        @if (!$ready)
            <x-k.word tone="warning">{{ translate('the_destination_pair_table_has_not_been_created_yet') }}</x-k.word>
        @endif

        @if (!$engineOn)
            <x-k.word>{{ translate('cross_border_shipping_is_switched_off_so_every_sale_stays_inside_its_own_country') }}</x-k.word>
        @endif

        @if ($killSwitch)
            <x-k.word tone="danger">{{ translate('cross_border_selling_is_stopped_for_every_market') }}</x-k.word>
        @endif

        {{-- Every market against every market. A place in the grid is the border between two of them: touched, it stands in the pass at the side, where it is opened or closed. --}}
        <div class="k-borders" data-k-borders>
            <section class="k-pane k-sheet k-borders__map">
                <header class="k-borders__said">
                    <h2>{{ translate('borders_open_now') }}: <span class="k-num">{{ $openOnes }}</span></h2>
                    <p>{{ translate('a_market_sells_in_its_own_country_always_touch_any_other_place_to_open_or_close_it') }}</p>
                </header>
                <div class="k-borders__scroll">
                    <table class="k-borders__grid">
                        <caption class="visually-hidden">{{ translate('cross_border_selling_subtitle') }}</caption>
                        <thead>
                            <tr>
                                <td><span class="k-borders__into">{{ translate('sells_into') }}</span><span class="k-borders__from">{{ translate('sells_from') }}</span></td>
                                @foreach ($destinations as $destination)
                                    <th scope="col"><x-k.flag :market="$destination" :size="28" /><span>{{ $nameOf($destination) }}</span></th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sources as $source)
                                <tr>
                                    <th scope="row"><x-k.flag :market="$source" :size="28" /><span>{{ $nameOf($source) }}</span></th>
                                    @foreach ($destinations as $destination)
                                        @php
                                            $isOpen = CrossBorderPolicy::allows($source, $destination);
                                            $row = $written[$source . $destination] ?? null;
                                        @endphp
                                        <td>
                                            @if ($source === $destination)
                                                <span class="k-borders__home" role="img" aria-label="{{ translate('its_own_country') }}" data-k-tip="{{ translate('its_own_country') }}"><x-k.icon name="home" :size="17" /></span>
                                            @else
                                                <button type="button" @class(['k-borders__at', 'is-open' => $isOpen, 'is-written' => $row]) data-k-from="{{ $source }}" data-k-into="{{ $destination }}" data-k-open="{{ $isOpen ? 1 : 0 }}"
                                                        data-k-since="{{ $row ? translate('recorded_at') . ': ' . dateForItsReaders($row->recorded_at, 'j F Y') : (in_array($destination, (array) ($declared[$source] ?? []), true) ? translate('open_since_the_release_and_not_changed_since') : translate('nobody_opened_it')) }}"
                                                        aria-label="{{ $nameOf($source) }}, {{ $nameOf($destination) }}: {{ $isOpen ? translate('it_is_open') : translate('Closed') }}"><i aria-hidden="true"></i></button>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="k-borders__key"><span><i class="k-borders__mark is-open"></i>{{ translate('it_is_open') }}</span><span><i class="k-borders__mark"></i>{{ translate('Closed') }}</span><span><i class="k-borders__mark is-written"></i>{{ translate('somebody_decided_it') }}</span></p>
            </section>

            <form action="{{ route('admin.shipping.cross-border-pairs.record') }}" method="POST" class="k-pane k-night k-stage k-gate">
                @csrf
                <h2 class="k-gate__name">{{ translate('open_or_close_a_pair') }}</h2>
                <div class="k-gate__picture" aria-hidden="true">
                    <span class="k-gate__flag" data-k-gate-from>@foreach ($sources as $source)<x-k.flag :market="$source" :size="64" :data-is="$source" />@endforeach</span>
                    <svg class="k-gate__bar" viewBox="0 0 150 92" width="150" height="92"><path class="is-road" d="M0 84H150"/><g><path class="is-arm" d="M26 50H138"/><path class="is-stripe" d="M44 50H132"/></g><path class="is-post" d="M26 36V82"/><circle cx="26" cy="50" r="7"/></svg>
                    <span class="k-gate__flag" data-k-gate-into>@foreach ($destinations as $destination)<x-k.flag :market="$destination" :size="64" :data-is="$destination" />@endforeach</span>
                </div>
                <div class="k-gate__asks">
                    <x-k.field :label="translate('sells_from')" for="source_country">
                        <select class="form-select" id="source_country" name="source_country" required>
                            @foreach ($sources as $source)
                                <option value="{{ $source }}">{{ $nameOf($source) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('sells_into')" for="destination_country">
                        <select class="form-select" id="destination_country" name="destination_country" required>
                            @foreach ($destinations as $destination)
                                <option value="{{ $destination }}" @selected($destination === collect($destinations)->first(fn (string $other): bool => $other !== ($sources[0] ?? null)))>{{ $nameOf($destination) }}</option>
                            @endforeach
                            @if ($countriesToOpen !== [])
                                <optgroup label="{{ translate('countries_without_a_shop_of_ours') }}">
                                    @foreach ($countriesToOpen as $country => $name)
                                        <option value="{{ $country }}">{{ $name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                    </x-k.field>
                </div>
                <label class="k-gate__open" for="open">
                    <span><b>{{ translate('this_pair_is_open') }}</b><small data-k-gate-since></small></span>
                    <span class="switcher"><input class="switcher_input" type="checkbox" id="open" name="open" value="1"><span class="switcher_control"></span></span>
                </label>
                <x-k.button type="submit" variant="primary" class="k-gate__do">{{ translate('save') }}</x-k.button>
            </form>
        </div>

        <details class="k-borders__rules">
            <summary>{{ translate('what_decides_when_nobody_did') }} <x-k.icon name="chevron-down" :size="16" /></summary>
            <p>{{ translate('a_pair_nobody_opened_is_refused') }}. {{ translate('a_recorded_pair_wins_over_the_declared_list_for_that_pair_alone') }}.</p>
            <h3>{{ translate('pairs_a_person_recorded') }}</h3>
            @forelse ($recorded as $pair)
                <p><b>{{ strtr(translate('from_one_market_to_another'), [':from' => $nameOf($pair->source_country), ':to' => $nameOf($pair->destination_country)]) }}</b>: {{ $pair->is_open ? translate('it_is_open') : translate('Closed') }}, {{ dateForItsReaders($pair->recorded_at, 'j F Y') }}</p>
            @empty
                <p>{{ translate('no_pair_has_been_recorded') }}</p>
            @endforelse
            <h3>{{ translate('the_declared_list') }}</h3>
            <p>{{ translate('what_the_release_ships_with_before_anybody_changes_a_pair') }}</p>
            @forelse ($declared as $source => $openTo)
                <p><b>{{ $nameOf($source) }}</b>: {{ implode(translate('list_comma') . ' ', array_map($nameOf, (array) $openTo)) }}</p>
            @empty
                <p>{{ translate('the_declared_list_is_empty_so_every_market_sells_inside_its_own_country') }}</p>
            @endforelse
        </details>
    </div>
@endif
@endsection
