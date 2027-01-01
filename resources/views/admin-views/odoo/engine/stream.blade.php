@extends('layouts.admin.app')

@section('title', sideBySide([$name, $row->company_name]))

@php
    $ways = ['off' => translate('odoo_not_in_use'), 'from_odoo' => translate('odoo_from_odoo_to_the_shop'), 'to_odoo' => translate('odoo_from_the_shop_to_odoo'), 'both' => translate('odoo_both_ways')];
    $deciders = ['ask' => translate('odoo_a_person_decides'), 'shop' => translate('odoo_the_shop_decides'), 'odoo' => translate('odoo_odoo_decides')];
    $abilities = ['not_looked_at' => [translate('odoo_nobody_looked_yet'), 'neutral'], 'signed_in' => [translate('odoo_signed_in_and_not_tried'), 'neutral'], 'reading_proved' => [translate('odoo_reading_is_proved'), 'success'], 'writing_tried' => [translate('odoo_writing_was_done'), 'success'], 'not_available' => [translate('not_available'), 'danger'], 'waiting_for_approval' => [translate('odoo_waits_for_an_approval'), 'warning']];
    $outcomes = ['created' => translate('odoo_would_be_made'), 'updated' => translate('odoo_would_be_changed'), 'unchanged' => translate('odoo_would_stay'), 'echo' => translate('odoo_would_stay'), 'refused' => translate('odoo_would_be_refused'), 'conflict' => translate('odoo_would_be_in_conflict'), 'needs_tying' => translate('odoo_would_wait_for_a_tie'), 'out_of_scope' => translate('odoo_would_not_belong_here')];
    $isStopped = $stops->contains(fn ($stop): bool => $stop->level === 'scope' && $stop->of === (string) $row->id);
@endphp

