{{-- The pulse of the platform: every request that was answered, and what failed hanging below it; under it what the people waited for. --}}
@php
    use App\Services\Monitoring\InWords;

    $traffic = $panel['traffic']['current'] ?? [];
    $delta = $panel['traffic']['delta'] ?? [];
    $hasTraffic = $traffic['has_data'] ?? false;
    $figures = $hasTraffic ? [
        [translate('requests_to_the_server'), [InWords::figure(value: $traffic['hits']), null], $delta['hits'] ?? null],
        [translate('that_failed'), [InWords::share(percent: $traffic['error_rate']), null], $delta['error_rate'] ?? null],
        [translate('19_of_20_answers_came_within'), InWords::duration(milliseconds: $traffic['p95']), $delta['p95'] ?? null],
        [translate('99_of_100_answers_came_within'), InWords::duration(milliseconds: $traffic['p99']), $delta['p99'] ?? null],
        [translate('of_that_the_database_took'), InWords::duration(milliseconds: $traffic['db_ms_avg']), $delta['db_ms_avg'] ?? null],
    ] : [];
@endphp
<div class="k-mr-pulse">
    <x-mon.sky :range="$range" :points="$panel['timeline']['points'] ?? []" :name="translate('requests_to_the_server')" back="errors" :back-name="translate('that_failed')"
               :empty="translate('no_request_was_counted_in_this_time')" />
    @if ($figures)
        <dl class="k-mr-figures">
            @foreach ($figures as [$name, [$figure, $unit], $change])
                <div>
                    <dt>{{ $name }}</dt>
                    <dd><b class="k-num">{{ $figure }}</b>@if ($unit)<i>{{ $unit }}</i>@endif
                        @if ($change !== null)<small data-k-tip="{{ translate('against_the_time_before') }}"><x-k.icon :name="$change > 0 ? 'trend-up' : 'trend-down'" :size="14" /><span class="k-num">{{ InWords::share(percent: abs($change)) }}</span></small>@endif
                    </dd>
                </div>
            @endforeach
        </dl>
    @endif
</div>
