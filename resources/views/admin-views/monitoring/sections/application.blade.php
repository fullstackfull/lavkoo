{{--
    Application: what the shop runs on, and a string of lamps for what makes it fast. A dark lamp is work the shop does again on every request.
    What is dangerous comes first, as a sentence.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $groups = collect($panel['groups'])->keyBy('key');
    $metric = fn (string $group, string $name) => $groups[$group]['metrics'][$name] ?? null;
    $isOn = fn (string $group, string $name): ?bool => ($reading = $metric($group, $name))?->isOk() ? (bool) $reading->value : null;
    $debug = $isOn('runtime', 'debug_mode');
    $lamps = [
        'settings_made_ready' => $isOn('caches', 'config_cache'),
        'addresses_made_ready' => $isOn('caches', 'route_cache'),
        'events_made_ready' => $isOn('caches', 'event_cache'),
        'pages_made_ready' => $isOn('caches', 'compiled_views'),
        'code_kept_ready' => $isOn('opcache', 'enabled'),
        'trying_out_is_switched_off' => $debug === null ? null : !$debug,
    ];
    $lit = count(array_filter($lamps));
    $known = count(array_filter($lamps, fn (?bool $lamp) => $lamp !== null));
    $runsOn = ['release_version' => 'release', 'laravel_version' => 'runtime', 'php_version' => 'runtime', 'environment' => 'runtime'];
    $kept = collect($groups['monitoring']['metrics'] ?? [])->filter(fn ($reading, string $name) => str_starts_with($name, 'keep_') && $reading->isOk());
    $longest = max(1, (float) $kept->max('value'));
    $findings = ['app_debug_is_on_in_production' => 'visitors_may_see_the_secrets_of_the_shop_on_an_error_page', 'the_configuration_cache_is_cold_in_production' => 'the_shop_reads_all_its_settings_again_for_every_request', 'app_url_is_not_an_https_address' => 'the_address_of_the_shop_is_not_a_secure_one', 'the_configuration_checks_could_not_run' => 'whether_the_settings_are_safe_could_not_be_checked'];
    [$drawn, $missing] = collect($panel['gauges'])->partition(fn (array $gauge) => $gauge['state'] === 'ok' && !empty($gauge['points']));
@endphp

@if ($panel['collector'] ?? null)
    <x-mon.missing :state="$panel['collector']['state'] ?? 'failed'" :title="strtr(translate('the_instrument_for_:part_did_not_answer'), [':part' => 'PHP'])" :note="$panel['collector']['note'] ?? null" />
@endif
@foreach ($panel['findings'] as $finding)
    <div class="k-mr-warns" data-tone="{{ ['critical' => 'bad', 'warning' => 'warn'][$finding['severity']] ?? 'none' }}">
        <x-k.icon :name="$finding['severity'] === 'info' ? 'info' : 'alert'" />
        <div><b>{{ translate($findings[$finding['title']] ?? $finding['title']) }}</b><x-mon.server-says :remedy="$finding['remedy']" /></div>
    </div>
@endforeach

<section class="k-ready" aria-labelledby="k-ready-title">
    <div>
        <h2 class="k-title" id="k-ready-title">{{ strtr(translate('made_ready_to_be_fast_:lit_of_:all'), [':lit' => $lit, ':all' => $known]) }}</h2>
        <p class="k-mr-lead">{{ translate('a_dark_lamp_is_work_the_shop_does_again_for_every_request') }}</p>
    </div>
    <ul class="k-lamps">
        @foreach ($lamps as $word => $lamp)
            <li class="{{ $lamp === null ? 'is-unknown' : ($lamp ? 'is-lit' : 'is-dark') }}"><i aria-hidden="true"></i><span>{{ translate($word) }}</span><small>{{ $lamp === null ? translate('it_is_not_measured_here') : ($lamp ? translate('yes') : translate('no')) }}</small></li>
        @endforeach
    </ul>
</section>

<div class="k-keeps">
    <section aria-labelledby="k-runs-title">
        <h2 class="k-title" id="k-runs-title">{{ translate('what_the_shop_itself_runs_on') }}</h2>
        <dl class="k-runs">
            @foreach ($runsOn as $name => $group)
                <div><dt>{{ ReadingNames::of(name: $name) }}</dt><dd><bdi>{{ InWords::reads(metric: $metric($group, $name)) }}</bdi></dd></div>
            @endforeach
        </dl>
        @php $release = $panel['deployment']; @endphp
        @if ($release['state'] === 'ok')
            <p class="k-mr-lead">{{ translate('last_brought_in') }}: <b dir="auto">{{ $release['release'] }}</b></p>
        @else
            <p class="k-mr-lead">{{ translate('no_new_version_was_written_down_so_a_change_cannot_be_tied_to_one') }}</p>
            <x-mon.server-says :note="$release['note'] ?? null" :remedy="$release['remedy'] ?? null" />
        @endif
    </section>
    <section aria-labelledby="k-kept-title">
        <h2 class="k-title" id="k-kept-title">{{ translate('how_long_the_monitoring_remembers') }}</h2>
        <ol class="k-mr-bars">
            @foreach ($kept->sortByDesc('value') as $name => $reading)
                <li style="--k-share: {{ max(1, $reading->value / $longest * 100) }}%"><span>{{ ReadingNames::of(name: $name) }}</span><i aria-hidden="true"></i><b>{{ InWords::counted(of: 'day', count: (int) $reading->value) }}</b></li>
            @endforeach
        </ol>
    </section>
</div>

@if ($drawn->isNotEmpty())
    <section class="k-tides">@foreach ($drawn as $key => $gauge)<x-mon.tide :range="$range" :chart="$gauge" :name="ReadingNames::of(name: $key)" />@endforeach</section>
@endif

<div class="k-mr-folds">
    @foreach ($panel['groups'] as $group)
        <x-mon.fold :title="translate('application_' . $group['key'])" :said="collect($group['metrics'])->every(fn ($reading) => !$reading->isOk()) ? InWords::missing(state: collect($group['metrics'])->first()?->state) : null">
            <x-mon.readings :metrics="$group['key'] === 'monitoring' ? collect($group['metrics'])->diffKeys($kept)->all() : $group['metrics']" />
        </x-mon.fold>
    @endforeach
    @if ($missing->isNotEmpty())
        <x-mon.fold :title="translate('lines_that_wait_for_their_first_reading')" :said="$missing->count()">
            <div class="k-tides">@foreach ($missing as $key => $gauge)<x-mon.tide :range="$range" :chart="$gauge" :name="ReadingNames::of(name: $key)" />@endforeach</div>
        </x-mon.fold>
    @endif
    @include('admin-views.monitoring.partials._unrendered')
</div>
