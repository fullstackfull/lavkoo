@props([
    'rows',                 // slow statements: sql, table, route, executions, total_ms, avg_ms, max_ms
    'threshold' => null,    // from how many milliseconds a question counts as slow
])
{{-- The questions the database takes long over, on one ruler of time: the solid bar is what a question usually takes, the thin line how long it once took. Unfolded, a question shows its own words. --}}
@php
    use App\Services\Monitoring\InWords;

    $longest = max(1, (float) collect($rows)->max('max_ms'));
    $at = fn (float $milliseconds): float => round($milliseconds / $longest * 100, 2);
@endphp
<div {{ $attributes->merge(['class' => 'k-askings']) }}>
    <div class="k-askings__ruler" aria-hidden="true"><div>@foreach ([0, .25, .5, .75, 1] as $part)<span style="--k-at: {{ $part * 100 }}%">{{ $part ? InWords::took(milliseconds: $longest * $part) : '0' }}</span>@endforeach</div></div>
    <ol>
        @foreach ($rows as $row)
            <li>
                <details>
                    <summary>
                        <span class="k-askings__who"><b>{{ $row['table'] ? strtr(translate('asks_the_table_:table'), [':table' => $row['table']]) : translate('asks_the_database') }}</b><small>{{ translate('from') }} <bdi dir="ltr">{{ $row['route'] === null ? '—' : \App\Services\Monitoring\ReadingNames::address(route: $row['route']) }}</bdi></small></span>
                        <span class="k-askings__time" style="--k-usual: {{ $at($row['avg_ms']) }}%; --k-longest: {{ $at($row['max_ms']) }}%" aria-hidden="true"><i></i><u></u></span>
                        <span class="k-askings__said"><b>{{ InWords::took(milliseconds: $row['avg_ms']) }}</b><small>{{ strtr(translate('asked_:count_and_took_:time_in_all'), [':count' => InWords::counted(of: 'time', count: (int) $row['executions']), ':time' => InWords::lasting(seconds: $row['total_ms'] / 1000)]) }}</small></span>
                    </summary>
                    <div class="k-askings__words"><p>{{ translate('it_once_took') }} <b>{{ InWords::took(milliseconds: $row['max_ms']) }}</b></p><code dir="ltr">{{ $row['sql'] }}</code></div>
                </details>
            </li>
        @endforeach
    </ol>
    @if ($threshold)<p class="k-askings__note">{{ strtr(translate('only_what_took_longer_than_:time_is_written_down'), [':time' => InWords::took(milliseconds: $threshold)]) }}</p>@endif
</div>
