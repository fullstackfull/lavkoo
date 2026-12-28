{{--
    The strip of time: every kind of event has a thread, all threads share one clock, so what happened at the same hour stands one under the
    other. Under the strip the same events as a diary, day by day, each a sentence. The threads name what they can carry: a thread on which
    nothing stands is a different thing from one nobody can write on.
--}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\EventLog;
    use App\Services\Monitoring\EventsInWords;
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\Support\StripOfTime;

    $window = $panel['window'];
    $filters = $panel['filters'];
    $axis = $panel['axis'];
    $counts = $panel['counts'];
    $legend = $panel['legend'];
    $deployments = $panel['deployments'];
    $incidents = $panel['incidents'];

    // What is chosen stands in the address: a strip of one kind is something people send each other while they look for what broke.
    $clearUrl = route('admin.monitoring.section', ['section' => 'timeline', 'range' => $range]);
    $linkTo = fn (array $asked): string => route('admin.monitoring.section', array_filter(['section' => 'timeline', 'range' => $range, 'type' => $filters['type'], 'severity' => $filters['severity'], ...$asked]));
    $strip = new StripOfTime(since: $window['since'], until: $window['until']);
    $entries = collect($axis['days'] ?? [])->pluck('entries')->flatten(1);
    $kinds = collect($legend['types'] ?? [])->pluck('type')->merge($entries->pluck('type'))->unique()->when($filters['type'], fn ($all) => $all->filter(fn (string $type) => $type === $filters['type']));
    $rank = array_flip([EventLog::CRITICAL, EventLog::WARNING, EventLog::SUCCESS, EventLog::INFO]);

    // What stands closer than a finger is one bead that says how many it holds.
    $beads = $entries->groupBy('type')->map(fn ($ofKind) => $ofKind->groupBy(fn (array $entry) => (int) round($strip->at(moment: $entry['at']) / 1.4))->map(fn ($close) => [
        'at' => round($close->avg(fn (array $entry) => $strip->at(moment: $entry['at'])), 2),
        'count' => $close->count(),
        'id' => $close->first()['id'],
        'loud' => $close->sortBy(fn (array $entry) => $rank[$entry['severity']] ?? 9)->first()['severity'],
        'said' => $close->take(4)->map(fn (array $entry) => EventsInWords::said(title: $entry['title']))->unique()->implode("\n"),
        'when' => dateForItsReaders(date: $close->last()['at'], format: 'j M, H:i'),
    ]));
    $toIncident = fn (int $id): string => route('admin.monitoring.section', ['section' => 'incidents', 'range' => $range]) . '#k-case-' . $id;
    $written = fn (?bool $isOnAxis): array => match ($isOnAxis) { true => ['text' => translate('yes')], false => ['text' => translate('it_is_missing_there'), 'tone' => 'warn'], null => ['text' => translate('not_measured_here')] };
@endphp
<x-k.area name="machine-watch" script />

<section class="k-lanes k-pane k-night k-stage" aria-labelledby="k-lanes-title" data-k-named>
    <header>
        <div>
            <h2 id="k-lanes-title">{{ strtr(translate('what_happened_:lately'), [':lately' => lcfirst(InWords::lately(range: $range))]) }}</h2>
            <p>
                @if ($counts['known']){{ strtr(translate('events_written_down_:count'), [':count' => InWords::figure(value: $counts['total'])]) }}@if (!empty($counts['truncated'])) {{ translate('or_more') }}@endif @else{{ translate('how_many_there_are_could_not_be_read') }}@endif
                @if ($filters['active'])<a href="{{ $clearUrl }}">{{ translate('show_everything') }}</a>@endif
            </p>
        </div>
        @if ($permissions->canEditSettings())<button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#k-note"><x-k.icon name="edit" :size="16" />{{ translate('write_onto_the_strip') }}</button>@endif
    </header>
    <div class="k-lanes__strip">
        <div class="k-lanes__hours" aria-hidden="true">@foreach ($strip->marks(count: 7) as $mark)<i style="--k-at: {{ $mark['at'] }}%"><span>{{ dateForItsReaders(date: $mark['moment'], format: $mark['format']) }}</span></i>@endforeach</div>
        <ol>
            @foreach ($kinds as $kind)
                <li @unless (isset($beads[$kind])) data-empty @endunless>
                    <a class="k-lanes__name" href="{{ $linkTo(['type' => $filters['type'] === $kind ? null : $kind]) }}" @if ($filters['type'] === $kind) aria-current="true" @endif><x-k.icon :name="EventsInWords::icon(kind: $kind)" :size="17" /><span>{{ EventsInWords::kind(kind: $kind) }}</span>@if ($counts['known'])<b class="k-num">{{ InWords::figure(value: $filters['severity'] ? $entries->where('type', $kind)->count() : ($counts['by_type'][$kind] ?? 0)) }}</b>@endif</a>
                    <div class="k-lanes__line">
                        @if ($kind === EventLog::INCIDENT)
                            @foreach ($incidents['rows'] ?? [] as $incident)<u aria-hidden="true" data-loud="{{ $incident['severity'] }}" @unless ($incident['resolved']) data-goes-on @endunless style="--k-at: {{ $strip->at(moment: $incident['started_at']) }}%; --k-long: {{ $strip->length(from: $incident['started_at'], to: $incident['resolved_at']) }}%"></u>@endforeach
                        @endif
                        @foreach ($beads[$kind] ?? [] as $bead)
                            <a href="#k-event-{{ $bead['id'] }}" data-loud="{{ $bead['loud'] }}" style="--k-at: {{ $bead['at'] }}%; --k-many: {{ min(4, round(log($bead['count'], 2), 1)) }}" data-k-tip="{{ $bead['when'] }}&#10;{{ $bead['said'] }}" aria-label="{{ $bead['when'] }}, {{ $bead['said'] }}">@if ($bead['count'] > 1)<span class="k-num">{{ $bead['count'] }}</span>@endif</a>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>

<nav class="k-diary-levels" aria-label="{{ translate('how_it_was') }}">
    <a href="{{ $linkTo(['severity' => null]) }}" @if ($filters['severity'] === null) aria-current="true" @endif>{{ translate('however_it_was') }}</a>
    @foreach ($filters['severities'] as $severity)<a href="{{ $linkTo(['severity' => $severity]) }}" data-loud="{{ $severity }}" @if ($filters['severity'] === $severity) aria-current="true" @endif><i aria-hidden="true"></i>{{ EventsInWords::loudness(severity: $severity) }}@if ($counts['known']) <span class="k-num">{{ InWords::figure(value: $counts['by_severity'][$severity] ?? 0) }}</span>@endif</a>@endforeach
</nav>

@if ($axis['state'] === 'ok' && !empty($axis['days']))
    @php $number = 0; @endphp
    <div class="k-days">
        @foreach ($axis['days'] as $day)
            <section @if ($number >= 30) data-k-later hidden @endif>
                <h2 class="k-title">{{ $day['date'] === '' ? translate('without_a_date') : ($day['is_today'] ? translate('Today') : dateForItsReaders(date: $day['date'], format: 'l j F')) }}<small class="k-num">{{ InWords::figure(value: $day['count']) }}</small></h2>
                <ol>
                    @foreach ($day['entries'] as $entry)
                        @php $said = EventsInWords::said(title: $entry['title']); $hasMore = $entry['description'] || $entry['context'] || ($entry['key'] && !str_contains($entry['title'], $entry['key'])); @endphp
                        <li id="k-event-{{ $entry['id'] }}" data-k-line data-loud="{{ $entry['severity'] }}" @if (++$number > 30) data-k-later hidden @endif>
                            <time class="k-num">{{ $entry['time'] ? mb_substr($entry['time'], 0, 5) : '' }}</time>
                            <i aria-hidden="true"><x-k.icon :name="EventsInWords::icon(kind: $entry['type'])" :size="16" /></i>
                            <div>
                                <b><bdi>{{ $said }}</bdi></b>
                                @if ($entry['related_table'] === 'monitoring_incidents' && $entry['related_id'])<a href="{{ $toIncident((int) $entry['related_id']) }}">{{ strtr(translate('incident_:number'), [':number' => $entry['related_id']]) }}</a>@endif
                                @if ($hasMore)
                                    <details class="k-mr-says">
                                        <summary>{{ translate('more_about_it') }}</summary>
                                        <div>
                                            @if ($entry['description'])<p dir="auto">{{ AlarmsInWords::about(description: $entry['description']) }}</p>@endif
                                            @if (!empty($entry['context']))
                                                <dl dir="ltr">@foreach ($entry['context'] as $pair)<dt>{{ $pair['key'] }}</dt><dd>{{ $pair['value'] === null ? '—' : (is_bool($pair['value']) ? ($pair['value'] ? 'yes' : 'no') : $pair['value']) }}</dd>@endforeach</dl>
                                                @if ($entry['context_truncated'])<p>{{ translate('more_was_kept_than_stands_here') }}</p>@endif
                                            @endif
                                            @if ($entry['key'] || $entry['related_table'])<small dir="ltr">{{ $entry['key'] }} @if ($entry['related_table']){{ $entry['related_table'] }} {{ $entry['related_id'] }}@endif</small>@endif
                                        </div>
                                    </details>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        @endforeach
        @if ($axis['entries'] > 30)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => $axis['entries'] - 30]) }}</button>@endif
        @if ($axis['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
    </div>
@else
    <x-mon.missing :state="$axis['state']" :title="$filters['active'] ? translate('nothing_here_is_like_what_you_asked_for') : translate('nothing_was_written_down_in_this_time')" :note="$axis['note'] ?? null" :remedy="$axis['remedy'] ?? null">
        @if ($axis['newest_ever'])<p>{{ strtr(translate('the_last_event_was_:time'), [':time' => dateForItsReaders(date: $axis['newest_ever'], format: 'j M Y, H:i')]) }}</p>@endif
    </x-mon.missing>
@endif
@include('admin-views.monitoring.actions._annotate', ['permissions' => $permissions])

<div class="k-mr-folds">
    <x-mon.fold :title="translate('versions_put_in_place_in_this_time')" :said="count($deployments['rows'] ?? [])">
        @if ($deployments['state'] === 'ok' && !empty($deployments['rows']))
            <x-mon.table :columns="[translate('the_version'), translate('at_what_time'), translate('where'), translate('by_whom'), translate('how_it_went'), translate('how_long_it_took'), translate('changes_of_the_database'), translate('is_it_on_the_strip')]"
                :rows="collect($deployments['rows'])->map(fn (array $row) => [
                    ['text' => $row['release'] ?? '—', 'small' => collect([$row['branch'], $row['notes']])->filter()->implode(' ')], dateForItsReaders(date: $row['deployed_at'], format: 'j M, H:i'), $row['environment'], $row['deployed_by'],
                    $row['status'] === 'success' ? translate('it_went_well') : ['text' => $row['status'] === 'failed' ? translate('it_failed') : $row['status'], 'tone' => 'warn'],
                    $row['duration_seconds'] === null ? null : InWords::lasting(seconds: $row['duration_seconds']), InWords::figure(value: $row['migrations_run']), $written($row['on_axis']),
                ])->all()" />
            @if (!$deployments['on_axis_known'])<p class="k-mr-lead">{{ translate('whether_they_stand_on_the_strip_could_not_be_read') }}</p>@elseif ($deployments['missing_from_axis'] > 0)<p class="k-mr-lead">{{ strtr(translate('missing_on_the_strip_:count'), [':count' => $deployments['missing_from_axis']]) }}</p>@endif
            @if ($deployments['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$deployments['state']" :title="translate('no_version_was_reported_in_this_time')" :note="$deployments['note'] ?? null" :remedy="$deployments['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('incidents_that_began_in_this_time')" :said="count($incidents['rows'] ?? [])">
        @if ($incidents['state'] === 'ok' && !empty($incidents['rows']))
            <x-mon.table :columns="[translate('the_incident'), translate('it_began'), translate('it_was_noticed'), translate('it_was_over'), translate('how_grave'), translate('is_it_on_the_strip')]"
                :rows="collect($incidents['rows'])->map(fn (array $row) => [
                    ['text' => AlarmsInWords::title(title: $row['title'] ?? '')[0], 'small' => strtr(translate('incident_:number'), [':number' => $row['id']])], dateForItsReaders(date: $row['started_at'], format: 'j M, H:i'), dateForItsReaders(date: $row['detected_at'], format: 'j M, H:i'),
                    $row['resolved'] ? dateForItsReaders(date: $row['resolved_at'], format: 'j M, H:i') : translate('it_still_goes_on'),
                    ['text' => EventsInWords::loudness(severity: $row['severity']), 'tone' => $row['severity'] === 'critical' ? 'bad' : null], $written($row['on_axis']),
                ])->all()" />
            @if ($incidents['on_axis_known'] && $incidents['missing_from_axis'] > 0)<p class="k-mr-lead">{{ strtr(translate('missing_on_the_strip_:count'), [':count' => $incidents['missing_from_axis']]) }}</p>@endif
            @if ($incidents['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$incidents['state']" :title="translate('no_incident_began_in_this_time')" :note="$incidents['note'] ?? null" :remedy="$incidents['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('who_writes_onto_each_thread')" :lead="strtr(translate('what_is_older_than_:time_is_taken_off_the_strip'), [':time' => InWords::counted(of: 'day', count: (int) $panel['retention_days'])])" :tone="empty($legend['foreign_types']) && empty($legend['unproducible']) ? null : 'warn'">
        <ul class="k-calm">
            @foreach ($legend['types'] as $type)
                <li>
                    <b>{{ EventsInWords::kind(kind: $type['type']) }}</b>
                    <span>
                        @if (!$type['produced']){{ translate('nothing_in_this_shop_writes_onto_it') }}
                        @elseif ($type['last_seen_at']){{ strtr(translate('last_written_:time'), [':time' => dateForItsReaders(date: $type['last_seen_at'], format: 'j M Y, H:i')]) }}
                        @elseif ($type['last_seen_known']){{ translate('nothing_was_ever_written_onto_it') }}
                        @else{{ translate('it_could_not_be_read') }}@endif
                        <x-mon.server-says :note="$type['note']" :remedy="$type['remedy']" :source="$type['producer']" />
                    </span>
                </li>
            @endforeach
            @foreach ($legend['foreign_types'] ?? [] as $type)<li><b dir="ltr">{{ $type }}</b><span>{{ translate('this_page_does_not_know_this_kind_and_shows_it_as_it_is') }}</span></li>@endforeach
        </ul>
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
