{{--
    Was the shop there: the last year as a wall, one stone for each day, week beside week. A whole stone is a day on which every look found the
    shop well, a cracked one a day that shook, a gap a day nobody looked, never a good one. The figures of the chosen time stand above the wall.
--}}
@php
    use App\Services\Monitoring\AlarmsInWords;
    use App\Services\Monitoring\EventsInWords;
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $basis = $panel['basis'];
    $availability = $panel['availability'];
    $excluded = $panel['excluded'];
    $objective = $panel['objective'];
    $incidents = $panel['incidents'];
    $routes = $panel['routes'];
    $dependencies = $panel['dependencies'];
    $wall = $panel['wall'];
    $total = $availability['totals'];
    $at = fn (?string $stamp, string $format = 'j M, H:i'): string => $stamp === null ? '—' : dateForItsReaders(date: $stamp, format: $format);
    $nameOf = fn (string $check, bool $journey = false): string => $journey ? strtr(translate('the_visitor_at_:stop'), [':stop' => str_replace('synthetic:', '', $check)]) : EventsInWords::place(service: $check);
    // Never rounded up: a part that was away for ten minutes was not there the whole time.
    $there = fn (int|float|null $percent): ?string => InWords::share(percent: $percent === null ? null : floor($percent * 10) / 10);
    $shook = collect($wall['days'])->filter(fn (array $day) => $day['incidents'] > 0 || in_array($day['stone'], ['cracked', 'broken'], true))->reverse();
@endphp
<x-k.area name="machine-watch" />

<section class="k-year k-pane k-night k-stage" aria-labelledby="k-year-title">
    <header>
        <div>
            <h2 id="k-year-title">{{ $total['availability_pct'] === null ? translate('how_long_the_shop_was_there_is_not_measured_yet') : translate('the_shop_was_there') }}</h2>
            @if ($total['availability_pct'] !== null)<p class="k-year__share"><b class="k-num">{{ $there($total['availability_pct']) }}</b><span>{{ InWords::lately(range: $range) }}</span></p>@endif
        </div>
        @if ($incidents['state'] === 'ok' && $incidents['started'] > 0)
            <dl>
                <div><dt>{{ translate('incidents_that_began') }}</dt><dd class="k-num">{{ InWords::figure(value: $incidents['started']) }}</dd></div>
                @if ($incidents['mttd_seconds'] !== null)<div><dt>{{ translate('until_one_was_noticed') }}</dt><dd>{{ InWords::lasting(seconds: $incidents['mttd_seconds']) }}</dd></div>@endif
                @if ($incidents['mttr_seconds'] !== null)<div><dt>{{ translate('until_one_was_over') }}</dt><dd>{{ InWords::lasting(seconds: $incidents['mttr_seconds']) }}</dd></div>@endif
            </dl>
        @elseif ($incidents['state'] !== 'failed')
            <p class="k-year__calm">{{ strtr(translate('no_incident_began_:lately'), [':lately' => lcfirst(InWords::lately(range: $range))]) }}</p>
        @endif
    </header>
    @if ($wall['state'] === 'failed')
        <x-mon.missing state="failed" :title="translate('the_wall_could_not_be_read')" :note="$wall['note']" />
    @else
        <div class="k-wall" role="img" aria-label="{{ strtr(translate('days_looked_at_:count_days_without_a_crack_:whole'), [':count' => $wall['looked_at'], ':whole' => $wall['whole']]) }}">
            @foreach ($wall['days'] as $day)<i data-stone="{{ $day['stone'] }}" @if ($day['incidents'] > 0) data-shook @endif title="{{ $at($day['date'], 'j M Y') }}{{ $day['share'] === null ? '' : translate('list_comma') . $there($day['share']) }}{{ $day['incidents'] > 0 ? translate('list_comma') . strtr(translate('incidents_:count'), [':count' => $day['incidents']]) : '' }}"></i>@endforeach
        </div>
        <p class="k-year__ends"><span class="is-wide">{{ $at($wall['days'][0]['date'] ?? null, 'j M Y') }}</span><span class="is-narrow">{{ $at($wall['days'][182]['date'] ?? null, 'j M Y') }}</span><span>{{ translate('today') }}</span></p>
        <ul class="k-year__reads"><li><i data-stone="whole"></i>{{ translate('a_day_without_a_crack') }}</li><li><i data-stone="cracked"></i>{{ translate('a_day_that_shook') }}</li><li><i data-stone="none" data-shook></i>{{ translate('an_incident_began') }}</li><li><i data-stone="none"></i>{{ translate('nobody_looked') }}</li></ul>
    @endif
