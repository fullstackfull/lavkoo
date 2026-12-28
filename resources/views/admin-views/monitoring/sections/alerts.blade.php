{{--
    Alerts: what rings now? The rules are bells on a beam: one that rings has swung out, one that was silenced is wrapped. Whether anybody still
    looks at the bells is said first: calm bells nobody has looked at for hours are the most dangerous picture there is.
--}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\InWords;

    $engine = $panel['engine'] ?? [];
    $summary = $panel['summary'] ?? [];
    $rules = $panel['rules'] ?? [];
    $firing = $panel['firing'] ?? [];
    $events = $panel['events'] ?? [];
    $canChange = $permissions->canEditSettings();
    $isAwake = ($engine['state'] ?? 'ok') === 'ok';
    $isTold = ($rules['mode'] ?? '') !== 'not_yet_created';
    $since = InWords::ago(seconds: $engine['age_seconds'] ?? null);

    // What rings hangs first, then what is about to, then what is quiet; the silenced ones hang last.
    $order = array_flip(['critical', 'warning', 'pending', 'unreadable', 'never_evaluated', 'ok', 'not_yet_created', 'disabled']);
    $bells = collect($rules['rows'] ?? [])->sortBy(fn (array $rule) => $order[$rule['state']] ?? 4)->values()->map(fn (array $rule, int $place) => $rule + ['number' => $place + 1]);
    $rings = $bells->whereIn('state', ['critical', 'warning']);
    $blind = collect($firing['blind'] ?? []);
    $longest = fn (?array $pair): ?string => $pair === null ? null : ($pair['min'] === $pair['max'] ? InWords::lasting(seconds: $pair['min']) : strtr(translate('from_:least_to_:most'), [':least' => InWords::lasting(seconds: $pair['min']), ':most' => InWords::lasting(seconds: $pair['max'])]));
@endphp
<x-k.area name="machine-watch" script />
<svg class="k-shapes" aria-hidden="true"><symbol id="k-bell" viewBox="0 0 40 44"><path class="is-loop" d="M20 1.5v5" /><path class="is-body" d="M20 6c-8.300 0-12.500 6-12.500 13.500v7.500L4 34h32l-3.500-7V19.500C32.500 12 28.300 6 20 6Z" /><path class="is-clapper" d="M15.500 37.500a4.600 4.600 0 0 0 9 0" /></symbol></svg>

<section class="k-belfry k-pane k-night k-stage" aria-labelledby="k-belfry-title" @unless ($isAwake) data-asleep @endunless>
    <header>
        <div>
            <h2 id="k-belfry-title">{{ match (true) {
                ($engine['state'] ?? '') === 'stale' => strtr(translate('nobody_has_looked_at_the_bells_since_:time'), [':time' => InWords::lasting(seconds: $engine['age_seconds'])]),
                ($engine['state'] ?? '') === 'never_run' => translate('nobody_has_ever_looked_at_the_bells'),
                ($engine['state'] ?? '') === 'no_rules' => translate('no_bell_hangs_yet'),
                ($engine['state'] ?? '') === 'failed' => translate('the_bells_could_not_be_read'),
                !$isAwake => translate('no_bell_is_looked_at'),
                $rings->isNotEmpty() => strtr(translate('it_rings_now_:count'), [':count' => $rings->count()]),
                default => translate('it_is_quiet_everywhere'),
            } }}</h2>
            <p>{{ match (true) {
                !$isAwake && $rings->isNotEmpty() => strtr(translate('what_hangs_here_is_how_they_stood_then_:count_rang'), [':count' => $rings->count()]),
                !$isAwake && $isTold && $bells->isNotEmpty() => translate('they_were_quiet_then_but_that_says_nothing_about_now'),
                !$isAwake => translate('nobody_would_be_told_if_something_broke'),
                default => strtr(translate('last_looked_at_:time'), [':time' => $since ?? '']),
            } }}</p>
            @unless ($isAwake)<x-mon.server-says :note="$engine['note'] ?? null" :remedy="$engine['remedy'] ?? null" />@endunless
        </div>
        @if ($canChange)<button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#k-rule" data-k-rule="{}"><x-k.icon name="plus" :size="16" />{{ translate('hang_a_new_bell') }}</button>@endif
    </header>
    @if ($bells->isNotEmpty())
        <ol class="k-belfry__beam">
            @foreach ($bells as $rule)
                <li data-bell="{{ $rule['state'] }}">
                    <a href="#k-alarm-{{ $rule['number'] }}">
                        <svg viewBox="0 0 40 44" aria-hidden="true"><use href="#k-bell" /></svg>
                        <b dir="auto">{{ AlarmsInWords::bell(rule: $rule) }}</b>
                        <small>{{ $rule['evaluated'] ? (AlarmsInWords::amount(metric: $rule['metric'], value: $rule['last_value']) ?? translate('no_reading')) : ($rule['state'] === 'disabled' ? translate('it_was_silenced') : translate('no_reading')) }}</small>
                    </a>
                </li>
            @endforeach
        </ol>
    @endif
</section>

@if ($blind->isNotEmpty())
    <p class="k-watch-word"><x-k.icon name="eye-off" />{{ strtr(translate('these_bells_cannot_ring_because_nothing_was_measured_for_two_days_:names'), [':names' => $blind->map(fn (array $rule) => AlarmsInWords::name(name: $rule['name']))->implode(translate('list_comma'))]) }}</p>
@endif

@if ($bells->isNotEmpty())
    <section aria-labelledby="k-alarms-title">
        <h2 class="k-title" id="k-alarms-title">{{ $isTold ? translate('when_does_each_bell_ring') : translate('the_bells_that_would_hang_here') }}</h2>
        @if (!$isTold || ($rules['state'] ?? '') === 'failed')
            <x-mon.server-says :note="$rules['note'] ?? null" :remedy="$rules['remedy'] ?? null" />
        @endif
        <ol class="k-alarms">
            @foreach ($bells as $rule)
                @include('admin-views.monitoring.partials._alarm', ['rule' => $rule, 'number' => $rule['number'], 'canChange' => $canChange, 'range' => $range])
            @endforeach
        </ol>
        @if ($rules['truncated'] ?? false)<p class="k-mr-lead">{{ translate('only_the_first_bells_stand_here') }}</p>@endif
    </section>
@elseif (($rules['state'] ?? '') === 'failed')
    <x-mon.missing state="failed" :title="translate('the_bells_could_not_be_read')" :note="$rules['note'] ?? null" :remedy="$rules['remedy'] ?? null" />
@endif

@if ($canChange)
    <form class="k-belfry__again" action="{{ route('admin.monitoring.actions.alert-rule', ['action' => 'seed']) }}" method="post">
        @csrf
        <p>{{ translate('the_bells_that_came_with_the_shop_can_be_hung_again_yours_stay_as_they_are') }}</p>
        <button class="k-btn k-btn--secondary k-btn--sm"><x-k.icon name="undo" :size="15" />{{ translate('hang_them_again') }}</button>
    </form>
@endif
@include('admin-views.monitoring.actions._alert-rule', ['permissions' => $permissions, 'rules' => $rules])

<section aria-labelledby="k-rang-title">
    <h2 class="k-title" id="k-rang-title">{{ translate('what_rang_so_far') }}</h2>
    @if (!empty($events['rows']))
        <ul class="k-rang">
            @foreach ($events['rows'] as $event)
                @php [$name, $became] = AlarmsInWords::title(title: $event['title']); @endphp
                <li data-became="{{ $became ?? $event['severity'] }}" @if ($loop->index >= 12) data-k-later hidden @endif>
                    <svg viewBox="0 0 40 44" aria-hidden="true"><use href="#k-bell" /></svg>
                    <b dir="auto">{{ $name }}</b>
                    <span>{{ match ($became) { 'critical' => translate('rang_loudly'), 'warning' => translate('rang_softly'), 'recovered' => translate('went_quiet'), default => $event['description'] } }}</span>
                    <time>{{ dateForItsReaders(date: $event['at'], format: 'j M, H:i') }}</time>
                </li>
            @endforeach
        </ul>
        @if (count($events['rows']) > 12)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => count($events['rows']) - 12]) }}</button>@endif
    @else
        <x-mon.missing :state="($events['state'] ?? '') === 'failed' ? 'failed' : 'no_data'" :title="($events['state'] ?? '') === 'failed' ? translate('the_alert_history_could_not_be_read') : translate('no_bell_has_rung_so_far')" :note="$events['note'] ?? null">
            {{-- The rules count their own ringing. A diary that could not be read does not contradict them, and is not reported as if it did. --}}
            @if (($events['discrepancy'] ?? null) === 'missing_from_timeline')
                <p>{{ strtr(translate('the_bells_say_they_rang_:count_times_and_none_of_it_stands_in_the_diary'), [':count' => number_format($events['firings_recorded_in_state'])]) }}</p>
            @elseif (($events['discrepancy'] ?? null) === 'not_comparable')
                <p>{{ strtr(translate('the_bells_say_they_rang_:count_times_the_diary_could_not_be_asked'), [':count' => number_format($events['firings_recorded_in_state'])]) }}</p>
            @endif
        </x-mon.missing>
    @endif
