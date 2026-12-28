{{--
    Server: three vessels with the lines they should stay under, then the tasks at the processor, then how it got there.

    Load is not utilisation: it counts the tasks running or waiting, has no ceiling, and says nothing without the number of cores. So it is
    drawn as people in front of counters and never as a percentage. What this kernel cannot tell stands in its fold with the way to enable it.
--}}
@php
    use App\Services\Monitoring\InWords;

    $groups = collect($panel['groups'])->keyBy('key');
    $read = fn (string $group, string $name) => ($metric = $groups[$group]['metrics'][$name] ?? null)?->isOk() ? $metric->value : null;
    $cores = $panel['cores'];
    $limits = $panel['limits'];
    $charts = $panel['charts'];

    $busy = $read('processor', 'usage_pct');
    $memory = $read('memory', 'used_pct');
    $disk = $panel['disk'];
    $load = $read('load', 'load_1m');
    $waiting = $load !== null && $cores['count'] ? max(0, (int) round($load - $cores['count'])) : null;

    $folds = [
        'processor' => [translate('processor'), $read('processor', 'cores') ? strtr(translate('cores_:count'), [':count' => $read('processor', 'cores')]) : null, translate('io_wait_is_the_processor_blocked_on_a_slow_disk') . '. ' . translate('steal_is_time_the_hypervisor_handed_to_somebody_else_on_the_same_machine') . '.'],
        'load' => [translate('tasks_at_the_processor'), $load === null ? null : InWords::figure(value: $load), translate('load_is_not_utilisation') . '. ' . translate('it_counts_the_tasks_running_or_waiting_to_run_including_those_blocked_on_disk_so_it_has_no_ceiling_and_is_never_a_percentage') . '.'],
        'memory' => [translate('memory'), InWords::share(percent: $memory), translate('cached_and_buffers_are_memory_linux_hands_straight_back_when_a_process_asks_for_it_which_is_why_they_are_not_counted_as_used') . '.'],
        'swap' => [translate('memory_borrowed_from_the_disk'), null, translate('a_server_that_borrows_memory_from_the_disk_is_slow_at_everything') . '.'],
        'paging' => [translate('pages_fetched_from_the_disk'), null, translate('only_the_large_ones_go_to_the_disk_and_a_request_waits_for_them') . '.'],
        'pressure' => [translate('time_lost_waiting_for_the_machine'), null, translate('high_utilisation_with_no_pressure_is_a_machine_being_used_well') . '. ' . translate('the_same_utilisation_with_rising_pressure_is_a_machine_thrashing') . '.'],
        'kernel_activity' => [translate('kernel_activity'), translate('since_the_server_was_started'), translate('these_only_ever_grow_so_compare_them_with_an_earlier_look') . '.'],
    ];
@endphp

@include('admin-views.monitoring.partials._faults')

<section class="k-engine" aria-label="{{ translate('server') }}">
    <x-mon.vessel :name="translate('memory')" :pct="$memory" :warning="$limits['memory_warning'] ?? 80" :critical="$limits['memory_critical'] ?? 92">
        @if ($memory !== null)<p>{{ strtr(translate(':free_left_of_:total'), [':free' => InWords::reads(metric: $groups['memory']['metrics']['available']), ':total' => InWords::reads(metric: $groups['memory']['metrics']['total'])]) }}</p>@endif
    </x-mon.vessel>
    <x-mon.vessel :name="translate('fullest_disk')" :pct="$disk?->value" :warning="$limits['disk_warning'] ?? 80" :critical="$limits['disk_critical'] ?? 90">
        <a href="{{ route('admin.monitoring.section', ['section' => 'storage', 'range' => $range]) }}">{{ translate('see_what_fills_it') }}</a>
    </x-mon.vessel>
    <x-mon.vessel :name="translate('work_of_the_processor')" :pct="$busy" :warning="$cores['warning_pct']" :critical="$cores['critical_pct']">
        @if ($cores['busiest_pct'] !== null)<p>{{ translate('busiest_core') }}: <span class="k-num">{{ InWords::share(percent: $cores['busiest_pct']) }}</span></p>@endif
    </x-mon.vessel>