@section('content')
    <x-k.area name="odoo" />
    <div class="content container-fluid">
        <x-k.page-header :title="sideBySide([$name, $row->company_name])" :back="route('admin.accounting.odoo.shops.index')" :back-label="translate('odoo_the_shops_and_odoo')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="{{ route('admin.accounting.odoo.shops.trail', ['scope' => $row->id]) }}"><x-k.icon name="history" :size="16" />{{ translate('odoo_who_changed_what') }}</a>
            </x-slot:actions>
        </x-k.page-header>
        @include('admin-views.odoo.engine._menu')

        <section @class(['k-pane k-night k-stage k-sluice', 'is-open' => $row->is_open]) aria-labelledby="k-sluice-name">
            <div>
                <h2 id="k-sluice-name">{{ translate($row->is_open ? 'odoo_the_stream_is_open' : 'odoo_the_stream_is_shut') }}</h2>
                <p>{{ translate($row->is_open ? 'odoo_only_the_domains_that_are_open_below_flow' : 'odoo_set_it_up_first_and_open_it_last') }}</p>
            </div>
            <form method="POST" action="{{ route('admin.accounting.odoo.shops.streams.open', $row->id) }}">
                @csrf
                <input type="hidden" name="is_open" value="{{ $row->is_open ? 0 : 1 }}">
                <input class="form-control" type="text" name="reason" maxlength="190" required placeholder="{{ translate('reason') }}" aria-label="{{ translate('reason') }}">
                <x-k.step-up id="odoo-open" action="integration_switch" :words="false" />
                <button class="k-btn {{ $row->is_open ? 'k-btn--secondary' : 'k-btn--primary' }}" type="submit">{{ translate($row->is_open ? 'odoo_shut_the_stream' : 'odoo_open_the_stream') }}</button>
            </form>
            @if ($row->is_open && ! $isStopped)
                <form method="POST" action="{{ route('admin.accounting.odoo.shops.stop') }}">
                    @csrf
                    <input type="hidden" name="level" value="scope"><input type="hidden" name="of" value="{{ $row->id }}">
                    <input class="form-control" type="text" name="reason" maxlength="190" required placeholder="{{ translate('odoo_why_it_must_stop') }}" aria-label="{{ translate('odoo_why_it_must_stop') }}">
                    <button class="k-btn k-btn--danger" type="submit"><x-k.icon name="pause" :size="16" />{{ translate('odoo_stop_it_now') }}</button>
                </form>
            @endif
        </section>

        @if ($companies !== [])
            <section class="k-pane" aria-labelledby="k-company-name">
                <h2 id="k-company-name">{{ translate('odoo_choose_the_selling_company') }}</h2>
                <p>{{ translate('why_odoo_the_stream_names_no_company') }}</p>
                <form method="POST" action="{{ route('admin.accounting.odoo.shops.streams.company', $row->id) }}">
                    @csrf
                    <x-k.field :label="translate('odoo_choose_the_selling_company')" for="legal_entity_id" :error="$errors->first('legal_entity_id')">
                        <select class="form-select" id="legal_entity_id" name="legal_entity_id" required>
                            <option value="">{{ translate('odoo_choose_the_selling_company') }}</option>
                            @foreach ($companies as $company)<option value="{{ $company->id }}">{{ $company->legal_name }} ({{ $company->country }})</option>@endforeach
                        </select>
                    </x-k.field>
                    <x-k.step-up id="odoo-company" />
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </form>
            </section>
        @endif

        <div class="k-gates">
            @foreach ($domains as $domain)
                @php
                    $key = $domain->value;
                    $policy = $policies->get($key);
                    $does = $health[$key] ?? ['state' => 'off', 'reason' => null, 'waiting' => 0, 'for_a_person' => 0, 'read_at' => null, 'told_at' => null];
                    $direction = $policy?->direction ?? 'off';
                    $able = $capabilities->get($key, collect());
                    $own = $policy?->fields ?? [];
                    $preview = $policy?->preview;
                    $isOfNow = $preview !== null && $preview['version'] === $policy->version;
                @endphp
                <details class="k-gate" id="{{ $key }}">
                    <summary>
                        <span class="k-gate__way is-{{ $direction }}" aria-hidden="true"><i></i><i></i></span>
                        <span class="k-gate__name"><b>{{ \App\Services\Odoo\Engine\Words::domain($domain) }}</b><small>{{ $ways[$direction] }}</small></span>
                        @include('admin-views.odoo.engine._state', ['state' => $does['state']])
                        <span class="k-gate__facts">
                            @if ($does['reason'])<span>@include('admin-views.odoo.engine._why', ['code' => $does['reason']])</span>@endif
                            @if ($does['read_at'])<span>{{ translate('odoo_read_last') }}: {{ dateForItsReaders($does['read_at'], 'j M, H:i') }}</span>@endif
                            @if ($does['told_at'])<span>{{ translate('odoo_told_last') }}: {{ dateForItsReaders($does['told_at'], 'j M, H:i') }}</span>@endif
                            @if ($does['waiting'])<span>{{ translate('waits_its_turn') }}: <bdi class="k-num">{{ $does['waiting'] }}</bdi></span>@endif
                            @if ($does['for_a_person'])<a href="{{ route('admin.accounting.odoo.shops.waiting.index', ['kind' => 'events', 'stream' => $row->id]) }}">{{ translate('waits_for_a_person') }}: <bdi class="k-num">{{ $does['for_a_person'] }}</bdi></a>@endif
                        </span>
                        <x-k.icon name="chevron-down" :size="18" />
                    </summary>
                    <div class="k-gate__open">
                        <form method="POST" action="{{ route('admin.accounting.odoo.shops.streams.decide', [$row->id, $key]) }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ $policy?->version ?? 0 }}">
                            <div class="k-fields">
                                <x-k.field :label="translate('odoo_which_way')" for="{{ $key }}-direction"><select class="form-select" id="{{ $key }}-direction" name="direction">@foreach ($directions as $one)<option value="{{ $one->value }}" @selected($direction === $one->value)>{{ $ways[$one->value] }}</option>@endforeach</select></x-k.field>
                                <x-k.field :label="translate('odoo_from_which_day')" for="{{ $key }}-starts" :hint="translate('odoo_what_was_before_is_left_alone')"><input class="form-control" type="date" id="{{ $key }}-starts" name="starts_on" value="{{ $policy?->starts_on?->toDateString() }}"></x-k.field>
                                <x-k.field :label="translate('odoo_when_both_changed_it')" for="{{ $key }}-decides"><select class="form-select" id="{{ $key }}-decides" name="decides">@foreach ($deciders as $who => $words)<option value="{{ $who }}" @selected(($policy?->decides ?? 'ask') === $who)>{{ $words }}</option>@endforeach</select></x-k.field>
                                <x-k.field :label="translate('odoo_read_every')" for="{{ $key }}-every"><span class="k-unit"><input class="form-control" type="number" min="1" max="10080" id="{{ $key }}-every" name="every_minutes" value="{{ $policy?->every_minutes ?? 10 }}" required><x-k.counted class="k-unit__of" of="minute" field="every_minutes" :count="$policy?->every_minutes ?? 10" /></span></x-k.field>
                                <x-k.field :label="translate('odoo_records_at_once')" for="{{ $key }}-batch"><input class="form-control" type="number" min="1" max="1000" id="{{ $key }}-batch" name="batch_size" value="{{ $policy?->batch_size ?? 100 }}" required></x-k.field>
                            </div>
                            @if ($operations->has($key))
                                <fieldset class="k-gate__own"><legend>{{ translate('odoo_acts_with_a_switch_of_their_own') }}</legend>
                                    @foreach ($operations[$key] as $operation)<label><input type="checkbox" name="operations[]" value="{{ $operation->name }}" @checked(in_array($operation->name, $policy?->operations ?? [], true))> <code dir="ltr">{{ $operation->name }}</code></label>@endforeach
                                </fieldset>
                            @endif
                            <details class="k-gate__fields" @if ($own !== []) open @endif>
                                <summary>{{ translate('odoo_fields_that_are_decided_apart') }}: <bdi class="k-num">{{ count($own) }}</bdi></summary>
                                <p>{{ translate('odoo_a_field_may_be_narrower_than_its_domain') }}</p>
                                @foreach ([...array_map(null, array_keys($own), array_values($own)), ['', []], ['', []]] as $place => [$field, $said])
                                    <div class="k-gate__field">
                                        <input class="form-control" dir="ltr" type="text" name="fields[{{ $place }}][name]" value="{{ $field }}" list="odoo-fields-{{ $key }}" placeholder="list_price" aria-label="{{ translate('odoo_name_of_the_field') }}">
                                        <select class="form-select" name="fields[{{ $place }}][direction]" aria-label="{{ translate('odoo_which_way') }}"><option value="">{{ translate('odoo_as_its_domain') }}</option>@foreach ($directions as $one)<option value="{{ $one->value }}" @selected(($said['direction'] ?? null) === $one->value)>{{ $ways[$one->value] }}</option>@endforeach</select>
                                        <select class="form-select" name="fields[{{ $place }}][decides]" aria-label="{{ translate('odoo_when_both_changed_it') }}"><option value="">{{ translate('odoo_as_its_domain') }}</option>@foreach ($deciders as $who => $words)<option value="{{ $who }}" @selected(($said['decides'] ?? null) === $who)>{{ $words }}</option>@endforeach</select>
                                    </div>
                                @endforeach
                                <datalist id="odoo-fields-{{ $key }}">@foreach ($able->where('direction', 'from_odoo') as $one)@foreach ($fields[$one->of] ?? [] as $field)<option value="{{ $field }}"></option>@endforeach @endforeach</datalist>
                            </details>
                            <x-k.step-up id="odoo-decide-{{ $key }}" />
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                        </form>

                        <aside>
                            <h3>{{ translate('odoo_what_is_proved') }}</h3>
                            @if ($able->isEmpty())<p>{{ translate('odoo_no_part_works_with_this_yet') }}</p>@endif
                            <ul class="k-gate__able">
                                @foreach ($able as $one)
                                    <li><code dir="ltr">{{ $one->of }}</code><x-k.badge :tone="$abilities[$one->state->value][1]">{{ $abilities[$one->state->value][0] }}</x-k.badge>@if ($one->reason)<small>@include('admin-views.odoo.engine._why', ['code' => $one->reason])</small>@endif</li>
                                @endforeach
                            </ul>
                            @if (in_array($direction, ['from_odoo', 'both'], true))
                                <h3>{{ translate('odoo_what_a_first_reading_would_do') }}</h3>
                                @if ($isOfNow)
                                    @php
                                        $sums = [];
                                        foreach ($preview['results'] as $result => $count) { $words = $outcomes[$result] ?? $result; $sums[$words] = ($sums[$words] ?? 0) + $count; }
                                    @endphp
                                    <dl class="k-gate__would">@foreach ($sums as $words => $count)<div><dt>{{ $words }}</dt><dd class="k-num">{{ number_format($count) }}</dd></div>@endforeach</dl>
                                    <p>{{ translate('odoo_records_looked_at') }}: <bdi class="k-num">{{ number_format($preview['read']) }}</bdi>@if (! $preview['is_whole']) <b>{{ translate('odoo_that_is_not_all_of_them') }}</b>@endif</p>
                                    @if ($preview['not_there'] ?? [])
                                        <p><small>{{ translate('odoo_this_release_has_not') }}: @foreach ($preview['not_there'] as $model)<code dir="ltr">{{ $model }}</code> @endforeach</small></p>
                                    @endif
                                    @foreach (['refused', 'conflict', 'needs_tying'] as $result)
                                        @if ($preview['examples'][$result] ?? [])<p><small>{{ $outcomes[$result] }}: @foreach ($preview['examples'][$result] as $example)<bdi class="k-num">#{{ \Illuminate\Support\Str::after($example, ',') }}</bdi> @endforeach</small></p>@endif
                                    @endforeach
                                @else
                                    <p>{{ translate('odoo_nothing_is_taken_in_before_you_saw_it') }}</p>
                                @endif
                                <div class="k-gate__do">
                                    <form method="POST" action="{{ route('admin.accounting.odoo.shops.streams.preview', [$row->id, $key]) }}">@csrf<button class="k-btn k-btn--secondary" type="submit"><x-k.icon name="eye" :size="16" />{{ translate($isOfNow ? 'odoo_look_again' : 'odoo_show_me') }}</button></form>
                                    @if ($isOfNow && ! $policy->previewed_at)<form method="POST" action="{{ route('admin.accounting.odoo.shops.streams.accept', [$row->id, $key]) }}">@csrf<x-k.step-up id="odoo-accept-{{ $key }}" /><button class="k-btn k-btn--primary" type="submit">{{ translate('odoo_i_saw_it_begin') }}</button></form>@endif
                                </div>
                            @endif
                        </aside>
                    </div>
                </details>
            @endforeach
        </div>
    </div>
@endsection
