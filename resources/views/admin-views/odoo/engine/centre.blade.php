@extends('layouts.admin.app')

@section('title', translate('odoo_the_shops_and_odoo'))

@php
    $waits = ['approvals' => translate('odoo_approvals_wait'), 'unknown' => translate('odoo_writes_with_an_unknown_end'), 'conflicts' => translate('odoo_values_changed_on_both_sides'), 'events' => translate('odoo_events_that_found_no_way'), 'heard' => translate('odoo_records_that_found_no_place')];
    $isWhollyStopped = $stops->contains('level', 'everything');
    $runs = $isOn && $hostIsOn && ! $isWhollyStopped && $streams !== [];
@endphp

@section('content')
    <x-k.area name="odoo" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('odoo_the_shops_and_odoo')">
            <x-slot:actions>
                @if ($connections->isNotEmpty())<a class="k-btn k-btn--primary" href="{{ route('admin.accounting.odoo.shops.connections.create') }}"><x-k.icon name="plug" :size="16" />{{ translate('odoo_connect_an_odoo') }}</a>@endif
                @if (! $isWhollyStopped)<button type="button" class="k-btn k-btn--danger" data-bs-toggle="modal" data-bs-target="#odoo-stop"><x-k.icon name="pause" :size="16" />{{ translate('odoo_stop_something') }}</button>@endif
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.odoo.engine._menu')

        <section @class(['k-pane k-night k-stage k-shores', 'is-still' => ! $runs]) aria-labelledby="k-shores-name">
            <header>
                <h2 id="k-shores-name">{{ translate($runs ? 'odoo_what_runs_between_the_shops_and_odoo' : 'odoo_nothing_runs_between_the_shops_and_odoo') }}</h2>
                <p>{{ match (true) { ! $hostIsOn => translate('odoo_the_host_keeps_it_off'), ! $isOn => translate('odoo_the_centre_is_still_off'), $isWhollyStopped => translate('odoo_a_person_stopped_everything'), ! $hostWrites => translate('odoo_it_reads_and_the_host_does_not_let_it_write'), $streams === [] => $connections->isEmpty() ? translate('odoo_no_connection_yet_help') : translate('odoo_no_stream_yet_help'), default => translate('odoo_press_a_stream_to_see_what_it_carries') } }}</p>
            </header>
            @if ($streams === [])
                <div class="k-shores__none"><x-k.scene name="rings_apart" :height="120" /><p>{{ translate($connections->isEmpty() ? 'odoo_no_connection_yet' : 'odoo_no_stream_yet') }}</p>@if ($connections->isEmpty())<a class="k-btn k-btn--primary" href="{{ route('admin.accounting.odoo.shops.connections.create') }}"><x-k.icon name="plug" :size="16" />{{ translate('odoo_connect_an_odoo') }}</a>@endif</div>
            @else
                <ol class="k-shores__streams">
                    @foreach ($streams as $stream)
                        @php $row = $stream['row']; @endphp
                        <li class="is-{{ $stream['state'] }}">
                            <a href="{{ route('admin.accounting.odoo.shops.streams.show', $row->id) }}">
                                <span class="k-shores__here">@if ($row->storefront_country !== '')<x-k.flag :market="$row->storefront_country" :size="24" />@else<x-k.icon name="store" :size="20" />@endif<b><bdi>{{ $stream['name'] }}</bdi></b></span>
                                <span class="k-shores__thread"><i aria-hidden="true"></i>@include('admin-views.odoo.engine._state', ['state' => $stream['state']])<i aria-hidden="true"></i></span>
                                <span class="k-shores__there"><b><bdi>{{ $row->company_name }}</bdi></b><small>Odoo <bdi class="k-num">#{{ $row->company_id }}</bdi></small></span>
                            </a>
                        </li>
                    @endforeach
                </ol>
            @endif
            <footer>
                @if ($hasMoved)
                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.settle') }}" class="k-shores__moved">
                        @csrf
                        <p><x-k.icon name="alert" :size="18" />{{ translate('odoo_this_shop_stands_at_another_address_now') }}</p>
                        <x-k.step-up id="odoo-settle" />
                        <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_it_is_the_same_shop') }}</button>
                    </form>
                @endif
                <button type="button" class="k-btn {{ $isOn ? 'k-btn--ghost' : 'k-btn--primary' }}" data-bs-toggle="modal" data-bs-target="#odoo-turn"><x-k.icon name="power" :size="16" />{{ translate($isOn ? 'odoo_switch_the_centre_off' : 'odoo_switch_the_centre_on') }}</button>
            </footer>
        </section>

        @if (array_sum($waiting) > 0)
            <x-k.attention :items="collect($waits)->map(fn (string $words, string $kind): array => ['count' => $waiting[$kind], 'text' => $words, 'href' => route('admin.accounting.odoo.shops.waiting.index', ['kind' => $kind]), 'tone' => $kind === 'unknown' ? 'danger' : 'warning'])->values()->all()" />
        @endif

        @if ($stops->isNotEmpty())
            <section class="k-part" aria-labelledby="k-stops-name">
                <header class="k-part__head"><h2 class="k-part__title" id="k-stops-name">{{ translate('odoo_what_is_stopped') }}</h2><p class="k-part__lead">{{ translate('odoo_what_waits_goes_on_waiting') }}</p></header>
                <ul class="k-halts">
                    @foreach ($stops as $stop)
                        <li>
                            <x-k.icon name="pause" :size="18" />
                            <div><b>@include('admin-views.odoo.engine._stopped', ['stop' => $stop])</b><p><bdi>{{ $stop->reason }}</bdi></p><small>{{ dateForItsReaders($stop->created_at, 'j M Y, H:i') }}</small></div>
                            <form method="POST" action="{{ route('admin.accounting.odoo.shops.lift', $stop->id) }}">
                                @csrf
                                <input class="form-control form-control-sm" type="text" name="reason" maxlength="190" required placeholder="{{ translate('odoo_why_it_may_go_on') }}" aria-label="{{ translate('odoo_why_it_may_go_on') }}">
                                <x-k.step-up id="odoo-lift-{{ $stop->id }}" />
                                <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate('odoo_let_it_go_on') }}</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($connections->isNotEmpty())
        <section class="k-part" aria-labelledby="k-servers-name">
            <header class="k-part__head"><h2 class="k-part__title" id="k-servers-name">{{ translate('odoo_the_odoos_we_reach') }}</h2><p class="k-part__lead">{{ translate('odoo_each_account_has_its_own_key_and_rests_alone') }}</p></header>
                <ul class="k-berths">
                    @foreach ($connections as ['account' => $account, 'known' => $known])
                        @php $rests = $known?->rests_until?->isFuture() ?? false; @endphp
                        <li @class(['is-well' => $known?->last_success_at && ! $rests && ! $known->held_because, 'is-held' => $rests || $known?->held_because])>
                            <a href="{{ route('admin.accounting.odoo.shops.connections.show', $account->id) }}">
                                <b><bdi>{{ $account->name }}</bdi></b>
                                <span><bdi>{{ parse_url((string) $account->setting('base_url', ''), PHP_URL_HOST) ?: '—' }}</bdi></span>
                                <small>{{ ($known?->found['version'] ?? null) ? 'Odoo ' . $known->found['version'] : translate('odoo_not_looked_at_yet') }}</small>
                                <em>@if ($known?->held_because)@include('admin-views.odoo.engine._why', ['code' => $known->held_because])@elseif ($rests)@include('admin-views.odoo.engine._why', ['code' => 'connection_rests'])@elseif ($known?->last_success_at){{ translate('odoo_answered_last') }}: {{ dateForItsReaders($known->last_success_at, 'j M, H:i') }}@else{{ translate('odoo_never_answered') }}@endif</em>
                            </a>
                        </li>
                    @endforeach
                </ul>
        </section>
        @endif
    </div>

    <x-k.dialog id="odoo-turn" scene="{{ $isOn ? 'rings_apart' : 'rings' }}" :title="translate($isOn ? 'odoo_switch_the_centre_off' : 'odoo_switch_the_centre_on')" :lead="translate($isOn ? 'odoo_off_means_nothing_is_kept' : 'odoo_on_opens_no_stream_by_itself')">
        <form method="POST" action="{{ route('admin.accounting.odoo.shops.turn') }}">
            @csrf
            <input type="hidden" name="is_on" value="{{ $isOn ? 0 : 1 }}">
            <div class="modal-body">
                <x-k.field :label="translate('reason')" for="odoo-turn-reason" required><input class="form-control" id="odoo-turn-reason" type="text" name="reason" maxlength="190" required></x-k.field>
                <x-k.step-up id="odoo-turn-proof" action="integration_switch" :words="false" />
            </div>
            <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate($isOn ? 'odoo_switch_the_centre_off' : 'odoo_switch_the_centre_on') }}</button></div>
        </form>
    </x-k.dialog>

    <x-k.dialog id="odoo-stop" scene="candle_out" :title="translate('odoo_stop_something')" :lead="translate('odoo_what_waits_goes_on_waiting')">
        <div class="modal-body">
            <form method="POST" action="{{ route('admin.accounting.odoo.shops.stop') }}" class="k-halt-all">
                @csrf
                <input type="hidden" name="level" value="everything">
                <x-k.field :label="translate('reason')" for="odoo-stop-all-reason" required><input class="form-control" id="odoo-stop-all-reason" type="text" name="reason" maxlength="190" required></x-k.field>
                <button class="k-btn k-btn--danger k-btn--block" type="submit"><x-k.icon name="pause" :size="16" />{{ translate('odoo_stop_everything_now') }}</button>
            </form>
            <h3>{{ translate('odoo_or_only_a_part') }}</h3>
            @php
                $parts = [
                    'direction' => ['to_odoo' => translate('odoo_everything_that_is_written_there'), 'from_odoo' => translate('odoo_everything_that_is_read_there')],
                    'account' => $connections->mapWithKeys(fn (array $one): array => [$one['account']->id => $one['account']->name])->all(),
                    'company' => collect($streams)->mapWithKeys(fn (array $one): array => [$one['row']->database?->identity . ':' . $one['row']->company_id => $one['row']->company_name])->all(),
                    'scope' => collect($streams)->mapWithKeys(fn (array $one): array => [$one['row']->id => sideBySide([$one['name'], $one['row']->company_name])])->all(),
                    'country' => collect($streams)->pluck('row.storefront_country')->flatMap(fn (string $country): array => $country === '' ? $markets : [$country])->unique()->mapWithKeys(fn (string $country): array => [$country => \App\Services\Storefront\StorefrontChoice::nameOf(country: $country)])->all(),
                    'domain' => collect($domains)->mapWithKeys(fn ($domain): array => [$domain->value => \App\Services\Odoo\Engine\Words::domain($domain)])->all(),
                ];
                $names = ['direction' => translate('odoo_a_direction'), 'account' => translate('odoo_a_connection'), 'company' => translate('odoo_a_company'), 'scope' => translate('odoo_a_stream'), 'country' => translate('odoo_a_market'), 'domain' => translate('odoo_a_domain')];
            @endphp
            @foreach (array_filter($parts) as $level => $choices)
                <form method="POST" action="{{ route('admin.accounting.odoo.shops.stop') }}" class="k-halt-one">
                    @csrf
                    <input type="hidden" name="level" value="{{ $level }}">
                    <x-k.field :label="$names[$level]" for="odoo-stop-{{ $level }}"><select class="form-select" id="odoo-stop-{{ $level }}" name="of">@foreach ($choices as $of => $name)<option value="{{ $of }}">{{ $name }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('reason')" for="odoo-stop-{{ $level }}-reason"><input class="form-control" id="odoo-stop-{{ $level }}-reason" type="text" name="reason" maxlength="190" required></x-k.field>
                    <button class="k-btn k-btn--secondary" type="submit">{{ translate('odoo_stop_it') }}</button>
                </form>
            @endforeach
        </div>
    </x-k.dialog>
@endsection