</section>

{{-- Every core is a counter, lit as high as it is busy; whoever found none free stands in the line before them. --}}
<section class="k-counters" aria-labelledby="k-counters-title">
    <div>
        <h2 class="k-title" id="k-counters-title">{{ translate('tasks_at_the_processor') }}</h2>
        <p class="k-mr-lead">
            @if ($waiting === null){{ translate('the_core_count_could_not_be_read_on_this_host_so_a_raw_load_figure_cannot_be_turned_into_saturation_here') }}.
            @elseif ($waiting === 0){{ translate('no_task_waits_every_one_finds_a_free_core') }}
            @else{{ strtr(translate('tasks_that_wait_for_a_free_core_:count'), [':count' => InWords::figure(value: $waiting)]) }}@endif
        </p>
    </div>
    @if ($cores['state'] === 'ok')
        <div class="k-counters__row">
            <ol class="k-counters__cores">
                @foreach ($cores['rows'] as $core)
                    <li data-tone="{{ $core['usage_pct'] >= $cores['critical_pct'] ? 'bad' : ($core['usage_pct'] >= $cores['warning_pct'] ? 'warn' : 'well') }}" style="--k-full: {{ min(100, max(0, $core['usage_pct'])) }}%"><i></i><span>{{ strtr(translate('core_:number'), [':number' => $core['core'] + 1]) }}</span><b class="k-num">{{ InWords::share(percent: round($core['usage_pct'], 1)) }}</b></li>
                @endforeach
            </ol>
            @if ($waiting)<span class="k-counters__line" aria-hidden="true">@for ($person = 0; $person < min(60, $waiting); $person++)<i></i>@endfor</span>@endif
        </div>
        @if ($cores['busiest_pct'] - $cores['average_pct'] > 30)<p class="k-mr-lead">{{ strtr(translate('one_core_carries_the_work_:busiest_while_the_mean_is_:average'), [':busiest' => InWords::share(percent: $cores['busiest_pct']), ':average' => InWords::share(percent: $cores['average_pct'])]) }}</p>@endif
    @else
        <x-mon.missing :state="$cores['state']" :title="translate('utilisation_per_core')" :note="$cores['note']" :remedy="$cores['remedy']" :source="$cores['source']" />
    @endif
</section>

<section class="k-tides">
    <x-mon.tide :range="$range" :chart="$charts['cpu_usage_pct']" :name="translate('work_of_the_processor')" :ceiling="100" :warning="$cores['warning_pct']" :critical="$cores['critical_pct']" />
    <x-mon.tide :range="$range" :chart="$charts['memory_used_pct']" :name="translate('memory_in_use')" :ceiling="100" :warning="$limits['memory_warning'] ?? 80" :critical="$limits['memory_critical'] ?? 92" />
</section>

<div class="k-mr-folds">
    @foreach ($panel['groups'] as $group)
        @php [$title, $said, $lead] = $folds[$group['key']] ?? [translate($group['key']), null, null]; @endphp
        <x-mon.fold :title="$title" :said="$said" :lead="$lead">
            <x-mon.readings :metrics="$group['metrics']" />
        </x-mon.fold>
    @endforeach
    <x-mon.fold :title="translate('more_readings_over_time')" :said="count($charts) - 2">
        <div class="k-tides">
            @foreach (collect($charts)->except(['cpu_usage_pct', 'memory_used_pct']) as $key => $chart)
                <x-mon.tide :range="$range" :chart="$chart" :name="\App\Services\Monitoring\ReadingNames::of(name: $key)" :warning="$key === 'cpu_load_1m' ? $cores['count'] : ($key === 'cpu_load_per_core' ? 1 : null)" />
            @endforeach
        </div>
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
