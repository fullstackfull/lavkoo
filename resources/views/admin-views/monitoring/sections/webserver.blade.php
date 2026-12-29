{{--
    Web server: a hundred windows for a hundred requests that came to the door, and behind them who opens it: the connections, the workers and
    the code kept ready. Each of the three publishes itself only when somebody asked it to; until then the way to do so stands in its place.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $server = $panel['server'];
    $answers = $panel['answers'];
    $statusMix = $panel['status_mix'];
    $hasAnswers = $answers['has_data'] ?? false;
    // A share that is not nothing gets its window, so one failure in a thousand is still seen.
    $windows = fn (float $share): int => $share > 0 ? max(1, (int) round($share)) : 0;
    $failed = $hasAnswers ? $windows((float) $answers['error_rate']) : 0;
    $refused = $hasAnswers ? $windows((float) $answers['client_error_rate']) : 0;
    $helpers = [
        'connections' => [$panel['connections'], 'people_at_the_door', 'user', ['active_connections', 'requests_per_second']],
        'fpm' => [$panel['fpm'], 'workers_that_build_the_pages', 'layers', ['active_processes', 'listen_queue']],
        'opcache' => [$panel['opcache'], 'code_kept_ready', 'bolt', ['enabled', 'hit_rate']],
    ];
    [$drawn, $missing] = collect($panel['gauges'])->partition(fn (array $gauge) => $gauge['state'] === 'ok' && !empty($gauge['points']));
    $classNames = ['2xx/3xx' => 'served', '4xx' => 'was_not_there_or_not_allowed', '5xx' => 'that_failed'];
@endphp

@include('admin-views.monitoring.partials._faults')

@if ($server['is_development'] === true)
    <p class="k-mr-warns" data-tone="bad"><x-k.icon name="alert" /><span>{{ translate('this_is_a_server_for_trying_out_and_answers_one_request_at_a_time') }}</span></p>
@endif

<section class="k-gate k-pane k-night k-stage" aria-label="{{ translate('of_100_requests_at_the_door') }}">
    <div class="k-gate__windows" aria-hidden="true">
        @for ($window = 1; $window <= 100; $window++)<i class="{{ !$hasAnswers ? 'is-dark' : ($window > 100 - $failed ? 'is-failed' : ($window > 100 - $failed - $refused ? 'is-refused' : '')) }}"></i>@endfor
    </div>
    <div class="k-gate__said">
        <h2>{{ $server['state'] === 'ok' ? strtr(translate('the_door_is_kept_by_:server'), [':server' => $server['name']]) : translate('the_server_at_the_door_could_not_be_named') }}</h2>
        @if ($hasAnswers)
            <p class="k-gate__lead">{{ translate('of_100_requests_at_the_door') }}</p>
            <ul>
                <li class="is-served"><b class="k-num">{{ InWords::share(percent: max(0, 100 - $answers['error_rate'] - $answers['client_error_rate'])) }}</b><span>{{ translate('served') }}</span></li>
                <li class="is-refused"><b class="k-num">{{ InWords::share(percent: $answers['client_error_rate']) }}</b><span>{{ translate('was_not_there_or_not_allowed') }}</span></li>
                <li class="is-failed"><b class="k-num">{{ InWords::share(percent: $answers['error_rate']) }}</b><span>{{ translate('that_failed') }}</span></li>
            </ul>
        @else
            <p class="k-gate__lead">{{ translate('no_request_was_counted_in_this_time') }}</p>
        @endif
        <x-mon.server-says :note="$server['note'] ?? null" :remedy="$server['remedy'] ?? null" :source="$server['source'] ?? null" />
    </div>
</section>

<section class="k-helpers" aria-label="{{ translate('who_stands_behind_the_door') }}">
    @foreach ($helpers as [$part, $word, $icon, $first])
        @php $isRead = $part['state'] === 'ok' && !empty($part['metrics']); @endphp
        <article class="{{ $isRead ? '' : 'is-missing' }}">
            <span class="k-helpers__arch" aria-hidden="true"><x-k.icon :name="$icon" /></span>
            <h2>{{ translate($word) }}</h2>
            @if ($isRead)
                @foreach (collect($first)->filter(fn (string $name) => isset($part['metrics'][$name])) as $name)
                    <p><b class="{{ $part['metrics'][$name]->isOk() ? 'k-num' : 'is-word' }}">{{ InWords::reads(metric: $part['metrics'][$name]) }}</b><span>{{ ReadingNames::of(name: $name) }}</span></p>
                @endforeach
            @else
                <p>{{ InWords::missing(state: $part['state']) }}</p>
                <x-mon.server-says :note="$part['note']" :remedy="$part['remedy']" :source="$part['source']" />
            @endif
        </article>
    @endforeach
</section>

@if ($drawn->isNotEmpty())
    <section class="k-tides">
        @foreach ($drawn as $key => $gauge)<x-mon.tide :range="$range" :chart="$gauge" :name="ReadingNames::of(name: $key)" />@endforeach
    </section>
@endif

<div class="k-mr-folds">
    <x-mon.fold :title="translate('answers_of_the_last_five_minutes')" :said="$statusMix['total'] ? InWords::figure(value: $statusMix['total']) : InWords::missing(state: $statusMix['state'])">
        @if ($statusMix['state'] === 'ok' && !empty($statusMix['classes']))
            <ol class="k-mr-bars">
                @foreach ($statusMix['classes'] as $class)
                    <li style="--k-share: {{ $class['share_pct'] ?? 0 }}%"><span>{{ translate($classNames[$class['class']] ?? 'other') }}</span><i aria-hidden="true"></i><b class="k-num">{{ InWords::figure(value: $class['requests']) }}</b></li>
                @endforeach
            </ol>
        @endif
        @if (!empty($statusMix['note']) || !empty($statusMix['remedy']))
            <x-mon.server-says :note="$statusMix['note']" :remedy="$statusMix['remedy']" :source="$statusMix['source'] ?? null" open />
        @endif
        @if ($panel['traffic']['state'] === 'ok' && !empty($panel['traffic']['metrics']))<x-mon.readings :metrics="$panel['traffic']['metrics']" />@endif
    </x-mon.fold>
    @if (!empty($server['metrics']))
        <x-mon.fold :title="translate('the_server_at_the_door')" :said="$server['name']"><x-mon.readings :metrics="$server['metrics']" />@if ($server['endpoint'])<p class="k-mr-lead"><code dir="ltr">{{ $server['endpoint'] }}</code></p>@endif</x-mon.fold>
    @endif
    @foreach ($helpers as [$part, $word])
        @if ($part['state'] === 'ok' && !empty($part['metrics']))<x-mon.fold :title="translate($word)"><x-mon.readings :metrics="$part['metrics']" /></x-mon.fold>@endif
    @endforeach
    @if ($missing->isNotEmpty())
        <x-mon.fold :title="translate('lines_that_wait_for_their_first_reading')" :said="$missing->count()">
            <div class="k-tides">@foreach ($missing as $key => $gauge)<x-mon.tide :range="$range" :chart="$gauge" :name="ReadingNames::of(name: $key)" />@endforeach</div>
        </x-mon.fold>
    @endif
    @include('admin-views.monitoring.partials._unrendered')
</div>
@if (!empty($panel['elsewhere']['metrics']))
    <a href="{{ route('admin.monitoring.section', ['section' => $panel['elsewhere']['section'], 'range' => $range]) }}">{{ translate('what_the_shop_itself_runs_on') }}</a>
@endif
