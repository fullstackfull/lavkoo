{{--
    Traces: where did one request spend its time? The kept requests are a board of flights as it hangs at an airport: when it left, where to, how long
    it was on the way, and whether it landed. The one somebody opens is drawn as its flight above the board.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    ['filters' => $filters, 'options' => $options, 'capture' => $capture, 'summary' => $summary, 'traces' => $list] = $panel;
    $selected = $panel['selected'] ?? null;
    $carried = array_filter(['section' => 'traces', 'range' => $range, 'captured' => $filters['captured'] === 'all' ? null : $filters['captured'], 'route' => $filters['route'], 'min_ms' => $filters['min_ms'] > 0 ? $filters['min_ms'] : null], fn ($value) => $value !== null && $value !== '');
    $linkTo = fn (array $extra = []): string => route('admin.monitoring.section', array_filter(array_merge($carried, $extra), fn ($value) => $value !== null));
    $clearUrl = route('admin.monitoring.section', ['section' => 'traces', 'range' => $range]);
    $why = ['all' => translate('all_of_them'), 'error' => translate('broke_off'), 'slow' => translate('was_slow'), 'sampled' => translate('by_chance')];
    $isOff = ($capture['collection_enabled'] ?? true) === false || ($capture['tracing_enabled'] ?? true) === false;
    $rows = $list['rows'] ?? [];
    $most = max(1, (int) collect($rows)->max('duration_ms'));
    $slowest = collect($rows)->sortByDesc('duration_ms')->first();
    $routes = $options['routes'] ?? [];
    if ($filters['route'] && !in_array($filters['route'], $routes, true)) {
        $routes[] = $filters['route'];
    }
    $kept = strtr(translate('kept_are_those_that_break_off_those_over_:time_and_:share_of_the_rest_for_:days'), [
        ':time' => InWords::took(milliseconds: $capture['always_trace_slower_than_ms'] ?? 0) ?? '?',
        ':share' => InWords::share(percent: $capture['sample_pct'] ?? 0),
        ':days' => InWords::counted(of: 'day', count: (int) $capture['retention_days']),
    ]);
@endphp

@if ($isOff)<x-mon.missing state="collector_offline" :title="translate('no_flight_is_being_written_down_right_now')" :remedy="$capture['remedy'] ?? null" />@endif

@if ($selected !== null && $selected['state'] === 'ok')
    @include('admin-views.monitoring.partials._flight', ['flight' => $selected, 'closeUrl' => $linkTo()])
@elseif ($selected !== null)
    <x-mon.missing id="mon-trace" :state="$selected['state'] === 'unavailable' ? 'failed' : 'no_data'" :title="translate('this_flight_is_not_kept_any_more')" :note="$selected['message'] ?? $selected['note'] ?? null" :remedy="$selected['remedy'] ?? null" />
@endif

<section class="k-flights k-pane k-night k-stage" aria-labelledby="k-flights-title">
    <header>
        <div>
            <h2 id="k-flights-title">
                @if (($summary['state'] ?? null) === 'unavailable'){{ translate('the_flights_could_not_be_read') }}
                @elseif (!($summary['traces'] ?? 0)){{ translate('no_flight_was_kept_in_this_time') }}
                @elseif ($summary['errors'] > 0){{ strtr(translate(':count_of_:all_kept_requests_broke_off'), [':count' => InWords::figure(value: $summary['errors']), ':all' => InWords::figure(value: $summary['traces'])]) }}
                @else{{ strtr(translate(':count_of_:all_kept_requests_were_slow'), [':count' => InWords::figure(value: $summary['slow']), ':all' => InWords::figure(value: $summary['traces'])]) }}@endif
            </h2>
            <p>{{ $kept }}</p>
        </div>
        @if (($summary['slowest_ms'] ?? null) !== null)<p class="k-flights__slowest"><b>{{ InWords::took(milliseconds: $summary['slowest_ms']) }}</b><span>{{ translate('the_slowest_of_them') }}</span>@if ($slowest && !$slowest['is_selected'] && $slowest['duration_ms'] === $summary['slowest_ms'])<a href="{{ $linkTo(['trace' => $slowest['trace_id']]) }}#mon-trace">{{ translate('see_its_flight') }}</a>@endif</p>@endif
    </header>

    <form method="get" class="k-diary-ask" role="search">
        <input type="hidden" name="range" value="{{ $range }}">
        @if ($filters['captured'] !== 'all')<input type="hidden" name="captured" value="{{ $filters['captured'] }}">@endif
        <select name="route" class="k-select" aria-label="{{ translate('address') }}"><option value="">{{ translate('to_every_address') }}</option>@foreach ($routes as $route)<option value="{{ $route }}" dir="ltr" @selected($filters['route'] === $route)>{{ $route }}</option>@endforeach</select>
        <input type="number" name="min_ms" class="k-input" min="0" step="50" value="{{ $filters['min_ms'] > 0 ? $filters['min_ms'] : '' }}" placeholder="{{ translate('longer_than_so_many_milliseconds') }}" aria-label="{{ translate('longer_than_so_many_milliseconds') }}">
        <label class="k-search"><x-k.icon name="search" :size="17" /><input type="search" name="trace" class="k-input" dir="ltr" value="{{ $filters['trace'] }}" placeholder="{{ translate('the_number_of_a_flight') }}" aria-label="{{ translate('the_number_of_a_flight') }}"></label>
        <button type="submit" class="k-btn k-btn--primary">{{ translate('search') }}</button>
        @if (count($carried) > 2 || $filters['trace'])<a class="k-btn k-btn--ghost" href="{{ $clearUrl }}">{{ translate('show_everything') }}</a>@endif
    </form>
    <nav class="k-diary-levels" aria-label="{{ translate('why_it_was_kept') }}">
        @foreach ($why as $reason => $said)<a href="{{ $linkTo(['captured' => $reason === 'all' ? null : $reason]) }}" @if ($filters['captured'] === $reason) aria-current="true" @endif>{{ $said }}@isset ($options['captured'][$reason]) <span class="k-num">{{ InWords::figure(value: $options['captured'][$reason]) }}</span>@endisset</a>@endforeach
    </nav>

    @if ($rows)
        <table class="k-flights__board">
            <thead><tr><th>{{ translate('left_at') }}</th><th>{{ translate('where_to') }}</th><th>{{ translate('time_on_the_way') }}</th><th>{{ translate('of_it_the_database') }}</th><th>{{ translate('arrived') }}</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                @php $tone = ($row['status'] ?? 0) >= 500 ? 'bad' : ($row['captured_because'] === 'slow' ? 'warn' : 'well'); @endphp
                <tr data-tone="{{ $tone }}" @if ($row['is_selected']) aria-current="true" @endif>
                    <td><time data-k-tip="{{ InWords::ago(seconds: (int) ($row['started_at']['age_seconds'] ?? 0)) }}">{{ $row['started_at'] ? dateForItsReaders(date: $row['started_at']['at'], format: 'H:i') : '?' }}</time></td>
                    <th scope="row"><a href="{{ $linkTo(['trace' => $row['trace_id']]) }}#mon-trace"><bdi dir="ltr">{{ $row['route'] ?? translate('outside_of_any_page') }}</bdi></a><small>{{ $row['method'] }} {{ ReadingNames::sender(name: $row['platform']) }}{{ $row['app_version'] ? ' ' . $row['app_version'] : '' }}</small></th>
                    <td class="k-flights__time"><i style="--k-share: {{ round(($row['duration_ms'] ?? 0) / $most * 100, 1) }}%" aria-hidden="true"></i><b>{{ InWords::took(milliseconds: $row['duration_ms']) ?? '?' }}</b></td>
                    <td data-name="{{ translate('of_it_the_database') }}">{{ InWords::took(milliseconds: $row['db_ms']) ?? '?' }}@if ($row['db_queries']) <small>{{ strtr(translate('questions_asked_:count'), [':count' => InWords::figure(value: $row['db_queries'])]) }}</small>@endif</td>
                    <td class="k-flights__state">{{ match (true) { $tone === 'bad' => translate('broke_off'), ($row['status'] ?? 0) >= 400 => translate('turned_away'), $tone === 'warn' => translate('arrived_late'), $row['status'] === null => translate('not_known'), default => translate('arrived_well') } }} <small class="k-num">{{ $row['status'] }}</small></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if ($list['capped'])<p>{{ strtr(translate('only_the_newest_:count_hang_here'), [':count' => InWords::figure(value: $list['limit'])]) }}</p>@endif
    @elseif ($list['state'] === 'unavailable')
        <x-mon.missing state="failed" :title="translate('the_flights_could_not_be_read')" :note="$list['message'] ?? null" :remedy="$list['remedy'] ?? null" />
    @else
        <x-mon.missing :title="match ($list['reason'] ?? 'quiet_window') {
            'filtered_out' => translate('no_flight_is_like_this'),
            'never_recorded' => translate('no_flight_was_ever_kept'),
            'beyond_retention' => translate('flights_this_old_are_not_kept'),
            'unreadable' => translate('the_flights_could_not_be_read'),
            'collection_off', 'tracing_off' => translate('no_flight_is_being_written_down_right_now'),
            default => translate('nothing_broke_off_and_nothing_was_slow'),
        }" :remedy="in_array($list['reason'] ?? null, ['never_recorded', 'collection_off', 'tracing_off'], true) ? ($capture['remedy'] ?? null) : null" />
    @endif
    @if (!empty($options['truncated']))<p>{{ translate('this_time_holds_more_choices_than_the_lists_show') }}</p>@endif
</section>
