{{--
    Redis: the short memory of the shop as one jar. Its water is what it holds now, in layers by shelf; the mark on the glass is the most it ever
    held, and the lid is its limit, when somebody gave it one. Beside it who drinks from it.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $groups = collect($panel['groups'])->keyBy('key');
    $all = $groups->flatMap(fn (array $group) => $group['metrics']);
    $value = fn (string $name): ?float => ($all[$name] ?? null)?->isOk() && is_numeric($all[$name]->value) ? (float) $all[$name]->value : null;
    $usage = $panel['usage'];
    $holds = $value('used_memory_mb');
    $peak = $value('used_memory_peak_mb');
    $limit = $value('maxmemory_mb');
    $size = max($limit ?? 0, ($limit === null ? ($peak ?? 0) * 1.12 : 0), $holds ?? 0, 1);
    $shelves = $panel['tables']['databases'];
    $keys = max(1, (int) collect($shelves['rows'] ?? [])->sum('keys'));
    $megabytes = fn (float $amount): string => InWords::weighs(bytes: $amount * 1048576);
    $isDown = ($panel['server']['state'] ?? 'ok') !== 'ok';
    $nothingUsesIt = ($panel['server']['reachable'] ?? false) && ($usage['serves_shop'] ?? null) === false;
    $drinkers = ['cache' => ['things_worked_out_before', 'bolt'], 'queue' => ['work_that_waits', 'list'], 'session' => ['visits_of_people', 'user'], 'monitoring' => ['the_monitoring', 'trend-up'], 'monitoring_buffer' => ['the_monitoring', 'trend-up']];
    [$shown, $folded] = collect($panel['charts'])->partition(fn (array $chart, string $key) => in_array($key, ['hit_ratio', 'used_memory_mb', 'latency_ms', 'ops_per_sec'], true));
    $tables = $panel['tables'];
    $command = fn (array $row): string => str_replace('|', ' ', $row['command']);
@endphp

@if ($isDown)
    <x-mon.missing :state="$panel['server']['state']" :title="translate(($panel['server']['reachable'] ?? false) ? 'redis_answered_but_did_not_say_how_it_is' : 'redis_did_not_answer')" :note="$panel['server']['note'] ?? null" :remedy="$panel['server']['remedy'] ?? null" />
@endif

<section class="k-jar k-pane k-night k-stage" aria-label="{{ translate('what_redis_holds') }}">
    <div class="k-jar__glass {{ $limit === null ? 'is-open' : '' }}" style="--k-full: {{ round(($holds ?? 0) / $size * 100, 1) }}%; --k-peak: {{ round(($peak ?? 0) / $size * 100, 1) }}%" aria-hidden="true">
        <div class="k-jar__water">
            @foreach ($shelves['rows'] ?? [] as $shelf)<i style="--k-grow: {{ max(1, round($shelf['keys'] / $keys * 100)) }}"></i>@endforeach
        </div>
        @if ($peak)<span class="k-jar__peak"></span>@endif
    </div>
    <div class="k-jar__said">
        @if ($holds === null)
            <h2>{{ InWords::missing(state: ($all['used_memory_mb'] ?? null)?->state) }}</h2>
        @else
            <p class="k-jar__figure"><b class="k-num">{{ $megabytes($holds) }}</b> <span>{{ translate('it_holds_now') }}</span></p>
            <ul>
                @if ($peak)<li class="is-peak">{{ strtr(translate('at_most_it_held_:size'), [':size' => $megabytes($peak)]) }}</li>@endif
                <li class="is-limit">{{ $limit === null ? translate('nobody_gave_it_a_limit_so_it_grows_until_the_server_is_full') : strtr(translate('its_limit_is_:size'), [':size' => $megabytes($limit)]) }}</li>
            </ul>
            @if ($limit === null)<x-mon.server-says :note="($all['maxmemory_mb'] ?? null)?->note" :remedy="($all['maxmemory_mb'] ?? null)?->remedy" />@endif
        @endif
        @if (!empty($usage['rows']))
            <h3>{{ translate('who_drinks_from_it') }}</h3>
            <ul class="k-jar__drinkers">
                @foreach ($usage['rows'] as $row)
                    @php [$word, $icon] = $drinkers[$row['subsystem']] ?? [$row['subsystem'], 'layers']; @endphp
                    <li class="{{ $row['uses_redis'] ? 'is-on' : '' }}"><span aria-hidden="true"><x-k.icon :name="$icon" /></span><b>{{ translate($word) }}</b><small>{{ $row['uses_redis'] ? translate('kept_here') : translate('kept_elsewhere') }}</small></li>
                @endforeach
            </ul>
        @elseif (($usage['state'] ?? 'ok') !== 'ok')
            <p>{{ translate('who_uses_it_could_not_be_read') }}</p>
        @endif
    </div>
</section>

@if ($nothingUsesIt)
    <div class="k-mr-warns" data-tone="none"><x-k.icon name="info" /><div><b>{{ $usage['serves_monitoring'] ? translate('it_runs_but_only_the_monitoring_uses_it') : translate('it_runs_but_nothing_uses_it') }}</b>
        <x-mon.server-says :note="$usage['note'] ?? null" :remedy="trim(implode(' ; ', $usage['env_lines'] ?? []) . ' — ' . ($usage['apply_command'] ?? ''), ' —')" />
    </div></div>
@endif

<section class="k-tides">
    @foreach ($shown as $key => $chart)<x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" :ceiling="$chart['unit'] === '%' ? 100 : null" />@endforeach
</section>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('its_shelves')" :said="$shelves['state'] === 'ok' ? count($shelves['rows']) : InWords::missing(state: $shelves['state'])">
        @if ($shelves['state'] === 'ok' && !empty($shelves['rows']))
            <x-mon.table :columns="[translate('shelf'), translate('things_on_it'), translate('of_them_with_an_end'), translate('kept_on_average')]"
                         :rows="array_map(fn (array $shelf) => [(string) $shelf['database'], ['text' => InWords::figure(value: $shelf['keys']), 'share' => $shelf['keys'] / $keys * 100], InWords::figure(value: $shelf['expiring']), $shelf['avg_ttl_seconds'] > 0 ? InWords::lasting(seconds: $shelf['avg_ttl_seconds']) : null], $shelves['rows'])" />
        @elseif ($shelves['state'] === 'ok')
            <p class="k-mr-lead">{{ translate('it_is_empty') }}</p>
        @else
            <x-mon.missing :state="$shelves['state']" :note="$shelves['note'] ?? null" :remedy="$shelves['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    @php
        $busiest = max(1, (float) collect($tables['top_commands']['rows'] ?? [])->max('total_ms'));
        $lists = [
            'top_commands' => ['what_it_does_all_day', [translate('command'), translate('time_in_all'), translate('times_asked'), translate('each_time'), translate('that_failed')], fn (array $row) => [$command($row), ['text' => InWords::lasting(seconds: $row['total_ms'] / 1000), 'share' => $row['total_ms'] / $busiest * 100], InWords::figure(value: $row['calls']), InWords::took(milliseconds: $row['usec_per_call'] / 1000), ['text' => InWords::figure(value: $row['failed_calls']), 'tone' => $row['failed_calls'] > 0 ? 'warn' : null]]],
            'command_latency_percentiles' => ['how_long_each_command_makes_wait', [translate('command'), translate('half_take_less_than'), translate('one_in_100_takes_longer_than'), translate('one_in_1000_takes_longer_than')], fn (array $row) => [$command($row), InWords::took(milliseconds: $row['p50_ms']), InWords::took(milliseconds: $row['p99_ms']), InWords::took(milliseconds: $row['p99_9_ms'])]],
            'slow_commands' => ['the_last_slow_commands', [translate('command'), translate('it_took'), translate('time_of_it')], fn (array $row) => [$command($row), InWords::took(milliseconds: $row['microseconds'] / 1000), $row['at'] ? dateForItsReaders(date: $row['at'], format: 'd M, H:i') : null]],
        ];
    @endphp
    @foreach ($lists as $key => [$word, $columns, $cells])
        @php $table = $tables[$key]; $hasRows = $table['state'] === 'ok' && !empty($table['rows']); @endphp
        <x-mon.fold :title="translate($word)" :said="$hasRows ? count($table['rows']) : ($table['state'] === 'ok' ? translate('none') : InWords::missing(state: $table['state']))">
            @if ($hasRows)
                <x-mon.table :columns="$columns" :rows="array_map($cells, $table['rows'])" />
                <x-mon.server-says :note="$table['note'] ?? null" :source="$table['source'] ?? null" />
            @elseif ($table['state'] !== 'ok')
                <x-mon.missing :state="$table['state']" :note="$table['note'] ?? null" :remedy="$table['remedy'] ?? null" />
            @endif
        </x-mon.fold>
    @endforeach
    @if (!empty($usage['rows']))
        <x-mon.fold :title="translate('where_each_part_keeps_its_things')">
            <x-mon.table :columns="[translate('part'), translate('it_is_kept_in'), translate('name_of_the_setting')]" :rows="array_map(fn (array $row) => [translate(($drinkers[$row['subsystem']] ?? [$row['subsystem']])[0]), ['text' => $row['driver'], 'small' => $row['note'] ?? null], $row['setting']], $usage['rows'])" />
            @if (!empty($usage['caveats']))<x-mon.server-says :note="implode(' ', $usage['caveats'])" :source="$usage['source'] ?? null" />@endif
        </x-mon.fold>
    @endif
    @if ($folded->isNotEmpty())
        <x-mon.fold :title="translate('more_lines_over_time')" :said="$folded->count()"><div class="k-tides">@foreach ($folded as $key => $chart)<x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" />@endforeach</div></x-mon.fold>
    @endif
    @foreach ($panel['groups'] as $group)
        <x-mon.fold :title="translate('redis_' . $group['key'])"><x-mon.readings :metrics="$group['metrics']" /></x-mon.fold>
    @endforeach
    @include('admin-views.monitoring.partials._unrendered')
</div>
