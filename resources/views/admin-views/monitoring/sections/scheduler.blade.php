{{--
    Scheduler: did everything run that was planned? The plan is a clock with its tasks on their minute; what missed its time stands open on it and
    first in the list below. Nothing raises an error while the server's cron stands still, so that is said before anything else.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;
    use App\Services\Monitoring\ScheduleInWords;
    use App\Services\Monitoring\Support\Clock;

    $cron = $panel['cron'];
    $tasks = $panel['tasks'];
    $history = $panel['history'];
    $statistics = $panel['statistics'];
    $observed = $panel['observed'];
    $window = $panel['window'];
    $counts = $tasks['counts'];
    // No run in this time is a measurement; a sum that failed or was cut short is none.
    $ratesUnread = $statistics['state'] === 'failed' || !empty($statistics['truncated']);
    $called = fn (string $task): string => ScheduleInWords::name(task: $task) ?? $task;
    $rows = collect($tasks['rows'])->values()->map(fn (array $row, int $number) => $row + [
        'number' => $number + 1,
        'name' => $called($row['task']),
        'when' => ScheduleInWords::when(expression: $row['expression']) ?? $row['expression'],
        'place' => ScheduleInWords::place(expression: $row['expression']),
    ]);
    [$waiting, $calm] = $rows->partition(fn (array $row) => in_array($row['status'], ['missed', 'failed'], true));
    [$late, $calm] = $calm->partition(fn (array $row) => $row['status'] === 'late');
    // While the whole plan stands still, every task says the same: a few stand open, broken ones first, the others in a fold.
    [$shown, $others] = $waiting->count() > 10 ? $waiting->sortBy(fn (array $row) => $row['status'] !== 'failed')->values()->partition(fn (array $row, int $place) => $place < 6) : [$waiting, collect()];
    $isDrawn = $tasks['state'] === 'ok' && $rows->isNotEmpty();
    $statuses = [
        'healthy' => [translate('ran_on_time'), translate('it_has_run_since_it_was_last_due')],
        'running' => [translate('running_now'), translate('it_has_begun_and_not_yet_finished')],
        'late' => [translate('a_little_late'), translate('it_was_due_a_moment_ago_and_may_still_come')],
        'missed' => [translate('missed_its_time'), translate('it_was_due_long_ago_and_did_not_come')],
        'failed' => [translate('ended_with_an_error'), translate('it_ran_and_broke_off')],
        'unknown' => [translate('never_seen'), translate('no_run_of_it_was_ever_written_down')],
    ];
    $outcome = fn (string $status): array => match ($status) {
        'success' => ['text' => translate('went_well')],
        'failed' => ['text' => translate('ended_with_an_error'), 'tone' => 'bad'],
        'running' => ['text' => translate('running_now')],
        'skipped' => ['text' => translate('was_not_needed')],
        default => ['text' => $status],
    };
    $task = fn (string $command): array => ['text' => $called($command), 'small' => $called($command) === $command ? null : $command];
@endphp

<section class="k-plan k-pane k-night k-stage" aria-labelledby="k-plan-title" @if ($cron['running'] === false) data-tone="bad" @endif>
    @if ($isDrawn)
        @include('admin-views.monitoring.partials._dial', ['placed' => $rows, 'waits' => $waiting->count() + $late->count(), 'all' => $rows->count(), 'now' => Clock::now()->setTimezone($window['scheduler_timezone'])])
    @endif
    <div class="k-plan__said">
        <h2 id="k-plan-title">{{ match (true) {
            $cron['running'] === false => translate('the_plan_stands_still'),
            $cron['running'] === null => translate('whether_the_plan_runs_is_not_known'),
            $waiting->isNotEmpty() || $late->isNotEmpty() => translate('the_plan_runs_but_not_every_task'),
            default => translate('everything_runs_as_planned'),
        } }}</h2>
        @if ($cron['running'] === false)<p>{{ translate('no_reminder_is_sent_and_no_shop_is_settled_until_it_runs_again') }}</p>@endif
        @if ($cron['last_run_age_minutes'] !== null)
            <p>{{ strtr(translate('the_last_task_ran_:time'), [':time' => InWords::ago(seconds: $cron['last_run_age_minutes'] * 60)]) }}@if ($cron['last_run_at'])<small>{{ dateForItsReaders(date: $cron['last_run_at'], format: 'j M, H:i') }}</small>@endif</p>
        @endif
        <x-mon.server-says :note="$cron['running'] === true ? null : ($cron['note'] ?? null)" :remedy="$cron['remedy'] ?? null" :source="$cron['running'] === true ? null : ($cron['source'] ?? null)" />
        @if ($isDrawn)
            <dl class="k-plan__key">
                @foreach ($statuses as $status => [$name, $meaning])
                    <div class="{{ ($counts[$status] ?? 0) ? '' : 'is-none' }}" data-k-tip="{{ $meaning }}"><dt><i class="k-bead" data-status="{{ $status }}" aria-hidden="true"></i>{{ $name }}</dt><dd class="k-num">{{ $counts[$status] ?? 0 }}</dd></div>
                @endforeach
            </dl>
            <p class="k-plan__how">{{ translate('the_outer_ring_is_the_day_and_the_inner_one_an_hour') }}@if ($window['scheduler_timezone'] !== $window['timezone']) {{ strtr(translate('the_hours_are_those_of_:zone'), [':zone' => $window['scheduler_timezone']]) }}@endif</p>
        @endif
    </div>
</section>

@if ($isDrawn)
    @if ($waiting->isNotEmpty())
        <section aria-labelledby="k-missed-title">
            <h2 class="k-title" id="k-missed-title">{{ translate('what_did_not_run_as_planned') }}</h2>
            <ol class="k-tasks">@foreach ($shown as $row)@include('admin-views.monitoring.partials._task')@endforeach</ol>
        </section>
    @endif
    @if ($waiting->isEmpty() && $late->isEmpty())
        <section aria-labelledby="k-calm-title">
            <h2 class="k-title" id="k-calm-title">{{ translate('the_whole_plan') }}</h2>
            <ol class="k-tasks">@foreach ($calm as $row)@include('admin-views.monitoring.partials._task')@endforeach</ol>
        </section>
    @else
        <div class="k-mr-folds">
            @foreach ([[$others, translate('the_others_that_missed_their_time'), false], [$late, translate('a_little_late'), $waiting->isEmpty()], [$calm, translate('the_rest_of_the_plan'), false]] as [$some, $title, $isOpen])
                @continue($some->isEmpty())
                <x-mon.fold :title="$title" :said="$some->count()" :open="$isOpen"><ol class="k-tasks">@foreach ($some as $row)@include('admin-views.monitoring.partials._task')@endforeach</ol></x-mon.fold>
            @endforeach
        </div>
    @endif
@else
    <x-mon.missing :state="$tasks['state'] === 'ok' ? 'no_data' : $tasks['state']" :title="translate('the_plan_itself_cannot_be_read_here')" :note="$tasks['note'] ?? null" :remedy="$tasks['remedy'] ?? null" />
@endif

<div class="k-mr-folds">
    @unless ($isDrawn)
        <x-mon.fold :title="translate('what_ran_in_this_time')" :said="$observed['state'] === 'ok' ? count($observed['rows']) : InWords::missing(state: $observed['state'])" :lead="translate('only_what_ran_stands_here_a_task_that_stopped_is_missing')" :open="$observed['state'] === 'ok'">
            @if ($observed['state'] === 'ok' && !empty($observed['rows']))
                <x-mon.table :columns="[translate('task'), translate('when'), translate('last_run'), translate('runs'), translate('that_failed'), translate('went_well'), translate('it_took'), translate('longest')]"
                             :rows="array_map(fn (array $row) => [
                                 $task($row['task']),
                                 $row['expression_changed'] ? translate('its_time_was_changed') : (ScheduleInWords::when(expression: $row['expression']) ?? $row['expression']),
                                 $row['last_started_minutes_ago'] === null ? null : InWords::ago(seconds: $row['last_started_minutes_ago'] * 60),
                                 InWords::figure(value: $row['runs']),
                                 ['text' => InWords::figure(value: $row['failures']), 'tone' => $row['failures'] ? 'bad' : null],
                                 $row['success_rate'] === null ? null : ['text' => InWords::share(percent: $row['success_rate']), 'small' => strtr(translate(':some_of_:all'), [':some' => $row['successes'], ':all' => $row['settled']])],
                                 InWords::took(milliseconds: $row['avg_duration_ms']),
                                 InWords::took(milliseconds: $row['max_duration_ms']),
                             ], $observed['rows'])" />
                @if ($observed['truncated'])<p class="k-mr-lead">{{ translate('more_tasks_ran_than_this_page_reads') }}</p>@endif
            @else
                <x-mon.missing :state="$observed['state']" :note="$observed['note'] ?? null" :remedy="$observed['remedy'] ?? null" />
            @endif
        </x-mon.fold>
    @endunless
    <x-mon.fold :title="translate('the_last_runs')" :said="$history['state'] === 'ok' ? count($history['rows']) . ($history['truncated'] ? '+' : '') : InWords::missing(state: $history['state'])">
        @if ($history['state'] === 'ok' && !empty($history['rows']))
            <x-mon.table :columns="[translate('task'), translate('began'), translate('how_it_ended'), translate('it_took'), translate('what_went_wrong')]"
                         :rows="array_map(fn (array $run) => [
                             $task($run['task']),
                             $run['started_at'] ? dateForItsReaders(date: $run['started_at'], format: 'j M, H:i') : null,
                             $outcome($run['status']),
                             InWords::took(milliseconds: $run['duration_ms']),
                             $run['error'] ? ['text' => \Illuminate\Support\Str::limit($run['error'], 40), 'more' => $run['error']] : null,
                         ], $history['rows'])" />
        @else
            <x-mon.missing :state="$history['state']" :note="$history['note'] ?? null" :remedy="$history['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    @if (!empty($panel['headline']))
        <x-mon.fold :title="translate('the_plan_in_figures')" :lead="strtr(translate('when_no_task_ran_for_:time_the_plan_counts_as_stopped'), [':time' => InWords::counted(of: 'minute', count: $cron['late_after_minutes'])])">
            <x-mon.readings :metrics="$panel['headline']" />
            @if ($statistics['state'] !== 'ok')<x-mon.missing :state="$statistics['state']" :title="translate('went_well_in_this_time')" :note="$statistics['note'] ?? null" :remedy="$statistics['remedy'] ?? null" />@endif
            @if (!empty($statistics['truncated']))<p class="k-mr-lead">{{ translate('more_tasks_ran_than_this_page_reads') }}</p>@endif
        </x-mon.fold>
    @endif
    @if (!empty($tasks['retired']))
        <x-mon.fold :title="translate('ran_in_this_time_and_is_no_longer_planned')" :said="count($tasks['retired'])"><ul class="k-mr-names" dir="ltr">@foreach ($tasks['retired'] as $retired)<li><code>{{ $retired }}</code></li>@endforeach</ul></x-mon.fold>
    @endif
    @include('admin-views.monitoring.partials._unrendered')
</div>
