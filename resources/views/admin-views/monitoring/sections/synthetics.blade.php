{{--
    The visitor who walks through the shop by himself every few minutes: his stops are stones on a path, joined by his footprints. A stone
    says how often the page opened, a cracked red one is where he stumbled last. A stop he never reached stays an outline, never a zero.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\Operations\MonitoringConfiguration;

    $targets = $panel['targets'];
    $runner = $panel['runner'];
    $journeys = $panel['journeys'];
    $series = $panel['series'];
    $failures = $panel['failures'];
    $timeline = $panel['timeline'];
    $walked = collect($journeys['rows'] ?? [])->keyBy('key');
    $stops = collect($targets['rows'] ?? [])->map(fn (array $target) => ['target' => $target, 'seen' => $walked->get($target['key'])]);
    $stops = $stops->concat($walked->where('defined', false)->values()->map(fn (array $seen) => ['target' => null, 'seen' => $seen]));
    $saved = $permissions->canEditSettings() ? collect(app(MonitoringConfiguration::class)->journeys()) : collect();
    $at = fn (?string $stamp): string => $stamp === null ? '—' : dateForItsReaders(date: $stamp, format: 'j M, H:i');
    $stepOf = fn (?string $status): string => match ($status) { 'ok' => 'well', 'degraded' => 'slow', 'failing' => 'fell', null => 'none', default => 'none' };
    $saidOf = fn (?string $status): string => match ($status) { 'ok' => translate('the_page_opened'), 'degraded' => translate('it_opened_too_slowly'), 'failing' => translate('he_stumbled_here'), null => translate('he_was_not_here_yet'), default => translate('he_could_not_look') };
    $named = fn (array $stop): string => $stop['target']['name'] ?? $stop['seen']['name'] ?? $stop['seen']['key'] ?? '—';
    $fell = $stops->filter(fn (array $stop) => ($stop['seen']['last_status'] ?? null) === 'failing');
    $graded = $walked->sum('graded');
    $none = $stops->isEmpty();
    $nameOfKey = fn (string $key): string => $walked->get($key)['name'] ?? $key;
@endphp
<x-k.area name="machine-watch" script />

<section class="k-walk-stage k-pane k-night k-stage" aria-labelledby="k-walk-title" data-k-named>
    <header>
        <div>
            <h2 id="k-walk-title">{{ match (true) {
                $targets['state'] === 'failed' || $targets['state'] === 'no_data' => translate('his_way_could_not_be_read'),
                $none => translate('nobody_walks_through_the_shop_yet'),
                $fell->isNotEmpty() => strtr(translate('he_stumbled_at_:stop'), [':stop' => $fell->map($named)->implode(translate('list_comma'))]),
                $graded === 0 => translate('he_has_not_set_out_yet'),
                default => translate('he_came_through_everywhere'),
            } }}</h2>
            <p>{{ $none ? translate('give_him_the_first_page_and_he_opens_it_every_few_minutes') : ($runner['last_checked_at'] ? strtr(translate('he_was_last_seen_:time'), [':time' => $at($runner['last_checked_at'])]) : strtr(translate('he_should_set_out_every_:time'), [':time' => InWords::lasting(seconds: $runner['cadence_minutes'] * 60)])) }}</p>
        </div>
        @if ($permissions->canEditSettings())<button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#k-stop"><x-k.icon name="plus" :size="16" />{{ translate('add_a_stop') }}</button>@endif
    </header>
    <ol class="k-walk">
        <li class="k-walk__him" aria-hidden="true"><x-k.icon name="user" :size="26" /></li>
        @foreach ($stops as $stop)
            <li data-step="{{ $stepOf($stop['seen']['last_status'] ?? null) }}" @if ($stop['target'] === null) data-left @endif>
                <a href="#k-stop-{{ $loop->index }}">
                    <span class="k-walk__stone"><b class="k-num">{{ ($stop['seen']['pass_rate'] ?? null) === null ? '—' : InWords::share(percent: $stop['seen']['pass_rate']) }}</b></span>
                    <strong><bdi>{{ $named($stop) }}</bdi></strong>
                    <small>{{ isset($stop['seen']['last_duration_ms']) ? InWords::took(milliseconds: $stop['seen']['last_duration_ms']) : $saidOf($stop['seen']['last_status'] ?? null) }}</small>
                </a>
            </li>
        @endforeach
        @if ($none)
            @foreach (['the_front_page', 'a_product', 'the_basket', 'the_checkout'] as $example)<li data-step="none" data-left><a><span class="k-walk__stone"></span><strong>{{ translate($example) }}</strong></a></li>@endforeach
        @endif
    </ol>
</section>

<ul class="k-warns">
    @if ($runner['state'] === 'collector_offline' && !$none)
        <li data-loud="warning"><b>{{ translate('he_did_not_set_out_once_in_this_time') }}</b><span>{{ strtr(translate('he_should_have_set_out_:count_times'), [':count' => InWords::counted(of: 'time', count: (int) $runner['expected_runs'])]) }}</span><x-mon.server-says :note="$runner['note']" :remedy="$runner['remedy']" /></li>
    @elseif ($runner['state'] === 'failed')
        <li data-loud="warning"><b>{{ translate('what_he_wrote_down_could_not_be_read') }}</b><x-mon.server-says :note="$runner['note']" /></li>
    @elseif (!empty($runner['disagrees_with_targets']))
        <li data-loud="warning"><b>{{ translate('he_walks_another_way_than_the_one_saved_here') }}</b><x-mon.server-says :note="$runner['note']" :remedy="$runner['remedy']" /></li>
    @endif
    @if (in_array($targets['state'], ['failed', 'no_data'], true))<li data-loud="warning"><b>{{ translate('the_saved_stops_could_not_be_read') }}</b><x-mon.server-says :note="$targets['note']" :remedy="$targets['remedy']" /></li>@endif
</ul>

@if (!$none)
    <section aria-labelledby="k-stops-title">
        <h2 class="k-title" id="k-stops-title">{{ strtr(translate('his_stops_:lately'), [':lately' => lcfirst(InWords::lately(range: $range))]) }}</h2>
        <ol class="k-cases k-halts">
            @foreach ($stops as $stop)
                @php $target = $stop['target']; $seen = $stop['seen']; $mine = $target === null ? null : ($saved->firstWhere('name', $target['name']) ?? null); @endphp
                <li class="k-case" id="k-stop-{{ $loop->index }}" data-k-line data-step="{{ $stepOf($seen['last_status'] ?? null) }}">
                    <details>
                        <summary>
                            <span class="k-halts__stone" aria-hidden="true"></span>
                            <span class="k-case__what"><b><bdi>{{ $named($stop) }}</bdi></b><small>{{ $target === null ? translate('he_is_not_sent_there_any_more') : ($target['probed'] ? $saidOf($seen['last_status'] ?? null) : translate('he_is_never_sent_there')) }}</small></span>
                            <span class="k-case__since">{{ $at($seen['last_checked_at'] ?? null) }}<small>{{ ($seen['last_checked_minutes_ago'] ?? null) === null ? '' : InWords::ago(seconds: $seen['last_checked_minutes_ago'] * 60) }}</small></span>
                            <span class="k-case__taken">{{ $seen === null ? translate('not_measured_here') : strtr(translate('opened_:passed_of_:all'), [':passed' => InWords::figure(value: $seen['passed']), ':all' => InWords::figure(value: $seen['graded'])]) }}</span>
                            <x-k.icon name="chevron-down" :size="18" />
                        </summary>
                        <div class="k-case__more">
                            <p class="k-alarm__code"><code dir="ltr">{{ $target['url'] ?? $seen['url'] ?? '—' }}</code></p>
                            <dl class="k-alarm__facts">
                                @if ($seen !== null)
                                    <div><dt>{{ translate('on_average') }}</dt><dd>{{ InWords::took(milliseconds: $seen['avg_ms']) ?? '—' }}</dd><dd><small>{{ $seen['min_ms'] === null ? '' : strtr(translate('fastest_:min_slowest_:max'), [':min' => InWords::took(milliseconds: $seen['min_ms']), ':max' => InWords::took(milliseconds: $seen['max_ms_observed'])]) }}</small></dd></div>
                                    <div><dt>{{ translate('too_slow') }}</dt><dd>{{ InWords::figure(value: $seen['degraded']) }}</dd></div>
                                    <div><dt>{{ translate('stumbled') }}</dt><dd>{{ InWords::figure(value: $seen['failing']) }}</dd></div>
                                    @if ($seen['ungraded'] > 0)<div><dt>{{ translate('did_not_look') }}</dt><dd>{{ InWords::figure(value: $seen['ungraded']) }}</dd></div>@endif
                                    @if ($seen['series_avg_ms'] !== null)<div><dt>{{ translate('on_average_as_the_daily_books_say') }}</dt><dd>{{ InWords::took(milliseconds: $seen['series_avg_ms']) }}</dd><dd><small>{{ strtr(translate('at_most_:value'), [':value' => InWords::took(milliseconds: $seen['series_max_ms'])]) }}</small></dd></div>@endif
                                @endif
                                @if (($target['max_ms'] ?? null) !== null)<div><dt>{{ translate('too_slow_from') }}</dt><dd>{{ InWords::took(milliseconds: $target['max_ms']) }}</dd></div>@endif
                                @if (($target['expect_status'] ?? null) !== null)<div><dt>{{ translate('the_answer_it_must_give') }}</dt><dd>{{ $target['expect_status'] }}</dd></div>@endif
                                @if (($target['expect_text'] ?? null) !== null)<div><dt>{{ translate('words_that_must_stand_there') }}</dt><dd><bdi>{{ $target['expect_text'] }}</bdi></dd></div>@endif
                            </dl>
                            @if ($target !== null && $target['key_collision'])<p class="k-mr-lead">{{ translate('its_name_holds_no_latin_letter_so_its_answers_cannot_be_told_apart') }}</p>@endif
                            <x-mon.server-says :note="implode(' ', array_filter([$seen['last_detail'] ?? null, $target['skip_reason'] ?? null, empty($target['ignored_fields']) ? null : implode(', ', $target['ignored_fields'])]))" :source="$seen['key'] ?? null" />
                            @if ($mine !== null)
                                <details class="k-mr-sure"><summary>{{ translate('do_not_send_him_there_any_more') }}</summary>
                                    <form action="{{ route('admin.monitoring.actions.synthetics.remove') }}" method="post">@csrf<input type="hidden" name="name" value="{{ $mine['name'] }}"><p>{{ translate('what_he_saw_there_stays_in_the_books') }}</p><button class="k-btn k-btn--danger k-btn--sm">{{ translate('take_the_stop_away') }}</button></form>
                                </details>
                            @endif
                        </div>
                    </details>
                </li>
            @endforeach
        </ol>
        @if ($targets['truncated'] ?? false)<p class="k-mr-lead">{{ strtr(translate('only_the_first_:count_are_read'), [':count' => $targets['limit']]) }}</p>@endif
        @if (($targets['probeable'] ?? 0) > $targets['probe_limit'])<p class="k-mr-lead">{{ strtr(translate('he_walks_to_:count_at_most'), [':count' => $targets['probe_limit']]) }}</p>@endif
    </section>
@endif
@include('admin-views.monitoring.actions._synthetics', ['permissions' => $permissions])

<div class="k-mr-folds">
    <x-mon.fold :title="translate('where_he_stumbled')" :said="$failures['state'] === 'ok' ? count($failures['rows']) : null" :open="$failures['state'] === 'ok' && $fell->isNotEmpty()">
        @if ($failures['state'] === 'ok' && !empty($failures['rows']))
            <ol class="k-calm">
                @foreach ($failures['rows'] as $failure)
                    <li><b><bdi>{{ $nameOfKey($failure['key']) }}</bdi></b><span>{{ $at($failure['checked_at']) }}{{ translate('list_comma') }}{{ $saidOf($failure['status']) }}@if ($failure['duration_ms'] !== null){{ translate('list_comma') }}{{ InWords::took(milliseconds: $failure['duration_ms']) }}@endif</span>
                        <x-mon.server-says :note="$failure['detail']" :source="empty($failure['context']) ? null : sideBySide(collect($failure['context'])->map(fn ($value, $name) => $name . ' ' . (is_scalar($value) ? $value : json_encode($value)))->all())" /></li>
                @endforeach
            </ol>
            @if ($failures['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$failures['state']" :title="$failures['state'] === 'failed' ? translate('what_he_wrote_down_could_not_be_read') : translate('he_stumbled_nowhere_in_this_time')" :note="$failures['note']" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('hour_after_hour')">
        @if ($timeline['state'] === 'ok')
            <x-mon.table :columns="[translate('at_what_time'), translate('looked'), translate('stumbled')]" :rows="collect($timeline['points'])->reverse()->take(60)->map(fn (array $point) => [$at($point['t']), InWords::figure(value: $point['hits']), ['text' => InWords::figure(value: $point['errors']), 'tone' => $point['errors'] > 0 ? 'bad' : null]])->values()->all()" />
            @if ($timeline['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$timeline['state']" :title="translate('there_is_no_hour_to_show_yet')" :note="$timeline['note']" />
        @endif
        <x-mon.server-says :note="$series['seam_note'] ?? null" :remedy="$series['remedy'] ?? null" :source="$series['source']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('where_this_comes_from')">
        <p class="k-mr-lead">{{ translate('he_only_opens_pages_he_never_buys_never_signs_in_and_changes_nothing') }}</p>
        <x-mon.readings :metrics="$panel['headline'] ?? []" />
        @if (!empty($runner['statuses']))<x-mon.table :columns="[translate('the_verdict'), translate('how_many_times_so_far')]" :rows="collect($runner['statuses'])->map(fn ($runs, $status) => [in_array($status, $panel['statuses'], true) ? translate($status) : $status, InWords::figure(value: $runs)])->values()->all()" />@endif
        <x-mon.server-says :note="$panel['shape']['note']" :remedy="$panel['shape']['remedy']" :source="$journeys['source']" />
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
