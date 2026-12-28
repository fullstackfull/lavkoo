{{--
    The electricity meter of the house: its counter with the kilowatt hours of the time shown, the wheel under it and what the machine draws
    now. An estimate wears a stamp across the glass; a machine that cannot be asked has an empty counter. Beside it the warmth of the parts.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $basis = $panel['basis'];
    $counted = $panel['window_energy'];
    $isCounted = $counted['state'] === 'ok' && $counted['kwh'] !== null;
    $draw = $panel['power']['metrics']['power_draw'] ?? null;
    $sensors = $panel['sensors']['metrics'] ?? [];
    $warmth = array_filter($sensors, fn ($metric) => $metric->isOk());
    $hot = fn (string $name, float $degrees): string => $degrees >= ($name === 'hottest_drive' ? 60 : 85) ? 'bad' : ($degrees >= ($name === 'hottest_drive' ? 50 : 70) ? 'warn' : 'good');
    $figures = $panel['power']['metrics'] + ($panel['energy']['metrics'] ?? []) + ($panel['tariff']['metrics'] ?? []) + ($panel['cost']['metrics'] ?? []);
    $lines = collect($panel['gauges'])->where('state', 'ok');
    $unsaid = collect($panel['gauges'])->where('state', '!=', 'ok');
    $degrees = fn (?float $celsius): string => $celsius === null ? '—' : InWords::figure(value: round($celsius, 1)) . ' °C';
    $lists = [
        'temperatures' => ['the_warmth_of_every_part', ['part', 'degrees'], fn (array $row) => [['text' => $row['label'] ?? '—', 'small' => implode(translate('list_comma'), array_filter([$row['kind'], $row['chip']]))], $degrees($row['celsius'])]],
        'fans' => ['the_fans', ['fan', 'turns_a_minute'], fn (array $row) => [['text' => $row['label'] ?? '—', 'small' => $row['chip']], InWords::figure(value: $row['rpm']) ?? '—']],
        'voltages' => ['the_voltages', ['line', 'volts'], fn (array $row) => [['text' => $row['label'] ?? '—', 'small' => $row['chip']], $row['volts'] === null ? '—' : (string) round($row['volts'], 3)]],
        'ipmi' => ['the_sensors_of_the_case', ['part', 'it_stands_at', 'degrees'], fn (array $row) => [$row['sensor'] ?? '—', $row['status'] ?? '—', $degrees($row['celsius'])]],
        'domains' => ['what_every_part_of_the_processor_draws', ['part', 'watts'], fn (array $row) => [$row['domain'], $row['watts'] === null ? '—' : (string) round($row['watts'], 1)]],
        'drives' => ['the_health_of_the_disks', ['disk', 'says_of_itself', 'degrees', 'running_for', 'life_used', 'bad_places', 'reading_faults'], fn (array $row) => [
            ['text' => $row['device'], 'small' => $row['model']], ['text' => $row['passed'] === null ? '—' : translate($row['passed'] ? 'healthy' : 'about_to_fail'), 'tone' => $row['passed'] === false ? 'bad' : null], $degrees($row['temp_c']),
            $row['power_on_hours'] === null ? '—' : InWords::lasting(seconds: $row['power_on_hours'] * 3600), $row['percentage_used'] === null ? '—' : InWords::share(percent: $row['percentage_used']),
            ['text' => InWords::figure(value: $row['reallocated_sectors']) ?? '—', 'small' => $row['pending_sectors'] ? strtr(translate('waiting_:count'), [':count' => $row['pending_sectors']]) : null], InWords::figure(value: $row['media_errors']) ?? '—',
        ]],
    ];
@endphp
<x-k.area name="machine-watch" script />

<section class="k-watt" aria-labelledby="k-watt-title">
    <div class="k-watt__case" data-counts="{{ $isCounted ? 'yes' : 'no' }}">
        <p class="k-watt__drums" @if (!$isCounted) aria-hidden="true" @endif>
            @if ($isCounted)<bdi class="k-num">{{ InWords::figure(value: round($counted['kwh'], $counted['kwh'] < 10 ? 2 : 1)) }}</bdi>@else<span></span><span></span><span></span><span></span>@endif
            <small>kWh</small>
        </p>
        <i class="k-watt__wheel" aria-hidden="true"></i>
        <p class="k-watt__now">@if ($draw?->isOk())<b class="k-num">{{ InWords::reads(metric: $draw) }}</b> {{ translate('it_draws_now') }}@else{{ translate('what_it_draws_is_not_measured_here') }}@endif</p>
        @if ($basis['estimated'])<span class="k-watt__stamp">{{ translate('guessed_not_measured') }}</span>@endif
    </div>
    <div>
        <h2 id="k-watt-title">{{ $isCounted ? strtr(translate('used_in_this_time_:energy'), [':energy' => InWords::figure(value: round($counted['kwh'], 2)) . ' kWh']) : translate($basis['measured'] || $basis['estimated'] ? 'nothing_was_counted_in_this_time' : 'nobody_can_ask_this_machine_what_it_draws') }}</h2>
        <p>{{ strtr(translate('time_shown_:range'), [':range' => InWords::range(range: $range)]) }}</p>
        @if ($isCounted)
            <dl class="k-alarm__facts">
                <div><dt>{{ translate('it_drew_on_average') }}</dt><dd class="k-num">{{ round($counted['average_watts'], 1) }} W</dd></div>
                <div><dt>{{ translate('it_was_looked_at_for') }}</dt><dd>{{ InWords::share(percent: min(100, $counted['covered_minutes'] / max(1, $counted['window_minutes']) * 100)) }}</dd></div>
                <div><dt>{{ translate('it_cost') }}</dt><dd class="k-num">{{ $counted['cost']['state'] === 'ok' ? amountWithCode(amount: $counted['cost']['amount'], currencyCode: $counted['cost']['currency']) : translate('no_price_is_set') }}</dd></div>
            </dl>
        @endif
        <ul class="k-warns">
            @if ($basis['estimated'])
                <li data-loud="warning"><b>{{ translate('every_figure_here_is_a_guess_from_how_busy_the_machine_is') }}</b>@if ($basis['band']['state'] === 'ok')<span>{{ strtr(translate('between_:idle_watts_at_rest_and_:full_watts_at_full_load'), [':idle' => round($basis['band']['idle_watts'], 1), ':full' => round($basis['band']['max_watts'], 1)]) }}</span>@endif<x-mon.server-says :note="$basis['note']" :remedy="$basis['band']['remedy']" :source="$basis['band']['source']" /></li>
            @elseif (!$basis['measured'])
                <li data-loud="info"><b>{{ translate('so_no_figure_stands_here_that_would_have_to_be_made_up') }}</b><x-mon.server-says :note="$basis['note']" :remedy="$basis['remedy']" :source="$basis['source']" /></li>
            @endif
            @if ($counted['cost']['state'] !== 'ok')
                <li data-loud="info"><b>{{ translate('nobody_said_what_a_kilowatt_hour_costs') }}</b><span><a href="{{ route('admin.monitoring.section', ['section' => 'settings']) }}">{{ translate('say_it_in_the_settings') }}</a></span><x-mon.server-says :note="$counted['cost']['note']" :remedy="$counted['cost']['remedy']" /></li>
            @endif
            @foreach ($panel['collectors'] as $fault)<li data-loud="{{ $fault['state'] === 'failed' ? 'warning' : 'info' }}"><b>{{ translate('one_of_the_feelers_did_not_answer') }}</b><x-mon.server-says :note="$fault['note']" :source="$fault['collector']" /></li>@endforeach
        </ul>
    </div>
</section>

<section aria-labelledby="k-warmth-title">
    <h2 class="k-title" id="k-warmth-title">{{ translate('how_warm_the_machine_is') }}</h2>
    @if ($warmth !== [])
        <ul class="k-warmth">
            @foreach ($warmth as $name => $metric)
                @if ($metric->unit === '°C')
                    <li data-warm="{{ $hot($name, (float) $metric->value) }}" style="--k-filled: {{ round(max(4, min(100, (float) $metric->value)), 1) }}%"><i aria-hidden="true"></i><b class="k-num">{{ $degrees((float) $metric->value) }}</b><span>{{ ReadingNames::of(name: $name) }}</span></li>
                @else
                    <li data-warm="none"><b class="k-num">{{ InWords::figure(value: $metric->value) }}</b><span>{{ ReadingNames::of(name: $name) }}<br>{{ translate('turns_a_minute') }}</span></li>
                @endif
            @endforeach
        </ul>
    @else
        <x-mon.missing :state="$panel['hardware']['available'] ? 'no_data' : 'not_supported'" :title="translate('no_feeler_for_warmth_answers_here')" :note="$panel['hardware']['note']" :remedy="$panel['sensors']['remedy'] ?? null">{{ translate('on_a_rented_machine_that_is_usual_and_does_not_mean_it_is_cool') }}</x-mon.missing>
    @endif
</section>

@if ($lines->isNotEmpty())
    <div class="k-tides">@foreach ($lines as $key => $gauge)<x-mon.tide :range="$range" :chart="$gauge" :name="ReadingNames::of(name: $key)" />@endforeach</div>
@endif

<div class="k-mr-folds">
    @foreach ($lists as $key => [$title, $columns, $row])
        @if ($panel[$key]['state'] === 'ok' && $panel[$key]['rows'] !== [])
            <x-mon.fold :title="translate($title)" :said="count($panel[$key]['rows'])">
                <x-mon.table :columns="array_map(fn (string $column): string => translate($column), $columns)" :rows="collect($panel[$key]['rows'])->map($row)->all()" />
                @if ($panel[$key]['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
                <x-mon.server-says :note="$panel[$key]['note']" :remedy="$panel[$key]['remedy']" :source="$panel[$key]['source']" />
            </x-mon.fold>
        @endif
    @endforeach
    <x-mon.fold :title="translate('the_figures_of_the_meter')">
        <x-mon.readings :metrics="$figures" />
        @if ($basis['measured'])<p class="k-mr-lead">{{ translate('disks_fans_and_what_the_power_supply_loses_are_not_in_it_so_the_machine_draws_a_little_more') }}</p>@endif
        <x-mon.server-says :note="$counted['note']" :source="$counted['source']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('memory_faults_the_machine_put_right')"><x-mon.readings :metrics="$panel['ecc']['metrics'] ?? []" /><x-mon.server-says :note="$panel['ecc']['note']" :remedy="$panel['ecc']['remedy']" :source="$panel['ecc']['source']" /></x-mon.fold>
    <x-mon.fold :title="translate('what_this_machine_cannot_say')" :said="count($panel['hardware']['unavailable']) + $unsaid->count()">
        @foreach ($panel['hardware']['unavailable'] as $group)
            <x-mon.missing :state="$group['state']" :title="collect($group['metrics'])->map(fn (string $metric) => ReadingNames::of(name: $metric))->implode(translate('list_comma'))" :note="$group['note']" :remedy="$group['remedy']" />
        @endforeach
        @foreach ($unsaid as $key => $gauge)
            <x-mon.missing :state="$gauge['state']" :title="strtr(translate('the_line_of_:reading'), [':reading' => ReadingNames::of(name: $key)])" :note="$gauge['note']" :remedy="$gauge['remedy']" />
        @endforeach
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
