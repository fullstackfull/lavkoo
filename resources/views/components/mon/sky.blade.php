@props([
    'range',
    'points',               // the points of the panel, each with its moment under `t`
    'name',                 // what stands up, for example "requests"
    'field' => 'hits',
    'back' => null,         // the field of what went wrong and hangs below the line
    'backName' => null,
    'empty' => null,        // what is said when there is nothing
    'state' => null,        // why there is nothing
])
{{-- A window of time as the skyline of the house: what came stands up, what failed hangs below. An hour nobody wrote down is a gap. The same figures stand in the table under it. --}}
@php
    $window = new \App\Services\Monitoring\Support\WindowInPlaces(range: $range);
    $values = $window->sums(points: $points, field: $field);
    $backs = $back ? $window->sums(points: $points, field: $back) : [];
    $hasAny = array_filter($values, fn ($value) => $value !== null) !== [];
    $names = $window->names();
@endphp
@if ($hasAny)
    <div {{ $attributes->merge(['class' => 'k-mr-sky']) }}>
        <div class="k-mr-sky__field" data-mon-chart="{{ json_encode($names + ['values' => $values, 'back' => $backs, 'words' => \App\Services\Monitoring\InWords::range(range: $range), 'name' => $name, 'backName' => $backName], JSON_UNESCAPED_UNICODE) }}" role="img" aria-label="{{ $name }}"></div>
        <details class="k-mr-says k-mr-says--figures">
            <summary>{{ translate('the_same_figures_as_a_table') }}</summary>
            <table class="k-mr-table">
                <thead><tr><th>{{ translate('time') }}</th><th>{{ $name }}</th>@if ($back)<th>{{ $backName }}</th>@endif</tr></thead>
                <tbody>
                @foreach ($values as $place => $value)
                    @continue($value === null)
                    <tr><td>{{ $names['longLabels'][$place] }}</td><td><span class="k-num">{{ number_format($value) }}</span></td>@if ($back)<td><span class="k-num">{{ number_format($backs[$place] ?? 0) }}</span></td>@endif</tr>
                @endforeach
                </tbody>
            </table>
        </details>
    </div>
@else
    {{-- Nobody wrote anything down: the places stand empty on their line, and the next longer time is one press away. --}}
    @php $wider = ['live' => '24h', '15m' => '24h', '1h' => '24h', '6h' => '24h', '24h' => '7d', '7d' => '30d', '30d' => '90d'][$range] ?? null; @endphp
    <div {{ $attributes->merge(['class' => 'k-mr-sky is-empty']) }}>
        <div class="k-mr-sky__none">
            <p>@if ($empty)<b>{{ $empty }}</b>@endif<span>{{ \App\Services\Monitoring\InWords::missing(state: $state) }}</span></p>
            @if ($wider)<a class="k-btn k-btn--secondary" href="{{ request()->fullUrlWithQuery(['range' => $wider]) }}">{{ strtr(translate('look_at_the_last_:time'), [':time' => \App\Services\Monitoring\InWords::range(range: $wider)]) }}</a>@endif
        </div>
        <div class="k-mr-sky__places" aria-hidden="true" style="--k-places: {{ count($values) }}"></div>
        <div class="k-mr-sky__ends" aria-hidden="true"><span>{{ $names['marks'][0] }}</span><span>{{ end($names['marks']) }}</span></div>
    </div>
@endif
