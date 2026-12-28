{{--
    The versions: a chain on which every version that was put in place is a ring, and the one that runs now is the lit one. A version nobody
    reported cannot hang on the chain, so the ring that runs is compared with the newest one that was reported, and what does not fit is said.
--}}
@php
    use App\Services\Monitoring\InWords;

    $window = $panel['window'];
    $running = $panel['running'];
    $recorder = $panel['recorder'];
    $latest = $panel['latest'];
    $releases = $panel['releases'];
    $faults = $panel['errors_by_release'];
    $comparisons = $panel['comparisons'];
    $rings = collect($releases['state'] === 'ok' ? $releases['rows'] : []);
    $now = $running['release']->isOk() ? (string) $running['release']->value : null;
    $hangs = $rings->contains(fn (array $ring) => $ring['is_running'] === true);
    $statusOf = fn (array $ring): string => match ($ring['status']) { 'success' => translate('it_went_well'), 'failed' => translate('it_failed'), 'unknown' => translate('nobody_knows_how_it_went'), default => $ring['status'] };
    $faultsOf = fn (array $ring): ?array => $faults['state'] === 'ok' ? ($faults['by_release'][$ring['release']] ?? null) : null;
    $why = ['no_earlier_release_is_recorded' => 'there_is_no_earlier_version_to_compare_with', 'this_release_recorded_no_migration_count' => 'it_was_not_reported', 'the_previous_release_recorded_no_migration_count' => 'the_version_before_did_not_report_it'];
@endphp
<x-k.area name="machine-watch" script />

<section class="k-chain-stage k-pane k-night k-stage" aria-labelledby="k-chain-title" data-k-named>
    <header>
        <div>
            <p>{{ translate('the_version_that_runs_now') }}</p>
            <h2 id="k-chain-title"><bdi>{{ $now ?? '—' }}</bdi></h2>
            @if ($now === null)<x-mon.server-says :note="$running['release']->note" :remedy="$running['release']->remedy" />@endif
        </div>
        @if ($permissions->canEditSettings())<button type="button" class="k-btn k-btn--secondary" data-bs-toggle="modal" data-bs-target="#k-version"><x-k.icon name="plus" :size="16" />{{ translate('report_a_version') }}</button>@endif
    </header>
    <ol class="k-chain">
        @if (!$hangs)<li data-loose><span class="k-chain__ring" aria-hidden="true"></span><b dir="ltr">{{ $now ?? '—' }}</b><small>{{ translate('it_runs_and_was_never_reported') }}</small></li>@endif
        @foreach ($rings->take(9) as $ring)
            <li data-status="{{ $ring['status_known'] ? $ring['status'] : 'unknown' }}" @if ($ring['is_running']) data-runs @endif>
                <a href="#k-ring-{{ $loop->index }}"><span class="k-chain__ring" aria-hidden="true"></span><b dir="ltr">{{ $ring['release'] }}</b><small>{{ $ring['is_running'] ? translate('it_runs_now') : dateForItsReaders(date: $ring['deployed_at'], format: 'j M') }}</small></a>
            </li>
        @endforeach
        @if ($rings->isEmpty())
            @for ($empty = 0; $empty < 5; $empty++)<li data-empty aria-hidden="true"><span class="k-chain__ring"></span></li>@endfor
        @endif
    </ol>
    <div class="k-chain-stage__said">
        @if ($latest['state'] === 'ok' && $latest['matches_running_release'] === false)
            <p>{{ strtr(translate('the_newest_reported_version_is_:version_from_:time_and_another_one_runs'), [':version' => $latest['release'], ':time' => dateForItsReaders(date: $latest['deployed_at'], format: 'j M Y, H:i')]) }}</p>
            <x-mon.server-says :remedy="$recorder['remedy']" />
        @elseif ($latest['state'] === 'ok' && $latest['matches_running_release'] === null)
            <p>{{ translate('which_version_runs_could_not_be_read_so_it_cannot_be_compared') }}</p>
        @elseif ($latest['state'] === 'ok')
            <p>{{ strtr(translate('it_was_put_in_place_:time'), [':time' => dateForItsReaders(date: $latest['deployed_at'], format: 'j M Y, H:i')]) }}@if ($latest['deployed_by']){{ translate('list_comma') }}{{ $latest['deployed_by'] }}@endif</p>
        @elseif ($latest['state'] === 'no_data')
            <p>{{ translate('no_version_was_ever_reported_so_a_peak_cannot_be_tied_to_one') }}</p>
            <x-mon.server-says :note="$latest['note']" :remedy="$latest['remedy']" />
        @else
            <p>{{ translate('the_reported_versions_could_not_be_read') }}</p>
            <x-mon.server-says :note="$latest['note'] ?? null" :remedy="$latest['remedy'] ?? null" />
        @endif
    </div>