</section>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('why_the_bells_do_not_ring_for_nothing')">
        <ul class="k-calm">
            <li><b>{{ $longest($summary['hold_seconds'] ?? null) ?? '—' }}</b><span>{{ translate('it_has_to_last_one_bad_moment_rings_no_bell') }}</span></li>
            <li><b>{{ $longest($summary['cooldown_seconds'] ?? null) ?? '—' }}</b><span>{{ translate('so_long_the_same_bell_sends_no_second_letter_but_this_page_always_shows_how_it_is') }}</span></li>
            <li><b>{{ strtr(translate(':some_of_:all'), [':some' => $summary['with_recovery_threshold'] ?? 0, ':all' => $summary['total'] ?? 0]) }}</b><span>{{ translate('go_quiet_only_well_below_the_limit_so_they_do_not_ring_on_and_off') }}</span></li>
            <li><b><a href="{{ route('admin.monitoring.section', ['section' => 'incidents', 'range' => $range]) }}">{{ translate('incidents') }}</a></b><span>{{ translate('bells_that_ring_together_become_one_incident') }}</span></li>
            <li><b class="k-num">{{ $summary['metric_never_seen'] ?? 0 }}</b><span>{{ translate('bells_without_a_measurement_stay_quiet_because_nothing_read_is_not_a_zero') }}</span></li>
        </ul>
    </x-mon.fold>
    <x-mon.fold :title="translate('who_looks_at_the_bells')" :lead="translate('every_minute_all_bells_are_looked_at')">
        <x-mon.readings :metrics="$panel['readings']" />
        <x-mon.server-says :note="($engine['schedule'] ?? '') . '. Times are shown in ' . ($engine['timezone'] ?? '') . '.'" />
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
