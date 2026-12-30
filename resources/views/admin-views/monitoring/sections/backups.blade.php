{{--
    The copies: a shelf on which the last ones stand as volumes. How high one stands is its size, a dashed one never had its size reported,
    a seal means somebody tried it back, and a red one failed. Above the shelf stands the one question a shop owner has: how old is the
    newest good copy, and did anybody ever see one come back.
--}}
@php
    use App\Services\Monitoring\InWords;

    $plan = $panel['plan'];
    $recorder = $panel['recorder'];
    $freshness = $panel['freshness'];
    $check = $panel['check'];
    $history = $panel['history'];
    $trend = $panel['size_trend'];
    $restore = $panel['restore'];
    $thresholds = $panel['thresholds'];
    $copies = collect($history['state'] === 'ok' ? $history['rows'] : []);
    $largest = max(1, (int) $copies->max('size_bytes'));
    $newest = $freshness['newest'] ?? null;
    $at = fn (?string $stamp, string $format = 'j M, H:i'): string => $stamp === null ? '—' : dateForItsReaders(date: $stamp, format: $format);
    $kindOf = fn (array $copy): string => match ($copy['kind']) { 'database' => translate('the_database'), 'files' => translate('the_files'), default => $copy['kind'] };
    $statusOf = fn (array $copy): string => match ($copy['status']) { 'success' => translate('it_went_well'), 'failed' => translate('it_failed'), default => translate('nobody_knows_how_it_went') };
    $triedOf = fn (string $verdict): string => match ($verdict) { 'passed' => translate('tried_and_it_came_back'), 'failed' => translate('tried_and_it_did_not_come_back'), 'recorded_without_a_result' => translate('tried_without_saying_what_came_of_it'), 'never_restore_tested' => translate('never_tried_back'), default => translate('not_measured_here') };
    $looks = fn (array $copy): string => $copy['status'] === 'failed' ? 'failed' : ($copy['status_known'] ? 'good' : 'unknown');
    $headline = match (true) {
        $freshness['state'] === 'failed' => translate('the_shelf_could_not_be_read'),
        $freshness['verdict'] === 'never_recorded' => translate('no_copy_stands_on_the_shelf'),
        $freshness['age_minutes'] === null => translate('no_good_copy_stands_on_the_shelf'),
        default => ucfirst(InWords::ago(seconds: $freshness['age_minutes'] * 60)),
    };
@endphp
<x-k.area name="machine-watch" script />

<section class="k-shelf k-pane k-night k-stage" aria-labelledby="k-shelf-title" data-k-named>
    <header>
        <div>
            <p>{{ translate('the_newest_good_copy') }}</p>
            <h2 id="k-shelf-title">{{ $headline }}</h2>
            <p class="k-shelf__tried" data-tried="{{ $restore['verdict'] }}"><x-k.icon :name="$restore['verdict'] === 'passed' ? 'check' : 'alert'" :size="16" />{{ $triedOf($restore['verdict']) }}@if (!empty($restore['tested_at'])){{ translate('list_comma') }}{{ lcfirst(InWords::ago(seconds: $restore['age_minutes'] * 60)) }}@endif</p>
        </div>
        @if ($permissions->canEditSettings())
            <div class="k-shelf__do">
                <button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#k-plan">{{ translate($plan['on'] ? 'change_the_plan' : 'let_the_shop_take_copies') }}</button>
                <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#k-copy">{{ translate('report_a_copy') }}</button>
                <button type="button" class="k-btn k-btn--ghost" data-bs-toggle="modal" data-bs-target="#k-tried">{{ translate('report_a_trial') }}</button>
            </div>
        @endif
    </header>
    <ol class="k-shelf__copies">
        @foreach ($copies->take(16) as $copy)
            <li data-looks="{{ $looks($copy) }}" @if ($copy['size_bytes'] === null) data-unsized @endif style="--k-tall: {{ $copy['size_bytes'] === null ? 62 : max(24, (int) round($copy['size_bytes'] / $largest * 100)) }}%">
                <a href="#k-copy-{{ $loop->index }}" title="{{ $kindOf($copy) }}{{ translate('list_comma') }}{{ $at($copy['started_at']) }}">
                    <span>@if ($copy['restore_tested_at'])<i data-tried="{{ $copy['restore_verdict'] }}"></i>@endif</span>@if ($loop->first || $at($copy['started_at'], 'j M') !== $at($copies[$loop->index - 1]['started_at'], 'j M'))<small>{{ $at($copy['started_at'], 'j M') }}</small>@endif
                </a>
            </li>
        @endforeach
        @if ($copies->isEmpty())
            @for ($empty = 0; $empty < 9; $empty++)<li data-looks="empty" aria-hidden="true" style="--k-tall: {{ [62, 74, 58, 80, 66, 72, 54, 78, 64][$empty] }}%"><a><span></span></a></li>@endfor
        @endif
    </ol>
    <p class="k-shelf__reads">{{ translate($copies->isEmpty() ? 'a_copy_stands_here_once_it_is_taken' : 'the_height_is_the_size_a_seal_means_it_was_tried_back') }}</p>