</section>

@if ($rings->isNotEmpty())
    <section aria-labelledby="k-rings-title">
        <h2 class="k-title" id="k-rings-title">{{ strtr(translate('reported_versions_in_:range'), [':range' => InWords::range(range: $range)]) }}</h2>
        <ol class="k-cases k-ringed">
            @foreach ($rings as $ring)
                @php $found = $faultsOf($ring); @endphp
                <li class="k-case" id="k-ring-{{ $loop->index }}" data-k-line data-status="{{ $ring['status_known'] ? $ring['status'] : 'unknown' }}" @if ($ring['is_running']) data-runs @endif @if ($loop->index >= 10) data-k-later hidden @endif>
                    <details>
                        <summary>
                            <span class="k-chain__ring" aria-hidden="true"></span>
                            <span class="k-case__what"><b dir="ltr">{{ $ring['release'] }}</b><small>{{ collect([$ring['is_running'] ? translate('it_runs_now') : null, $statusOf($ring), $ring['deployed_by']])->filter()->implode(translate('list_comma')) }}</small></span>
                            <span class="k-case__since">{{ dateForItsReaders(date: $ring['deployed_at'], format: 'j M, H:i') }}<small>{{ $ring['age_minutes'] === null ? '' : InWords::ago(seconds: $ring['age_minutes'] * 60) }}</small></span>
                            <span class="k-case__taken">{{ $found === null ? translate('its_faults_are_not_counted') : strtr(translate('faults_with_it_:count'), [':count' => InWords::figure(value: $found['errors_in_window'])]) }}</span>
                            <x-k.icon name="chevron-down" :size="18" />
                        </summary>
                        <div class="k-case__more">
                            @if ($ring['notes'])<p class="k-mr-lead" dir="auto">{{ $ring['notes'] }}</p>@endif
                            <dl class="k-alarm__facts">
                                <div><dt>{{ translate('how_long_it_took') }}</dt><dd>{{ $ring['duration_seconds'] === null ? translate('it_was_not_reported') : InWords::lasting(seconds: $ring['duration_seconds']) }}</dd></div>
                                <div><dt>{{ translate('changes_of_the_database') }}</dt><dd @if (($ring['migrations_delta'] ?? 0) < 0) data-tone="warn" @endif>{{ $ring['migrations_delta'] === null ? translate($why[$ring['migrations_delta_reason']] ?? 'not_measured_here') : InWords::figure(value: $ring['migrations_delta']) }}</dd>
                                    @if ($ring['migrations_compared_with'])<dd><small>{{ strtr(translate('compared_with_:version'), [':version' => $ring['migrations_compared_with']]) }}</small></dd>@endif</div>
                                <div><dt>{{ translate('changes_of_the_database_altogether') }}</dt><dd>{{ $ring['migrations_run'] === null ? translate('it_was_not_reported') : InWords::figure(value: $ring['migrations_run']) }}</dd></div>
                                @if ($found !== null)
                                    <div><dt>{{ translate('faults_first_seen_on_it') }}</dt><dd>{{ InWords::figure(value: $found['groups_first_seen']) }}</dd><dd><small>{{ strtr(translate('still_unrepaired_:count'), [':count' => InWords::figure(value: $found['open_groups_first_seen'])]) }}</small></dd></div>
                                    <div><dt>{{ translate('faults_last_seen_on_it') }}</dt><dd>{{ InWords::figure(value: $found['groups_last_seen']) }}</dd></div>
                                @endif
                                @if ($ring['environment'])<div><dt>{{ translate('where') }}</dt><dd dir="ltr">{{ $ring['environment'] }}</dd></div>@endif
                                <div><dt>{{ translate('the_source_code') }}</dt><dd dir="ltr">{{ collect([$ring['branch'], $ring['commit_sha']])->filter()->implode(' ') ?: '—' }}</dd></div>
                            </dl>
                            @if ($ring['commit_sha_full'])<p class="k-alarm__code" dir="ltr"><code>{{ $ring['commit_sha_full'] }}</code></p>@endif
                            @if ($ring['is_running'] === null)<p class="k-mr-lead">{{ translate('which_version_runs_could_not_be_read_so_it_cannot_be_compared') }}</p>@endif
                        </div>
                    </details>
                </li>
            @endforeach
        </ol>
        @if ($rings->count() > 10)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => $rings->count() - 10]) }}</button>@endif
        @if ($releases['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @if ($releases['baseline_release'])<p class="k-mr-lead">{{ strtr(translate('the_oldest_here_is_compared_with_:version_from_:time'), [':version' => $releases['baseline_release'], ':time' => dateForItsReaders(date: $releases['baseline_deployed_at'], format: 'j M Y')]) }}</p>@endif
    </section>
@else
    <x-mon.missing :state="$releases['state']" :title="strtr(translate('no_version_was_reported_in_:range'), [':range' => InWords::range(range: $range)])" :note="$releases['note'] ?? null" :remedy="$releases['remedy'] ?? null">
        @if ($latest['state'] === 'ok' && !$latest['in_window'])<p>{{ strtr(translate('the_newest_reported_version_is_:version_from_:time_choose_a_longer_time_to_see_it'), [':version' => $latest['release'], ':time' => dateForItsReaders(date: $latest['deployed_at'], format: 'j M Y')]) }}</p>@endif
    </x-mon.missing>
@endif
@include('admin-views.monitoring.actions._deployments', ['permissions' => $permissions])

<div class="k-mr-folds">
    <x-mon.fold :title="translate('before_and_after_a_version')" :said="$comparisons['state'] === 'ok' ? count($comparisons['rows']) : null">
        @if ($comparisons['state'] === 'ok' && !empty($comparisons['rows']))
            <x-mon.table :columns="[translate('the_version'), translate('at_what_time'), translate('measured_before'), translate('measured_after')]"
                :rows="collect($comparisons['rows'])->map(fn (array $row) => [$row['release'], dateForItsReaders(date: $row['deployed_at'], format: 'j M, H:i'), translate($row['has_before_metrics'] ? 'yes' : 'no'), translate($row['has_after_metrics'] ? 'yes' : 'no')])->all()" />
            <x-mon.server-says :note="$comparisons['note']" />
        @else
            <x-mon.missing :state="$comparisons['state']" :title="translate('nobody_measures_before_and_after_a_version')" :note="$comparisons['note'] ?? null" :remedy="$comparisons['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('where_this_comes_from')">
        <x-mon.readings :metrics="['running_release' => $running['release'], 'running_commit' => $running['commit'], 'running_environment' => $running['environment'], ...($panel['headline'] ?? [])]" />
        <x-mon.server-says :note="$recorder['note']" :remedy="$recorder['remedy'] ?? null" :source="$recorder['command']" />
        @if ($faults['state'] !== 'ok')<x-mon.missing :state="$faults['state']" :title="translate('the_faults_of_each_version_could_not_be_counted')" :note="$faults['note'] ?? null" />
        @else<p class="k-mr-lead">{{ strtr(translate('faults_are_counted_since_:time_the_first_and_last_sight_of_one_over_all_time'), [':time' => dateForItsReaders(date: $faults['window_since'], format: 'j M Y, H:i')]) }}</p>@endif
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
