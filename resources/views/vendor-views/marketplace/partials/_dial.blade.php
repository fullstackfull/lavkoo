{{-- One mark on its dial: the good zone, the zone that is watched, the zone of risk, and the hand. $name, $said, $at and the two ends $watch and $risk (parts of the whole way),
     $falls: less is worse (a rating), $state: '', 'watch' or 'at_risk', $good: where the good zone lies, $line: its line as a figure, $advice: one line how to get better. --}}
@php
    $zones = $falls ? ['at_risk' => [0, $risk], 'watch' => [$risk, $watch], 'good' => [$watch, 1]] : ['good' => [0, $watch], 'watch' => [$watch, $risk], 'at_risk' => [$risk, 1]];
@endphp
<li class="k-dial {{ $state ? 'is-' . $state : '' }}">
    <svg viewBox="0 0 200 112" aria-hidden="true" style="--k-at: {{ round(min(1, max(0, $at)), 4) }}">
        @foreach ($zones as $zone => [$from, $to])
            @if ($to - $from > .02)
                <path class="is-{{ $zone }}" pathLength="100" d="M16 100a84 84 0 0 1 168 0" stroke-dasharray="{{ round(($to - $from) * 100 - ($to < 1 ? 1.6 : 0), 2) }} 200" stroke-dashoffset="{{ round(-$from * 100, 2) }}" />
            @endif
        @endforeach
        <g class="k-dial__hand"><path d="M100 28 103.200 100a3.200 3.200 0 0 1-6.400 0z" /></g>
        <circle cx="100" cy="100" r="7.500" />
    </svg>
    <p class="k-dial__said k-num">{{ $said }}</p>
    <h3>{{ $name }}</h3>
    <p class="k-dial__good">{{ $good }}@if ($line !== null) <span class="k-num">{{ $line }}</span>@endif</p>
    @if ($state)
        <p class="k-dial__advice">{{ $advice }}</p>
    @endif
</li>
