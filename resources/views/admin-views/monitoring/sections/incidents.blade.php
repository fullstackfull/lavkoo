{{--
    Incidents: an incident is a tale. The gravest one that still goes on is told on the stage, with its hours; the others are told when they are
    opened; what is over lies as a thread in its place in time. An incident is only what a bell noticed, so whether anybody listens to the bells
    is said before any count: an empty page would otherwise be the most comforting lie of the house.
--}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\EventsInWords;
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\Support\StripOfTime;

    $window = $panel['window'];
    $detector = $panel['detector'];
    $filters = $panel['filters'];
    $open = $panel['open'];
    $history = $panel['history'];
    $options = $panel['options'];
    $resolution = $panel['resolution'];
    $events = $panel['events'];
    $clearUrl = route('admin.monitoring.section', ['section' => 'incidents', 'range' => $range]);

    $loud = ['critical' => 0, 'major' => 1, 'warning' => 2, 'minor' => 3];
    $going = collect($open['rows'] ?? [])->sortBy(fn (array $incident) => [$loud[$incident['severity']] ?? 4, -strtotime((string) $incident['started_at'])])->values();
    $first = $going->first();
    $nameOf = fn (array $incident): string => AlarmsInWords::title(title: $incident['title'])[0];
    $alike = $going->slice(1)->groupBy($nameOf);
    $threads = collect($history['rows'] ?? [])->groupBy($nameOf);
    $places = fn (array $incident): ?string => $incident['affected_services']['state'] === 'ok' ? collect($incident['affected_services']['rows'])->map(fn (string $service) => EventsInWords::place(service: $service))->implode(translate('list_comma')) : null;
    $factsOf = fn (array $incident, bool $inFull = false): string => collect([
        strtr(translate('incident_:number'), [':number' => $incident['id']]),
        $inFull && $incident['age_minutes'] !== null ? strtr(lcfirst(translate('it_goes_on_for_:time')), [':time' => InWords::lasting(seconds: $incident['age_minutes'] * 60)]) : null,
        ($touched = $places($incident)) ? ($inFull ? strtr(lcfirst(translate('it_touches_:places')), [':places' => $touched]) : $touched) : null,
    ])->filter()->implode(translate('list_comma'));

    // A value somebody wrote by hand, or one a link asks for, is offered as well: a filter must never hide what is there.
    $choices = fn (array $written, array $held, string $asked) => collect($written)->merge(array_keys($held))->when(!in_array($asked, ['all', 'open_only'], true), fn ($all) => $all->push($asked))->unique()->values();
    $severities = $choices($panel['definition']['severities_written'], $options['severities'], $filters['severity']);
    $statuses = $choices($panel['definition']['statuses_written'], $options['statuses'], $filters['status']);
    $statusOf = fn (string $status): string => match ($status) { 'open' => translate('it_still_goes_on'), 'resolved' => translate('it_was_over'), default => $status };
    $strip = new StripOfTime(since: $window['since'], until: $window['until']);
    $lasted = fn (int|float|null $seconds): string => $seconds === null ? translate('not_measured_here') : InWords::lasting(seconds: $seconds);
@endphp
<x-k.area name="machine-watch" script />

<section class="k-tales-stage k-pane k-night k-stage" aria-labelledby="k-incidents-title">
    <header>
        <p class="k-tales-stage__count">
            @if ($open['state'] === 'ok' || $open['state'] === 'no_data')
                <b class="k-num">{{ InWords::figure(value: $open['total'] ?? count($open['rows'])) }}</b>
                <span>{{ translate('incidents_that_still_go_on') }} @if (!empty($open['critical']))<small>{{ strtr(translate('grave_ones_:count'), [':count' => $open['critical']]) }}</small>@endif @if (!empty($open['oldest_age_minutes']))<small>{{ strtr(translate('the_oldest_for_:time'), [':time' => InWords::lasting(seconds: $open['oldest_age_minutes'] * 60)]) }}</small>@endif</span>
            @else
                <span>{{ translate('the_incidents_could_not_be_read') }}</span>
            @endif
        </p>
        @if ($detector['can_open_incidents'] !== true)
            <div class="k-watch-word"><x-k.icon name="eye-off" /><div>{{ $detector['can_open_incidents'] === false ? translate('no_new_incident_can_be_noticed_now_because_nobody_looks_at_the_bells') : translate('whether_a_new_incident_would_be_noticed_is_not_known') }}
                <a href="{{ route('admin.monitoring.section', ['section' => 'alerts', 'range' => $range]) }}">{{ translate('to_the_bells') }}</a>
                <x-mon.server-says :note="$detector['note']" :remedy="$detector['remedy']" /></div></div>
        @endif
    </header>
    @if ($first)
        <div class="k-tales-stage__first" id="k-case-{{ $first['id'] }}">
            <h2 id="k-incidents-title" dir="auto">{{ $nameOf($first) }}</h2>
            <p>{{ $factsOf($first, true) }}</p>
            @include('admin-views.monitoring.partials._tale', ['incident' => $first])
            @include('admin-views.monitoring.partials._signs', ['incident' => $first])
            @include('admin-views.monitoring.actions._incident', ['incident' => $first, 'permissions' => $permissions])
        </div>
    @elseif ($open['state'] === 'ok' || $open['state'] === 'no_data')
        <h2 id="k-incidents-title">{{ $detector['can_open_incidents'] === true ? translate('nothing_is_broken_that_a_bell_would_notice') : translate('no_incident_is_open') }}</h2>
    @else
        <h2 id="k-incidents-title">{{ InWords::missing(state: $open['state']) }}</h2>
        <x-mon.server-says :note="$open['note'] ?? null" :remedy="$open['remedy'] ?? null" />
    @endif
</section>

@if ($going->count() > 1)
    <section aria-labelledby="k-going-title" data-k-named>
        <h2 class="k-title" id="k-going-title">{{ translate('what_also_still_goes_on') }}</h2>
        <ol class="k-cases">
            {{-- The same trouble that came again and again is one line, and its incidents stand in it. --}}
            @foreach ($alike as $name => $incidents)
                @if ($incidents->count() === 1)
                    @include('admin-views.monitoring.partials._incident-line', ['incident' => $incidents->first(), 'isLater' => $loop->index >= 6])
                @else
                    <li class="k-case" id="k-alike-{{ $loop->index }}" data-k-line data-loud="{{ $incidents->first()['severity'] }}" @if ($loop->index >= 6) data-k-later hidden @endif>
                        <details>
                            <summary>
                                <i class="k-case__light" aria-hidden="true"></i>
                                <span class="k-case__what"><b><bdi>{{ $name }}</bdi></b><small>{{ strtr(translate('it_happened_:times_and_each_still_goes_on'), [':times' => InWords::counted(of: 'time', count: $incidents->count())]) }}</small></span>
                                <span class="k-case__since">{{ strtr(translate('for_:time'), [':time' => InWords::lasting(seconds: (int) $incidents->max('age_minutes') * 60)]) }}<small>{{ strtr(translate('the_last_one_:time'), [':time' => dateForItsReaders(date: $incidents->max('started_at'), format: 'j M, H:i')]) }}</small></span>
                                <span class="k-case__taken">{{ $incidents->whereNotNull('acknowledged_at')->isEmpty() ? translate('nobody_has_taken_it_yet') : strtr(translate('taken_:some_of_:all'), [':some' => $incidents->whereNotNull('acknowledged_at')->count(), ':all' => $incidents->count()]) }}</span>
                                <x-k.icon name="chevron-down" :size="18" />
                            </summary>
                            <ol class="k-cases k-cases--within">
                                @foreach ($incidents as $incident)@include('admin-views.monitoring.partials._incident-line', ['incident' => $incident, 'isLater' => false, 'numbered' => strtr(translate('incident_:number'), [':number' => $incident['id']]), 'beside' => $places($incident) ?? ''])@endforeach
                            </ol>
                        </details>
                    </li>
                @endif
            @endforeach
        </ol>
        @if ($alike->count() > 6)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => $alike->count() - 6]) }}</button>@endif
        @if ($open['truncated'])<p class="k-mr-lead">{{ strtr(translate('more_are_open_than_stand_here_:shown_of_:total'), [':shown' => $open['limit'], ':total' => $open['total']]) }}</p>@endif
    </section>
