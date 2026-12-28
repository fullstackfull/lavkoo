{{-- What a purse holds, as three waters in one jar: $free may be taken out, $held waits for its day, $away is on its way out. --}}
@php
    $parts = array_map(static fn (mixed $part): float => max(0.0, (float) $part), [$free, $away, $held]);
    $all = array_sum($parts);
    $isEmpty = $all <= 0;
    $rise = 92;
@endphp
<svg class="k-jar" viewBox="0 0 96 124" aria-hidden="true">
    <defs>
        <clipPath id="k-jar-{{ $key }}"><path d="M17 31h62c8 5 11 12 11 21v52c0 9-6 15-15 15H21c-9 0-15-6-15-15V52c0-9 3-16 11-21Z"/></clipPath>
        <pattern id="k-jar-held-{{ $key }}" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(-45)"><rect class="k-jar__held-ground" width="7" height="7"/><rect class="k-jar__held-line" width="2" height="7"/></pattern>
    </defs>
    <g clip-path="url(#k-jar-{{ $key }})">
        @unless ($isEmpty)
            @php $top = 119; @endphp
            @foreach (['is-free', 'is-away', 'is-held'] as $index => $part)
                @continue($parts[$index] <= 0)
                @php $tall = max(5, round($parts[$index] / $all * ($rise - 14), 1)); $top -= $tall; @endphp
                <rect class="k-jar__part {{ $part }}" x="0" y="{{ $top }}" width="96" height="{{ $tall + .5 }}" @if ($part === 'is-held') fill="url(#k-jar-held-{{ $key }})" @endif/>
            @endforeach
            <rect class="k-jar__face" x="0" y="{{ $top }}" width="96" height="1.6"/>
        @endunless
    </g>
    <path class="k-jar__glass" d="M17 31h62c8 5 11 12 11 21v52c0 9-6 15-15 15H21c-9 0-15-6-15-15V52c0-9 3-16 11-21Z"/>
    <path class="k-jar__shine" d="M15 58v38"/>
    <path class="k-jar__lid" d="M14 13a4 4 0 0 1 4-4h60a4 4 0 0 1 4 4v14a3 3 0 0 1-3 3H17a3 3 0 0 1-3-3Z"/>
</svg>
