{{--
    Storage: every place on the disks is a shelf of twenty bottles, and each bottle is one twentieth of the room. Under it what the shop itself
    keeps there, and whether it can still write into every folder it needs.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $limits = $panel['thresholds'];
    $groups = collect($panel['application'])->keyBy('key');
    $all = $groups->flatMap(fn (array $group) => $group['metrics']);
    $held = collect(['public_size' => 'pictures_and_files_of_the_shop', 'logs_size' => 'logs_the_shop_writes', 'framework_cache_size' => 'answers_kept_for_speed', 'compiled_views_size' => 'pages_made_ready', 'sessions_size' => 'visits_kept_on_the_disk'])
        ->map(fn (string $word, string $name) => ['word' => translate($word), 'metric' => $all[$name] ?? null])
        ->filter(fn (array $part) => $part['metric']?->isOk())->sortByDesc(fn (array $part) => $part['metric']->value);
    $mostHeld = max((float) ($held->first()['metric']->value ?? 0), .0001);
    $folders = collect($panel['application'])->filter(fn (array $group) => collect($group['metrics'])->keys()->contains(fn (string $name) => str_ends_with($name, '_writable')));
    $refused = collect($panel['application'])->flatMap(fn (array $group) => $group['failing'])->count();
    $titles = ['logs' => 'logs', 'sessions' => 'sessions'];
@endphp

@include('admin-views.monitoring.partials._faults')
@if ($panel['series']['state'] !== 'ok')
    <x-mon.missing :state="$panel['series']['state']" :title="translate('the_stored_history_for_this_section_could_not_be_read')" :note="$panel['series']['note']" />
@endif

@forelse ($panel['mounts'] as $mount)
    @php $space = $mount['space']; $isRead = $space['state'] === 'ok'; @endphp
    <section class="k-store" data-tone="{{ ['critical' => 'bad', 'degraded' => 'warn'][$space['level'] ?? ''] ?? 'well' }}">
        <header>
            <div>
                <h2 class="k-title">{{ count($panel['mounts']) === 1 ? translate('the_disk_of_the_shop') : translate('disk') }} <code dir="ltr">{{ $mount['label'] }}</code></h2>
                @if ($isRead && $mount['metrics']['free']?->isOk())
                    <p class="k-store__left"><b class="k-num">{{ InWords::reads(metric: $mount['metrics']['free']) }}</b> <span>{{ strtr(translate('left_and_:share_is_taken'), [':share' => InWords::share(percent: $space['pct'])]) }}</span></p>
                @endif
            </div>
            @if (($space['level'] ?? null) === 'critical')<p class="k-store__warns">{{ translate('a_full_filesystem_stops_uploads_logging_sessions_and_the_database_at_the_same_moment_and_it_does_so_without_warning') }}.</p>@endif
        </header>
        @if ($isRead)
            <div class="k-store__shelf" role="img" aria-label="{{ strtr(translate('full_:share'), [':share' => InWords::share(percent: $space['pct'])]) }}">
                @for ($bottle = 1; $bottle <= 20; $bottle++)
                    <i style="--k-full: {{ min(100, max(0, ($space['pct'] - ($bottle - 1) * 5) * 20)) }}%" data-tone="{{ $bottle * 5 > $limits['critical_pct'] ? 'bad' : ($bottle * 5 > $limits['warning_pct'] ? 'warn' : 'well') }}"></i>
                @endfor
                <span class="k-store__mark" style="--k-at: {{ $limits['warning_pct'] }}%">{{ InWords::share(percent: $limits['warning_pct']) }}</span>
                <span class="k-store__mark is-critical" style="--k-at: {{ $limits['critical_pct'] }}%">{{ InWords::share(percent: $limits['critical_pct']) }}</span>
            </div>
        @else
            <x-mon.missing :state="$space['state']" :note="$space['note']" :remedy="$space['remedy']" :source="$space['source']" />
        @endif
        <p class="k-mr-lead">
            @if ($mount['inodes']['state'] === 'ok')
                {{ strtr(translate('it_can_also_run_out_of_places_for_files_:share_of_them_are_taken'), [':share' => InWords::share(percent: $mount['inodes']['pct'])]) }}
            @else
                {{ translate('places_for_files') }}: {{ InWords::missing(state: $mount['inodes']['state']) }}
            @endif
        </p>
        <div class="k-tides">
            @foreach ($mount['charts'] as $key => $chart)
                <x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" :ceiling="100" :warning="$limits['warning_pct']" :critical="$limits['critical_pct']" />
            @endforeach
        </div>
        <x-mon.fold :title="translate('all_readings_of_this_disk')" :said="$mount['label']"><x-mon.readings :metrics="$mount['metrics']" /><x-mon.server-says :note="$mount['note']" /></x-mon.fold>
    </section>
@empty
    <x-mon.missing state="no_data" :title="translate('no_filesystem_could_be_read')">
        <p class="k-mr-missing__because">{{ translate('the_disk_collector_resolved_none_of_the_application_paths_to_a_mount_point_on_this_host') }}</p>
    </x-mon.missing>
@endforelse

<div class="k-keeps">
    <section aria-labelledby="k-keeps-title">
        <h2 class="k-title" id="k-keeps-title">{{ translate('what_the_shop_itself_keeps_there') }}</h2>
        <ol class="k-mr-bars">
            @foreach ($held as $part)
                <li style="--k-share: {{ max(.5, $part['metric']->value / $mostHeld * 100) }}%"><span>{{ $part['word'] }}</span><i aria-hidden="true"></i><b class="k-num">{{ InWords::reads(metric: $part['metric']) }}</b></li>
            @endforeach
        </ol>
    </section>
    <section aria-labelledby="k-writes-title">
        <h2 class="k-title" id="k-writes-title">{{ $refused ? strtr(translate('folders_it_may_not_write_into_:count'), [':count' => $refused]) : translate('it_can_write_into_every_folder_it_needs') }}</h2>
        <ul class="k-folders">
            @foreach ($folders as $group)
                @foreach ($group['metrics'] as $name => $metric)
                    @continue(!str_ends_with($name, '_writable'))
                    @php $isOpen = $metric->isOk() && $metric->value === true; @endphp
                    <li class="{{ $isOpen ? '' : 'is-shut' }}"><x-k.icon :name="$isOpen ? 'check' : 'lock'" :size="16" /><span>{{ ReadingNames::of(name: $name) }}</span>@unless ($isOpen)<x-mon.server-says :note="$metric->note" :remedy="$metric->remedy" />@endunless</li>
                @endforeach
            @endforeach
        </ul>
    </section>
</div>

<div class="k-mr-folds">
    @foreach ($panel['application'] as $group)
        <x-mon.fold :title="translate('storage_' . $group['key'])" :tone="$group['failing'] ? 'bad' : null" :said="$group['failing'] ? count($group['failing']) : null">
            <x-mon.readings :metrics="$group['metrics']" :tones="array_fill_keys($group['failing'], 'bad')" />
        </x-mon.fold>
    @endforeach
    <x-mon.fold :title="translate('how_the_files_of_the_shop_grew')">
        <div class="k-tides">@foreach ($panel['application_charts'] as $key => $chart)<x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" />@endforeach</div>
    </x-mon.fold>
    <x-mon.fold :title="translate('how_hard_the_disks_work')" :said="count($panel['devices'])" :lead="translate('a_busy_disk_is_fine_a_line_before_it_is_not') . '.'">
        @if ($panel['device_io'])
            <x-mon.missing :state="$panel['device_io']['state']" :note="$panel['device_io']['note']" :remedy="$panel['device_io']['remedy'] ?? null" :source="$panel['device_io']['source'] ?? null" />
        @endif
        @foreach (collect($panel['devices'])->sortByDesc(fn (array $device) => $device['utilisation']['pct'] ?? -1) as $device)
            <details class="k-mr-part">
                <summary><code dir="ltr">{{ $device['label'] }}</code><i style="--k-share: {{ $device['utilisation']['pct'] ?? 0 }}%" aria-hidden="true"></i><b>{{ $device['utilisation']['state'] === 'ok' ? strtr(translate('busy_:share'), [':share' => InWords::share(percent: $device['utilisation']['pct'])]) : InWords::missing(state: $device['utilisation']['state']) }}</b></summary>
                <x-mon.readings :metrics="$device['metrics']" />
                <div class="k-tides">@foreach ($device['charts'] as $key => $chart)<x-mon.tide :range="$range" :chart="$chart" :name="ReadingNames::of(name: $key)" />@endforeach</div>
            </details>
        @endforeach
    </x-mon.fold>
    @if (!empty($panel['history_only']))
        <x-mon.fold :title="translate('disks_that_are_no_longer_there')" :said="count($panel['history_only'])"><ul class="k-mr-names" dir="ltr">@foreach ($panel['history_only'] as $label)<li><code>{{ $label }}</code></li>@endforeach</ul></x-mon.fold>
    @endif
    @include('admin-views.monitoring.partials._unrendered')
</div>
