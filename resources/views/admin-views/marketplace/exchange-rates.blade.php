@extends('layouts.admin.app')

@section('title', translate('exchange_rates'))

@php
    $nameOf = static function (object $currency): string {
        $key = 'currency_of_the_code_' . strtolower((string) $currency->code);
        $said = translateIfKnown($key);

        return $said === $key ? (string) $currency->name : $said;
    };
@endphp

@section('content')
    <x-k.area name="trade" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('exchange_rates')" :subtitle="translate('only_what_you_change_is_written_down')" />

        @if ($currencies->isEmpty())
            <x-k.empty scene="search_none" :title="translate('no_currencies')" />
        @else
            <div class="k-bureau">
                <form class="k-bureau__rates" action="{{ route('admin.marketplace.exchange-rates.bulk-update') }}" method="post">
                    @csrf
                    @if ($base)
                        <p class="k-bureau__one"><span>{{ translate('every_rate_is_for_one') }}</span><b><bdi>{{ $base->code }}</bdi></b><span><bdi>{{ $nameOf($base) }}</bdi></span></p>
                    @endif
                    <ul>
                        @foreach ($currencies as $c)
                            <li class="k-rate {{ $base?->id === $c->id ? 'is-base' : '' }}">
                                <span class="k-rate__coin" aria-hidden="true"><bdi>{{ $c->code }}</bdi></span>
                                <label for="rate-{{ $c->id }}"><b><bdi>{{ $nameOf($c) }}</bdi></b>
                                    <small>
                                        @isset($since[$c->id])
                                            {{ translate('from_the_day') }} {{ dateForItsReaders($since[$c->id], 'j M Y') }}
                                        @else
                                            {{ translate('never_changed_here') }}
                                        @endisset
                                    </small>
                                </label>
                                @isset($trails[$c->id])
                                    <svg class="k-rate__trail" viewBox="0 0 100 24" width="100" height="24" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ $trails[$c->id] }}" /></svg>
                                @endisset
                                <span class="k-rate__sum">
                                    <input type="number" step="0.000001" min="0" name="rates[{{ $c->id }}]" id="rate-{{ $c->id }}" value="{{ $c->exchange_rate }}" class="form-control" inputmode="decimal" data-k-name="{{ $nameOf($c) }}">
                                    <span class="k-num">{{ $c->code }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    <x-k.save><button class="k-btn k-btn--primary">{{ translate('update_rates') }}</button></x-k.save>
                </form>

                <section class="k-bureau__told">
                    <h2 class="k-title">{{ translate('what_was_changed') }}</h2>
                    @if ($history->isEmpty())
                        <x-k.empty scene="sand_turn" :title="translate('no_rate_changes_recorded_yet')" />
                    @else
                        <ol>
                            @foreach ($history as $h)
                                <li>
                                    <time datetime="{{ $h->created_at?->toIso8601String() }}">{{ $h->created_at ? dateForItsReaders($h->created_at, 'j M Y, H:i') : '' }}</time>
                                    <p>
                                        <b class="k-num">{{ $h->code ?: ($currencyNames[$h->currency_id] ?? ('#' . $h->currency_id)) }}</b>
                                        <span class="k-num">{{ $h->old_rate !== null ? rtrim(rtrim(number_format((float) $h->old_rate, 6), '0'), '.') : '—' }}</span>
                                        <x-k.icon name="arrow-end" :size="15" directional />
                                        <b class="k-num">{{ rtrim(rtrim(number_format((float) $h->new_rate, 6), '0'), '.') }}</b>
                                    </p>
                                    <small>
                                        @isset($people[$h->changed_by])<bdi>{{ $people[$h->changed_by] }}</bdi>@endisset
                                        <span>{{ translate($h->source) }}</span>
                                    </small>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            </div>
        @endif
    </div>
@endsection
