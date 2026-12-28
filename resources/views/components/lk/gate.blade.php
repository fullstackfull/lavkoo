@props(['object' => null])
{{-- The gate of the garden, as the app draws it. `--open` (0 shut, 1 wide open) turns its leaves and lets the light out; `--u` is the size of one of its units. It stands with its foot on the lower edge of what it lies in. --}}
@php
    $heads = [];
    foreach ([25, 34, 28, 38, 30, 36, 26, 40, 32, 28, 38, 31, 36, 27, 40, 33] as $place => $radius) {
        $heads[] = [84 + $place * 41, $radius];
    }
@endphp
<div {{ $attributes->class(['lk-gate']) }} aria-hidden="true">
    <span class="lk-gate__glow"></span>
    <svg class="lk-gate__land" viewBox="-720 -260 1440 296" fill="none">
        <path class="lk-gate__hill" opacity=".5" d="M-720 -96C-420 -190 -180 -176 40 -128S480 -190 720 -112V36H-720Z" />
        <path class="lk-gate__hill" opacity=".62" d="M-720 -34C-380 -92 -60 -70 160 -58S520 -96 720 -44V36H-720Z" />
        @foreach ([-1, 1] as $side)
            @foreach ($heads as [$away, $radius])
                <circle class="lk-gate__dark" cx="{{ $side * $away }}" cy="{{ -$radius * .5 }}" r="{{ $radius }}" />
                @if ($away < 250)
                    <path class="lk-gate__lit" opacity="{{ round(1 - $away / 260, 2) }}" d="M{{ $side * $away }} {{ -$radius * 1.5 + .8 }}A{{ $radius - .8 }} {{ $radius - .8 }} 0 0 {{ $side < 0 ? 1 : 0 }} {{ $side * $away - $side * ($radius - .8) }} {{ -$radius * .5 }}" />
                @endif
            @endforeach
        @endforeach
        <rect class="lk-gate__ground" x="-720" width="1440" height="36" />
    </svg>
    <span class="lk-gate__path"></span>
    <svg class="lk-gate__wall" viewBox="-74 -186 148 186" fill="none"><path d="M-72 0V-112A72 72 0 0 1 72 -112V0Z" /></svg>
    <span class="lk-gate__through"></span>
    @foreach (['is-start', 'is-end'] as $leaf)
        <svg class="lk-gate__leaf {{ $leaf }}" viewBox="0 -172 60 172" fill="none">
            <path class="lk-gate__pane" d="M0 0H60V-172A60 60 0 0 0 0 -112Z" /><path class="lk-gate__board" d="M0 0H60V-51.6H0Z" />
            <path d="M15 -51.6V-151.7M30 -51.6V-164M45 -51.6V-170.1M0 -51.6H60" stroke-width="1.8" /><path d="M1.2 -1.2H58.8V-170.8A58.8 58.8 0 0 0 1.2 -112Z" stroke-width="2.4" /><circle cx="51" cy="-67.6" r="5" stroke-width="2.2" />
        </svg>
    @endforeach
    @if ($object)<x-lk.scene :name="$object" :height="128" class="lk-gate__object" early />@endif
</div>