</section>

<ul class="k-warns">
    @if ($availability['state'] !== 'ok')
        <li data-loud="{{ $availability['state'] === 'failed' ? 'warning' : 'info' }}"><b>{{ translate($availability['state'] === 'failed' ? 'the_looks_could_not_be_read' : 'nobody_looked_whether_the_shop_was_there_in_this_time') }}</b><x-mon.server-says :note="$availability['note']" :remedy="$availability['remedy'] ?? null" /></li>
    @elseif (!empty($availability['discrepancy']))
        <li data-loud="warning"><b>{{ translate('two_books_of_the_looks_do_not_agree') }}</b><span>{{ strtr(translate('one_holds_:first_the_other_:second'), [':first' => InWords::figure(value: $availability['discrepancy']['series_probes']), ':second' => InWords::figure(value: $availability['discrepancy']['recorded_results'])]) }}</span><x-mon.server-says :note="$availability['discrepancy']['note']" :remedy="$availability['discrepancy']['remedy']" /></li>
    @endif
    @if (!$basis['monitoring_enabled'])<li data-loud="warning"><b>{{ translate('the_monitoring_is_switched_off') }}</b></li>@endif
</ul>

@if ($availability['state'] === 'ok' && !empty($availability['rows']))
    <section aria-labelledby="k-parts-title">
        <h2 class="k-title" id="k-parts-title">{{ translate('part_by_part') }}</h2>
        <ul class="k-parts">
            @foreach ($availability['rows'] as $row)
                <li data-level="{{ $row['level'] }}" style="--k-filled: {{ $row['availability_pct'] ?? 0 }}%">
                    <span class="k-case__what"><b><bdi>{{ $nameOf($row['check'], $row['is_journey']) }}</bdi></b><small>{{ $row['target_pct'] === null ? translate('no_aim_is_set') : strtr(translate('the_aim_is_:share'), [':share' => InWords::share(percent: $row['target_pct'])]) }}</small></span>
                    <span class="k-parts__bar" aria-hidden="true"><i></i></span>
                    <b class="k-num">{{ $row['availability_pct'] === null ? '—' : $there($row['availability_pct']) }}</b>
                    <small>{{ $row['down'] > 0 ? strtr(translate('about_:time_not_there'), [':time' => InWords::lasting(seconds: $row['down_minutes_at_probe_interval'] * 60)]) : translate('always_there') }}</small>
                </li>
            @endforeach
        </ul>
        @if ($availability['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
    </section>
@endif

<div class="k-mr-folds">
    <x-mon.fold :title="translate('the_days_that_shook')" :said="$shook->count()">
        @if ($shook->isEmpty())
            <x-mon.missing state="no_data" :title="translate('no_day_of_the_last_year_shook')" />
        @else
            <x-mon.table :columns="[translate('the_day_itself'), translate('it_was_there'), translate('looks'), translate('incidents_that_began')]" :rows="$shook->take(60)->map(fn (array $day) => [$at($day['date'], 'j M Y'), $day['share'] === null ? translate('not_measured_here') : $there($day['share']), InWords::figure(value: $day['looks']), InWords::figure(value: $day['incidents'])])->values()->all()" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('what_may_still_go_wrong_before_the_aim_is_missed')" :said="$objective['state'] === 'ok' ? count($objective['rows']) : null">
        @if ($objective['state'] === 'ok' && !empty($objective['rows']))
            <x-mon.table :columns="[translate('part_of_the_shop'), translate('the_aim'), translate('it_was_there'), translate('may_be_away'), translate('was_away'), translate('used_of_it')]" :rows="collect($objective['rows'])->map(fn (array $row) => [
                $nameOf($row['check'], $row['is_journey']),
                InWords::share(percent: $row['target_pct']),
                ['text' => $there($row['availability_pct']), 'tone' => $row['met'] ? null : 'bad'],
                ['text' => InWords::lasting(seconds: $row['budget_minutes_at_probe_interval'] * 60), 'small' => $row['budget_below_one_probe'] ? translate('less_than_one_look_long') : null],
                InWords::lasting(seconds: $row['burned_minutes_at_probe_interval'] * 60),
                $row['burn_pct'] === null ? '—' : ['text' => InWords::share(percent: $row['burn_pct']), 'share' => $row['burn_pct']],
            ])->all()" />
            @if (!empty($objective['unmatched']))<p class="k-mr-lead">{{ strtr(translate('an_aim_is_set_for_parts_nobody_looked_at_:names'), [':names' => implode(translate('list_comma'), $objective['unmatched'])]) }}</p>@endif
        @else
            <x-mon.missing :state="$objective['state']" :title="$objective['state'] === 'not_configured' ? translate('no_aim_was_set') : translate('there_is_nothing_to_hold_against_the_aim')" :note="$objective['note']" :remedy="$objective['remedy'] ?? null" />
        @endif
        @if (!empty($objective['invalid']))<p class="k-mr-lead">{{ strtr(translate('aims_that_are_no_share_between_0_and_100_:names'), [':names' => implode(translate('list_comma'), array_map('strval', $objective['invalid']))]) }}</p>@endif
    </x-mon.fold>
    <x-mon.fold :title="translate('incident_by_incident')" :said="$incidents['state'] === 'ok' ? $incidents['started'] : null">
        @if ($incidents['state'] === 'ok' && !empty($incidents['rows']))
            <x-mon.table :columns="[translate('what_happened'), translate('it_began'), translate('until_it_was_noticed'), translate('until_it_was_over')]" :rows="collect($incidents['rows'])->map(fn (array $row) => [
                ['text' => AlarmsInWords::title(title: $row['title'])[0], 'small' => $row['reference']],
                $at($row['started_at']),
                $row['detect_seconds'] === null ? '—' : InWords::lasting(seconds: $row['detect_seconds']),
                $row['resolve_seconds'] === null ? ['text' => translate($row['resolved'] ? 'not_measured_here' : 'it_is_still_open'), 'tone' => $row['resolved'] ? null : 'warn'] : InWords::lasting(seconds: $row['resolve_seconds']),
            ])->all()" />
            <p class="k-mr-lead">{{ strtr(translate('over_:over_still_open_:open'), [':over' => InWords::figure(value: $incidents['resolved']), ':open' => InWords::figure(value: $incidents['still_open'])]) }}@if ($incidents['longest_seconds'] !== null){{ translate('list_comma') }}{{ strtr(translate('the_longest_took_:time'), [':time' => InWords::lasting(seconds: $incidents['longest_seconds'])]) }}@endif</p>
            @if ($incidents['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
            @if ($incidents['undetected'] > 0 || $incidents['out_of_order'] > 0)<p class="k-mr-lead">{{ strtr(translate('left_out_of_the_average_because_an_hour_is_missing_or_wrong_:count'), [':count' => $incidents['undetected'] + $incidents['out_of_order']]) }}</p>@endif
            <x-mon.server-says :note="implode(' ', array_filter([$incidents['mttd_caveat'] ?? null, $incidents['mttr_definition'] ?? null, $incidents['opened_by'] ?? null]))" />
        @else
            <x-mon.missing :state="$incidents['state']" :title="translate('no_incident_began_in_this_time')" :note="$incidents['note'] ?? null" :remedy="$incidents['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('addresses_that_answered')" :said="$routes['state'] === 'ok' ? $there($routes['totals']['success_rate']) : null">
        @if ($routes['state'] === 'ok' && !empty($routes['rows']))
            <x-mon.table :columns="[translate('address'), translate('was_asked_for'), translate('answered'), translate('that_failed'), translate('was_turned_away')]" :rows="collect($routes['rows'])->map(fn (array $row) => [
                ['text' => ReadingNames::address(route: $row['route']), 'small' => ReadingNames::channel(channel: $row['channel'])], InWords::figure(value: $row['hits']),
                ['text' => $there($row['success_rate']), 'share' => $row['success_rate']], ['text' => InWords::figure(value: $row['errors']), 'tone' => $row['errors'] > 0 ? 'bad' : null], InWords::figure(value: $row['client_errors']),
            ])->all()" />
            @if ($routes['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
            <x-mon.server-says :note="$routes['definition']" :source="$routes['source']" />
        @else
            <x-mon.missing :state="$routes['state']" :title="translate('nobody_asked_for_a_page_in_this_time')" :note="$routes['note'] ?? null" :remedy="$routes['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('services_outside_that_answered')" :said="$dependencies['state'] === 'ok' && $dependencies['totals']['success_rate'] !== null ? $there($dependencies['totals']['success_rate']) : null">
        @if ($dependencies['state'] === 'ok' && !empty($dependencies['rows']))
            <x-mon.table :columns="[translate('service'), translate('was_asked'), translate('answered'), translate('that_failed'), translate('usually_takes'), translate('last_failed')]" :rows="collect($dependencies['rows'])->map(fn (array $row) => [
                $row['service'], InWords::figure(value: $row['calls']), $there($row['success_rate']) ?? '—',
                ['text' => InWords::figure(value: $row['failures']), 'tone' => $row['failures'] > 0 ? 'bad' : null], InWords::took(milliseconds: $row['avg_ms']) ?? '—', $at($row['last_failure_at']),
            ])->all()" />
            @if ($dependencies['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$dependencies['state']" :title="translate('no_service_outside_was_asked')" :note="$dependencies['note'] ?? null" :remedy="$dependencies['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('how_it_is_counted')">
        <p class="k-mr-lead">{{ strtr(translate('somebody_looks_every_:time_what_happens_in_between_is_not_seen'), [':time' => InWords::lasting(seconds: $basis['probe_interval_minutes'] * 60)]) }}@if ($basis['journey_in_denominator'] === true) {{ translate('the_stops_of_the_visitor_are_counted_too') }}@endif</p>
        @if ($basis['beyond_raw_history'])<p class="k-mr-lead">{{ translate('for_a_time_this_long_only_the_daily_books_are_left') }}</p>@endif
        @if ($excluded['state'] === 'ok' && !empty($excluded['rows']))
            <h3 class="k-mr-small">{{ translate('looks_that_do_not_count_because_there_was_nothing_to_see') }}</h3>
            <x-mon.table :columns="[translate('part_of_the_shop'), translate('why'), translate('looks'), translate('the_last_time')]" :rows="collect($excluded['rows'])->map(fn (array $row) => [['text' => $nameOf($row['check']), 'small' => $row['detail'] ?? null], in_array($row['status'], $excluded['statuses'], true) ? translate($row['status']) : $row['status'], InWords::figure(value: $row['runs']), $at($row['last_checked_at'] ?? null)])->all()" />
        @endif
        <x-mon.readings :metrics="$panel['headline'] ?? []" />
        <x-mon.server-says :note="$excluded['note'] ?? null" :remedy="$excluded['remedy'] ?? null" :source="$basis['rule_source']" />
        @if (!empty($availability['resolutions_present']))<x-mon.server-says :source="sideBySide(collect($availability['resolutions_present'])->map(fn ($probes, $resolution) => $resolution . ' ' . $probes)->all())" />@endif
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