@endif

<section aria-labelledby="k-threads-title">
    <h2 class="k-title" id="k-threads-title">{{ strtr(translate('what_began_:lately'), [':lately' => lcfirst(InWords::lately(range: $range))]) }}</h2>
    @if ($resolution['state'] === 'ok')
        <dl class="k-mr-figures">
            <div><dt>{{ translate('they_began') }}</dt><dd><b class="k-num">{{ InWords::figure(value: $resolution['started']) }}</b></dd></div>
            <div><dt>{{ translate('they_are_over') }}</dt><dd><b class="k-num">{{ InWords::figure(value: $resolution['resolved']) }}</b></dd></div>
            <div><dt>{{ translate('until_it_was_noticed') }}</dt><dd><b>{{ $lasted($resolution['mttd_seconds']) }}</b></dd></div>
            <div><dt>{{ translate('until_it_was_over') }}</dt><dd><b>{{ $lasted($resolution['mttr_seconds']) }}</b></dd></div>
        </dl>
    @endif
    <form method="get" class="k-diary-ask">
        <input type="hidden" name="range" value="{{ $range }}">
        <select name="severity" class="k-select" aria-label="{{ translate('how_grave') }}">
            <option value="all" @selected($filters['severity'] === 'all')>{{ translate('however_grave') }}</option>
            @foreach ($severities as $severity)<option value="{{ $severity }}" @selected($filters['severity'] === $severity)>{{ EventsInWords::loudness(severity: $severity) }} @if (isset($options['severities'][$severity])) ({{ InWords::figure(value: $options['severities'][$severity]) }})@endif</option>@endforeach
        </select>
        <select name="status" class="k-select" aria-label="{{ translate('over_or_not') }}">
            <option value="all" @selected($filters['status'] === 'all')>{{ translate('over_or_not') }}</option>
            <option value="open_only" @selected($filters['status'] === 'open_only')>{{ translate('everything_that_still_goes_on') }}</option>
            @foreach ($statuses as $status)<option value="{{ $status }}" @selected($filters['status'] === $status)>{{ $statusOf($status) }} @if (isset($options['statuses'][$status])) ({{ InWords::figure(value: $options['statuses'][$status]) }})@endif</option>@endforeach
        </select>
        <button type="submit" class="k-btn k-btn--secondary">{{ translate('show') }}</button>
        @if ($filters['narrowed'])<a class="k-btn k-btn--ghost" href="{{ $clearUrl }}">{{ translate('show_everything') }}</a>@endif
    </form>
    @if (($options['state'] ?? 'ok') === 'failed')<x-mon.server-says :note="$options['note']" />@endif

    @if ($history['state'] === 'ok' && !empty($history['rows']))
        <div class="k-threads">
            <p class="k-threads__hours" aria-hidden="true">@foreach ($strip->marks() as $mark)<i style="--k-at: {{ $mark['at'] }}%">{{ dateForItsReaders(date: $mark['moment'], format: $mark['format']) }}</i>@endforeach</p>
            <ol>
                {{-- One thread for each trouble: whatever came again lies on the same thread, and is told one by one when it is opened. --}}
                @foreach ($threads as $name => $incidents)
                    @php $goesOn = $incidents->where('is_open', true); $only = $incidents->count() === 1 ? $incidents->first() : null; @endphp
                    <li data-loud="{{ $incidents->sortBy(fn (array $incident) => $loud[$incident['severity']] ?? 4)->first()['severity'] }}" @if ($loop->index >= 14) data-k-later hidden @endif>
                        <{{ $only ? 'div' : 'details' }}>
                            <{{ $only ? 'div' : 'summary' }} class="k-threads__row">
                                <span class="k-threads__what">@if ($only && $going->contains('id', $only['id']))<a href="#k-case-{{ $only['id'] }}"><bdi>{{ $name }}</bdi></a>@else<b><bdi>{{ $name }}</bdi></b>@endif<small>{{ $only ? dateForItsReaders(date: $only['started_at'], format: 'j M, H:i') : InWords::counted(of: 'time', count: $incidents->count()) }}</small></span>
                                <span class="k-threads__line" aria-hidden="true">@foreach ($incidents as $incident)<i data-loud="{{ $incident['severity'] }}" @if ($incident['is_open']) data-goes-on @endif style="--k-at: {{ $strip->at(moment: $incident['started_at']) }}%; --k-long: {{ $strip->length(from: $incident['started_at'], to: $incident['is_open'] ? null : ($incident['resolved_at'] ?? $incident['started_at'])) }}%"></i>@endforeach</span>
                                <span class="k-threads__long">{{ match (true) { $goesOn->isNotEmpty() => $only ? translate('it_still_goes_on') : strtr(translate('still_going_on_:count'), [':count' => $goesOn->count()]), $only === null => translate('all_of_them_are_over'), $only['resolve_seconds'] !== null => InWords::lasting(seconds: $only['resolve_seconds']), default => translate('not_measured_here') } }}</span>
                                @unless ($only)<x-k.icon name="chevron-down" :size="18" />@endunless
                            </{{ $only ? 'div' : 'summary' }}>
                            @unless ($only)
                                <ul class="k-threads__each">
                                    @foreach ($incidents as $incident)<li>@if ($going->contains('id', $incident['id']))<a href="#k-case-{{ $incident['id'] }}">{{ strtr(translate('incident_:number'), [':number' => $incident['id']]) }}</a>@else<b>{{ strtr(translate('incident_:number'), [':number' => $incident['id']]) }}</b>@endif<time>{{ dateForItsReaders(date: $incident['started_at'], format: 'j M, H:i') }}</time><span>{{ $incident['resolve_seconds'] !== null ? strtr(translate('over_after_:time'), [':time' => InWords::lasting(seconds: $incident['resolve_seconds'])]) : ($incident['is_open'] ? translate('it_still_goes_on') : translate('not_measured_here')) }}</span></li>@endforeach
                                </ul>
                            @endunless
                        </{{ $only ? 'div' : 'details' }}>
                    </li>
                @endforeach
            </ol>
            @if ($threads->count() > 14)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => $threads->count() - 14]) }}</button>@endif
        </div>
        @if ($history['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
    @else
        <x-mon.missing :state="$history['state']" :title="$filters['narrowed'] ? translate('nothing_here_is_like_what_you_asked_for') : translate('no_incident_began_in_this_time')" :note="$history['note'] ?? null" />
    @endif
</section>

<div class="k-mr-folds">
    @if ($resolution['state'] === 'ok')
        <x-mon.fold :title="translate('how_these_times_are_counted')">
            <ul class="k-calm">
                <li><b>{{ translate('until_it_was_noticed') }}</b><span>{{ translate('from_the_first_bad_reading_until_the_bell_rang') }}<x-mon.server-says :note="$resolution['mttd_caveat']" /></span></li>
                <li><b>{{ translate('until_it_was_over') }}</b><span>{{ translate('only_those_that_began_in_this_time_and_are_over_are_counted') }}<x-mon.server-says :note="$resolution['mttr_definition']" /></span></li>
                @if ($resolution['undetected'] > 0)<li><b class="k-num">{{ InWords::figure(value: $resolution['undetected']) }}</b><span>{{ translate('have_no_hour_at_which_they_were_noticed_and_are_left_out') }}</span></li>@endif
                @if ($resolution['out_of_order'] > 0)<li><b class="k-num">{{ InWords::figure(value: $resolution['out_of_order']) }}</b><span>{{ translate('have_hours_that_run_backwards_and_are_left_out') }}</span></li>@endif
                @if ($resolution['truncated'])<li><b>{{ translate('not_all_of_them') }}</b><span>{{ translate('only_the_newest_were_counted') }}</span></li>@endif
            </ul>
        </x-mon.fold>
    @endif
    <x-mon.fold :title="translate('what_the_diary_says_about_incidents')" :said="$events['state'] === 'ok' ? count($events['rows']) : null">
        @if ($events['state'] === 'ok' && !empty($events['rows']))
            <ol class="k-mr-lines">
                @foreach ($events['rows'] as $event)
                    <li data-loud="{{ $event['severity'] }}"><span class="k-mr-lines__what"><b><bdi>{{ EventsInWords::said(title: $event['title']) }}</bdi></b>@if ($event['description'] && !str_starts_with($event['description'], 'First signal'))<small dir="auto">{{ AlarmsInWords::about(description: $event['description']) }}</small>@endif</span><time>{{ dateForItsReaders(date: $event['occurred_at'], format: 'j M, H:i') }}</time></li>
                @endforeach
            </ol>
            @if ($events['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$events['state']" :note="$events['note'] ?? null" :remedy="$events['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('what_nobody_wrote_down_so_far')" :lead="translate('a_person_writes_these_down_an_empty_place_does_not_mean_there_was_nothing')">
        <x-mon.readings :metrics="$panel['unwritten']['fields']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('what_an_incident_is_here')">
        <p class="k-mr-lead">{{ strtr(translate('bells_that_ring_within_:time_of_each_other_are_one_incident_what_no_bell_notices_is_not_here_and_that_does_not_mean_it_did_not_happen'), [':time' => InWords::lasting(seconds: $panel['definition']['correlation_window_minutes'] * 60)]) }}</p>
        <p class="k-mr-lead">{{ translate('it_closes_by_itself_when_all_its_bells_are_quiet') }}</p>
    </x-mon.fold>
</div>