</section>

<ul class="k-warns">
    @if (!$plan['on'])
        <li data-loud="warning"><b>{{ translate('the_shop_takes_no_copies_of_itself') }}</b><span>{{ translate('it_begins_once_you_choose_a_folder_for_them') }}</span></li>
    @elseif (!$plan['ready'])
        <li data-loud="critical"><b>{{ translate('the_shop_was_told_to_take_copies_and_cannot') }}</b>@foreach ($plan['lacks'] as $lack)<span>{{ $lack }}</span>@endforeach<x-mon.server-says :remedy="$plan['has_key'] ? null : 'BACKUP_KEY=base64:… (openssl rand -base64 32)'" /></li>
    @else
        <li data-loud="info"><b>{{ strtr(translate('the_shop_copies_itself_every_day_after_:hour'), [':hour' => sprintf('%02d:20', $plan['hour'])]) }}</b><span>{{ strtr(translate('a_copy_is_kept_for_:days'), [':days' => InWords::counted(of: 'day', count: $plan['keep_days'])]) }}{{ translate('list_comma') }}{{ translate($plan['outside'] ? 'one_goes_to_the_outside_storage_too' : 'none_leaves_this_server') }}</span></li>
    @endif
    @if ($plan['on'] && $plan['ready'])@foreach ($plan['lacks'] as $lack)<li data-loud="warning"><b>{{ $lack }}</b><span>{{ translate('the_copies_are_taken_all_the_same_and_stay_on_this_server') }}</span></li>@endforeach @endif
    @if ($freshness['state'] === 'failed')
        <li data-loud="warning"><b>{{ translate('the_copies_could_not_be_read_that_does_not_mean_there_are_none') }}</b><x-mon.server-says :note="$freshness['note']" /></li>
    @elseif ($freshness['verdict'] === 'never_recorded')
        <li data-loud="warning"><b>{{ translate('no_copy_was_ever_reported_here') }}</b><x-mon.server-says :note="$freshness['note']" :remedy="$freshness['remedy']" /></li>
    @elseif ($freshness['verdict'] === 'last_backup_failed' && $newest && $newest['status_known'])
        <li data-loud="critical"><b>{{ translate('the_newest_copy_failed') }}</b><span>{{ $at($newest['started_at']) }}@if (!empty($freshness['newest_successful'])){{ translate('list_comma') }}{{ strtr(translate('the_last_good_one_is_from_:time'), [':time' => $at($freshness['newest_successful']['started_at'])]) }}@else{{ translate('list_comma') }}{{ translate('not_one_good_copy_was_reported') }}@endif</span><x-mon.server-says :note="$newest['error']" /></li>
    @elseif ($freshness['verdict'] === 'last_backup_failed' && $newest)
        <li data-loud="warning"><b>{{ translate('the_newest_copy_reports_a_result_this_shop_does_not_know') }}</b><span>{{ $at($newest['started_at']) }}</span><x-mon.server-says :note="$newest['status']" /></li>
    @elseif (in_array($freshness['verdict'], ['overdue', 'stale'], true))
        <li data-loud="{{ $freshness['verdict'] === 'stale' ? 'critical' : 'warning' }}"><b>{{ translate('the_newest_good_copy_is_older_than_it_should_be') }}</b><span>{{ $at($freshness['newest_successful']['started_at'] ?? null) }}</span><x-mon.server-says :remedy="$recorder['record_command']" /></li>
    @endif
    @if (($copies->first()['status'] ?? null) === 'success' && !empty($copies->first()['error']))
        <li data-loud="warning"><b>{{ translate('the_newest_copy_stands_on_this_server_alone') }}</b><span>{{ translate('the_outside_storage_did_not_take_it_and_is_asked_again_every_hour') }}</span><x-mon.server-says :note="$copies->first()['error']" /></li>
    @endif
    @if ($restore['verdict'] === 'failed')
        <li data-loud="critical"><b>{{ translate('the_last_trial_did_not_bring_the_copy_back') }}</b><span><bdi>{{ $restore['result'] }}</bdi></span><x-mon.server-says :note="$restore['note'] ?? null" :remedy="$restore['remedy'] ?? null" /></li>
    @elseif ($restore['verdict'] === 'never_restore_tested')
        <li data-loud="info"><b>{{ translate('nobody_ever_tried_a_copy_back') }}</b><span>{{ translate('until_then_a_copy_is_a_hope') }}</span><x-mon.server-says :remedy="$restore['remedy'] ?? $restore['command']" /></li>
    @endif
    @foreach ($trend['drops'] ?? [] as $drop)
        <li data-loud="warning"><b>{{ translate('a_copy_is_much_smaller_than_the_one_before') }}</b><span>{{ $at($drop['started_at']) }}{{ translate('list_comma') }}{{ strtr(translate(':size_instead_of_:before'), [':size' => InWords::weighs(bytes: $drop['bytes']), ':before' => InWords::weighs(bytes: $drop['previous_bytes'])]) }}</span></li>
    @endforeach
