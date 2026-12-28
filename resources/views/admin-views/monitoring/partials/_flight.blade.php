{{--
    One request drawn as a flight: the arc is the time it took, coloured by what it was busy with, and the longest pieces of its work are the stops
    on the way. Expects: $flight (the opened trace of the panel), $range, $closeUrl.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;
    use App\Services\Monitoring\Support\FlightPath;

    ['trace' => $trace, 'split' => $split, 'spans' => $spans] = $flight;
    $workOf = fn (string $kind): string => match ($kind) {
        'db' => translate('at_the_database'), 'cache' => translate('at_the_cache'), 'http' => translate('with_outside_services'), 'queue' => translate('at_the_line_of_work'), 'view' => translate('drawing_the_page'),
        'middleware' => translate('at_the_gate'), 'controller', 'app' => translate('thinking'), 'auth' => translate('looking_who_it_is'), default => $kind,
    };
    $metaOf = fn (string $key): string => match ($key) {
        'jobs_dispatched' => translate('work_put_into_the_line'), 'external_calls' => translate('calls_to_outside_services'), 'cache_hits' => translate('found_in_the_cache'), 'cache_misses' => translate('not_found_in_the_cache'), default => $key,
    };
    $total = (int) ($spans['scale']['total_ms'] ?? $trace['duration_ms'] ?? 0);
    $rows = collect($spans['rows'] ?? []);
    $isDivided = in_array($split['state'], ['ok', 'partial'], true);
    // The longest pieces of work are the stops; one that holds another stop at the same moment is not drawn twice.
    $stops = $rows->sortByDesc('duration_ms')->reject(fn (array $row) => $row['duration_ms'] < 1)->unique(fn (array $row) => (int) round($row['left_pct'] / 7))->take(5)->sortBy('start_offset_ms')->values();
    $isBroken = ($trace['status'] ?? 0) >= 500;
@endphp
<section class="k-flight k-pane k-night k-stage" id="mon-trace" aria-labelledby="k-flight-title" @if ($isBroken) data-tone="bad" @endif>
    <a class="k-btn k-btn--ghost k-btn--icon" href="{{ $closeUrl }}" aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="18" /></a>
    <header>
        <h2 id="k-flight-title"><bdi dir="ltr">{{ $trace['method'] }} {{ $trace['route'] ?? '?' }}</bdi></h2>
        <p><span>{{ InWords::ago(seconds: (int) ($trace['started_at']['age_seconds'] ?? 0)) }}</span><span>{{ ReadingNames::sender(name: $trace['user_type']) }}</span><span>{{ ReadingNames::sender(name: $trace['platform']) }}</span></p>
    </header>
    <div class="k-flight__sky" dir="ltr" aria-hidden="true">
        <svg viewBox="0 0 100 100" preserveAspectRatio="none">
            <polyline class="k-flight__shadow" points="{{ FlightPath::between(from: 0, to: 100) }}" />
            @php $from = 0.0; @endphp
            @foreach ($isDivided ? $split['segments'] : [] as $segment)
                @continue(!$segment['share_pct'])
                <polyline data-kind="{{ $segment['kind'] }}" points="{{ FlightPath::between(from: $from, to: $from + $segment['share_pct']) }}" />
                @php $from += $segment['share_pct']; @endphp
            @endforeach
        </svg>
        @php $lastOnTheLine = null; @endphp
        @foreach ($stops as $number => $stop)
            @php
                [$x, $y] = FlightPath::at(percent: $stop['left_pct']);
                $isCrowded = $lastOnTheLine !== null && $x - $lastOnTheLine < 9;
                $lastOnTheLine = $isCrowded ? $lastOnTheLine : $x;
            @endphp
            <span class="k-flight__stop {{ $stop['failed'] ? 'is-failed' : '' }} {{ $isCrowded ? 'is-crowded' : '' }}" style="--k-x: {{ $x }}%; --k-y: {{ $y }}%" data-k-tip="{{ $workOf($stop['kind']) }}  {{ InWords::took(milliseconds: $stop['duration_ms']) }}"><b class="k-num">{{ $number + 1 }}</b></span>
        @endforeach
        <span class="k-flight__end is-start"><i></i></span><span class="k-flight__end"><i></i></span>
    </div>
    <div class="k-flight__ends" dir="ltr">
        <span dir="auto"><small>{{ translate('the_request_came') }}</small>{{ $trace['started_at'] ? dateForItsReaders(date: $trace['started_at']['at'], format: 'H:i:s') : '' }}</span>
        <b dir="auto">{{ InWords::took(milliseconds: $trace['duration_ms']) ?? translate('not_known') }}</b>
        <span dir="auto"><small>{{ $isBroken ? translate('it_broke_off') : translate('it_was_answered') }}</small><bdi class="k-num">{{ $trace['status'] ?? '?' }}</bdi></span>
    </div>
    <ul class="k-flight__busy">
        @foreach ($split['segments'] as $segment)
            <li data-kind="{{ $segment['kind'] }}"><i aria-hidden="true"></i><span>{{ $workOf($segment['kind']) }}</span><b>{{ $segment['state'] === 'ok' ? InWords::took(milliseconds: $segment['ms']) : translate('not_measured_here') }}</b>@if ($segment['kind'] === 'db' && $trace['db_queries'])<small>{{ strtr(translate('questions_asked_:count'), [':count' => InWords::figure(value: $trace['db_queries'])]) }}</small>@elseif ($segment['share_pct'] !== null)<small>{{ InWords::share(percent: $segment['share_pct']) }}</small>@endif</li>
        @endforeach
    </ul>
    @unless ($isDivided)<x-mon.server-says :note="$split['note'] ?? null" />@endunless
</section>

@if ($stops->isNotEmpty())
    <section aria-labelledby="k-stops-title">
        <h2 class="k-title" id="k-stops-title">{{ translate('where_it_stopped_longest') }}</h2>
        <ol class="k-stops">
            @foreach ($stops as $stop)
                <li @if ($stop['failed']) data-tone="bad" @endif><div><b>{{ $workOf($stop['kind']) }}</b><code dir="ltr">{{ \Illuminate\Support\Str::limit($stop['name'], 170) }}</code></div><span>{{ InWords::took(milliseconds: $stop['duration_ms']) }}<small>{{ strtr(translate('after_:time'), [':time' => InWords::took(milliseconds: $stop['start_offset_ms']) ?? '0']) }}</small></span></li>
            @endforeach
        </ol>
    </section>
@endif

<div class="k-mr-folds">
    <x-mon.fold :title="translate('the_whole_way_step_by_step')" :said="$rows->isNotEmpty() ? $rows->count() . (!empty($spans['truncated']) ? '+' : '') : null">
        @if ($spans['state'] === 'ok')
            <ol class="k-by-step" dir="ltr">
                @foreach ($rows as $row)
                    <li data-kind="{{ $row['kind'] }}" class="{{ $row['failed'] ? 'is-failed' : '' }}">
                        <span class="k-by-step__name" style="--k-deep: {{ min($row['depth'], 8) }}"><b dir="auto">{{ $workOf($row['kind']) }}</b> <code>{{ \Illuminate\Support\Str::limit($row['name'], 220) }}</code>@foreach ($row['attributes'] as $attribute) <code>{{ $attribute['key'] }}: {{ $attribute['value'] }}</code>@endforeach</span>
                        <span class="k-by-step__track"><i style="--k-from: {{ $row['left_pct'] }}%; --k-share: {{ $row['width_pct'] }}%"></i></span>
                        <span dir="auto">{{ InWords::took(milliseconds: $row['duration_ms']) ?? '0' }}</span>
                    </li>
                @endforeach
            </ol>
            <x-mon.table :columns="[translate('busy_with'), translate('steps'), translate('all_together'), translate('longest'), translate('that_failed')]" :rows="array_map(fn (array $kind) => [$workOf($kind['kind']), InWords::figure(value: $kind['spans']), InWords::took(milliseconds: $kind['total_ms']), InWords::took(milliseconds: $kind['max_ms']), ['text' => InWords::figure(value: $kind['failed']), 'tone' => $kind['failed'] ? 'bad' : null]], $spans['by_kind'])" />
            <p class="k-mr-lead">{{ translate('a_step_may_hold_others_so_the_sums_can_be_more_than_the_whole') }}</p>
        @else
            <x-mon.missing :state="$spans['state'] === 'unavailable' ? 'failed' : 'no_data'" :title="translate('no_step_was_kept_of_this_one')" :note="$spans['message'] ?? $spans['note'] ?? null" :remedy="$spans['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('its_papers')">
        <dl class="k-fault__where">
            <div><dt>{{ translate('why_it_was_kept') }}</dt><dd>{{ match ($trace['captured_because']) { 'error' => translate('because_it_broke_off'), 'slow' => translate('because_it_was_slow'), 'sampled' => translate('by_chance'), default => $trace['captured_because'] } }}</dd></div>
            <div><dt>{{ translate('part_of_the_shop') }}</dt><dd>{{ ReadingNames::channel(channel: $trace['channel']) }}</dd></div>
            <div><dt>{{ translate('most_memory_it_took') }}</dt><dd>{{ $trace['memory_peak_kb'] === null ? translate('not_measured_here') : InWords::weighs(bytes: $trace['memory_peak_kb'] * 1024) }}</dd></div>
            @if ($trace['release'])<div><dt>{{ translate('release') }}</dt><dd><bdi>{{ $trace['release'] }}</bdi></dd></div>@endif
            @if ($trace['app_version'])<div><dt>{{ translate('release_of_the_app') }}</dt><dd><bdi>{{ $trace['app_version'] }}</bdi></dd></div>@endif
            @foreach ($flight['meta'] ?? [] as $entry)<div><dt>{{ $metaOf($entry['key']) }}</dt><dd class="k-num">{{ $entry['value'] }}</dd></div>@endforeach
            <div><dt>{{ translate('its_number') }}</dt><dd><bdi dir="ltr">{{ $trace['trace_id'] }}</bdi></dd></div>
            @if ($trace['correlation_id'])<div><dt>{{ translate('its_lines_in_the_diary') }}</dt><dd><a href="{{ route('admin.monitoring.section', ['section' => 'logs', 'q' => $trace['correlation_id']]) }}" dir="ltr">{{ $trace['correlation_id'] }}</a></dd></div>@endif
        </dl>
        @if ($trace['route'])<a class="k-btn k-btn--secondary" href="{{ route('admin.developer.lookup', array_filter(['path' => $trace['route'], 'method' => $trace['method']])) }}">{{ translate('this_address_in_the_manual') }}</a>@endif
    </x-mon.fold>
</div>
