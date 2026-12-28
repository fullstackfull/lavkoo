@props([
    'range',
    'chart',                // a chart of a panel: points, unit, state, note, remedy, latest
    'name',                 // what rises and falls
    'warning' => null,      // where it begins to worry
    'critical' => null,     // where it has to be answered
    'ceiling' => null,      // what cannot be passed, for example 100 per cent
])
{{-- A reading over time as a water line, with the limits it should stay under. A place nobody measured is a gap in the line. --}}
@php
    $window = new \App\Services\Monitoring\Support\WindowInPlaces(range: $range);
    $values = $window->levels(points: $chart['points'] ?? []);
    $read = array_filter($values, fn ($value) => $value !== null);
    $said = fn (int|float $value) => \App\Services\Monitoring\InWords::reads(metric: \App\Services\Monitoring\Metric::of(value: $value, source: '', unit: $chart['unit'] ?? null));
@endphp
@if (($chart['state'] ?? null) === 'ok' && $read)
    @php
        $names = $window->names();
        $top = $ceiling ?? max(max($read) * 1.15, ($warning !== null && max($read) > $warning * .4) ? $warning * 1.1 : 0, .0001);
        $last = max(count($values) - 1, 1);
        $lastRead = array_key_last($read);
        $across = fn (int $place): float => round($place / $last * 1000, 1);
        $height = fn (int|float $value): float => round(100 - min($value / $top, 1) * 86, 2);
        $lines = [];
        foreach ($values as $place => $value) {
            if ($value === null) { $lines[] = []; continue; }
            $lines[array_key_last($lines) ?? 0][] = [$across($place), $height($value)];
        }
        $lines = array_filter($lines);
        $marks = array_filter(['warning' => $warning, 'critical' => $critical], fn ($limit) => $limit !== null && $limit <= $top);
    @endphp
    <figure {{ $attributes->merge(['class' => 'k-tide']) }}>
        <figcaption><b>{{ $name }}</b><span>{{ $lastRead >= $last - 1 ? translate('now') : $names['longLabels'][$lastRead] }}: <strong>{{ $said($chart['latest'] ?? end($read)) }}</strong></span></figcaption>
        <div class="k-tide__field" data-mon-chart="{{ json_encode(['kind' => 'tide', 'labels' => $names['longLabels'], 'values' => array_map(fn ($value) => $value === null ? null : $said($value), $values), 'heights' => array_map(fn ($value) => $value === null ? null : $height($value), $values)], JSON_UNESCAPED_UNICODE) }}"
             role="img" aria-label="{{ $name }}. {{ translate('lowest') }}: {{ $said(min($read)) }}. {{ translate('highest') }}: {{ $said(max($read)) }}." tabindex="0">
            <svg viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
                @foreach ($lines as $line)
                    @if (count($line) === 1)
                        <path class="k-tide__line" d="M{{ max(0, $line[0][0] - 6) }} {{ $line[0][1] }}h12" />
                    @else
                        <path class="k-tide__water" d="M{{ $line[0][0] }} 100L{{ implode('L', array_map(fn ($point) => implode(' ', $point), $line)) }}L{{ end($line)[0] }} 100Z" />
                        <path class="k-tide__line" d="M{{ implode('L', array_map(fn ($point) => implode(' ', $point), $line)) }}" />
                    @endif
                @endforeach
            </svg>
            @foreach ($marks as $kind => $limit)
                <span class="k-tide__limit is-{{ $kind }}" style="--k-at: {{ $height($limit) }}%"><i>{{ $said($limit) }}</i></span>
            @endforeach
        </div>
        <div class="k-tide__foot"><span>{{ $names['marks'][0] }}</span><span>{{ translate('lowest') }}: {{ $said(min($read)) }}</span><span>{{ translate('highest') }}: {{ $said(max($read)) }}</span><span>{{ end($names['marks']) }}</span></div>
    </figure>
@else
    <x-mon.missing :state="($chart['state'] ?? 'ok') === 'ok' ? 'no_data' : $chart['state']" :title="$name" :note="$chart['note'] ?? null" :remedy="$chart['remedy'] ?? null" />
@endif