</ul>

@if ($copies->isNotEmpty())
    <section aria-labelledby="k-copies-title">
        <h2 class="k-title" id="k-copies-title">{{ $copies->every(fn (array $copy) => $copy['in_window']) ? strtr(translate('copies_reported_:lately'), [':lately' => lcfirst(InWords::lately(range: $range))]) : translate('the_last_copies') }}</h2>
        <ol class="k-cases k-copies">
            @foreach ($copies as $copy)
                <li class="k-case" id="k-copy-{{ $loop->index }}" data-k-line data-looks="{{ $looks($copy) }}" @if ($loop->index >= 8) data-k-later hidden @endif>
                    <details>
                        <summary>
                            <span class="k-copies__spine" aria-hidden="true"></span>
                            <span class="k-case__what"><b>{{ $kindOf($copy) }}</b><small>{{ $statusOf($copy) }}</small></span>
                            <span class="k-case__since">{{ $at($copy['started_at']) }}<small>{{ $copy['age_minutes'] === null ? '' : InWords::ago(seconds: $copy['age_minutes'] * 60) }}</small></span>
                            <span class="k-case__taken">{{ $copy['size_bytes'] === null ? translate('its_size_was_not_reported') : InWords::weighs(bytes: $copy['size_bytes']) }}<small>{{ $triedOf($copy['restore_verdict']) }}</small></span>
                            <x-k.icon name="chevron-down" :size="18" />
                        </summary>
                        <div class="k-case__more">
                            <dl class="k-alarm__facts">
                                <div><dt>{{ translate('how_long_it_took') }}</dt><dd>{{ $copy['duration_seconds'] === null ? translate('it_was_not_reported') : InWords::lasting(seconds: $copy['duration_seconds']) }}</dd></div>
                                <div><dt>{{ translate('compared_with_the_copy_before') }}</dt><dd @if (($copy['size_change_percent'] ?? 0) <= -($trend['drop_threshold_percent'] ?? 100)) data-tone="warn" @endif>{{ $copy['size_change_percent'] === null ? translate('there_is_nothing_to_compare_with') : InWords::share(percent: $copy['size_change_percent']) }}</dd>
                                    @if ($copy['compared_with_size_bytes'] !== null)<dd><small>{{ strtr(translate('it_weighed_:size'), [':size' => InWords::weighs(bytes: $copy['compared_with_size_bytes'])]) }}</small></dd>@endif</div>
                                <div><dt>{{ translate('tried_back') }}</dt><dd>{{ $copy['restore_tested_at'] ? $at($copy['restore_tested_at']) : translate('never') }}</dd>@if ($copy['restore_test_result'])<dd><small><bdi>{{ $copy['restore_test_result'] }}</bdi></small></dd>@endif</div>
                                <div><dt>{{ translate('where_it_lies') }}</dt><dd><bdi>{{ $copy['destination'] ?? translate('it_was_not_reported') }}</bdi></dd></div>
                            </dl>
                            <x-mon.server-says :note="$copy['error']" :source="$copy['status_known'] ? null : $copy['status']" />
                        </div>
                    </details>
                </li>
            @endforeach
        </ol>
        @if ($copies->count() > 8)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => $copies->count() - 8]) }}</button>@endif
        @if ($history['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
    </section>
@endif
@include('admin-views.monitoring.actions._backups', ['permissions' => $permissions])

<div class="k-mr-folds">
    <x-mon.fold :title="translate('copies_another_script_takes')">
        <p class="k-mr-lead">{{ translate('where_another_script_takes_copies_it_reports_each_one') }}</p>
        <pre class="k-shelf__script" dir="ltr">@foreach ($recorder['example'] as $line){{ $line }}
@endforeach</pre>
        <p class="k-mr-lead">{{ translate('and_after_one_was_tried_back') }}</p>
        <pre class="k-shelf__script" dir="ltr">@foreach ($recorder['restore_example'] as $line){{ $line }}
@endforeach</pre>
        <x-mon.server-says :note="$recorder['note']" :remedy="$recorder['remedy'] ?? null" :source="$recorder['source']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('the_sizes_one_after_another')" :said="$trend['state'] === 'ok' ? count($trend['points']) : null">
        @if (!empty($trend['points']))
            <x-mon.table :columns="[translate('at_what_time'), translate('the_size')]" :rows="collect($trend['points'])->map(fn (array $point) => [$at($point['started_at']), InWords::weighs(bytes: $point['bytes'])])->all()" />
            <p class="k-mr-lead">{{ strtr(translate('a_copy_that_shrinks_by_:share_or_more_is_named_above'), [':share' => InWords::share(percent: $trend['drop_threshold_percent'])]) }}</p>
            @if (($trend['unsized'] ?? 0) > 0)<p class="k-mr-lead">{{ strtr(translate('good_copies_without_a_size_:count'), [':count' => $trend['unsized']]) }}</p>@endif
        @else
            <x-mon.missing :state="$trend['state']" :title="translate('no_copy_reported_its_size')" :note="$trend['note'] ?? null" :remedy="$trend['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('what_the_watch_makes_of_it')">
        <p class="k-mr-lead">{{ strtr(translate('a_copy_older_than_:first_is_a_warning_older_than_:second_a_failure'), [':first' => InWords::lasting(seconds: $thresholds['backup_age_warning_hours'] * 3600), ':second' => InWords::lasting(seconds: $thresholds['backup_age_critical_hours'] * 3600)]) }}</p>
        @if ($check['state'] === 'ok')
            <p class="k-mr-lead">{{ strtr(translate('it_last_looked_:time'), [':time' => $at($check['checked_at'])]) }}</p>
            <x-mon.server-says :note="$check['detail']" :source="$check['source']" />
            @if (!empty($check['by_status']))<x-mon.table :columns="[translate('the_verdict'), translate('how_many_times_so_far')]" :rows="collect($check['by_status'])->map(fn ($runs, $status) => [in_array($status, ['ok', 'degraded', 'failing', 'unknown', 'not_configured', 'not_supported'], true) ? translate($status) : $status, InWords::figure(value: $runs)])->values()->all()" />@endif
            @if (!empty($check['context']))<x-mon.table :columns="[translate('what_was_looked_at'), translate('what_it_found')]" :rows="collect($check['context'])->map(fn ($value, $name) => [$name, is_bool($value) ? translate($value ? 'yes' : 'no') : ($value ?? translate('it_was_not_reported'))])->values()->all()" />@endif
        @else
            <x-mon.missing :state="$check['state']" :title="translate('the_watch_never_looked_at_the_copies')" :note="$check['note'] ?? null" :remedy="$check['remedy'] ?? null" />
        @endif
        <x-mon.readings :metrics="$panel['headline'] ?? []" />
        @if ($restore['untested_successful_in_window'] !== null)<p class="k-mr-lead">{{ strtr(translate('good_copies_nobody_tried_back_:count'), [':count' => InWords::figure(value: $restore['untested_successful_in_window'])]) }}</p>@endif
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
