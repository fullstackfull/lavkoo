@props(['shape' => 'wide', 'stations' => 5, 'reached' => 0, 'left' => false])
{{-- The road of an order through the garden at night (App\Services\Theme\GardenRoad): the shop far away, a lamp at each station, the walker, the door. It is a picture only; the words of the stations stand beside it
     in the page, for whoever sees it and whoever hears it. --}}
@php
    $road = (new \App\Services\Theme\GardenRoad(shape: $shape, stations: (int) $stations, reached: (int) $reached, left: (bool) $left))->drawn();
    $own = 'lkg' . substr(md5($shape . $stations . $reached . (int) $left), 0, 6);
@endphp
<svg {{ $attributes->class(['lk-garden', "is-{$shape}"]) }} viewBox="0 0 {{ $road['width'] }} {{ $road['height'] }}" width="{{ $road['width'] }}" height="{{ $road['height'] }}" aria-hidden="true" focusable="false">
    <defs>
        <radialGradient id="{{ $own }}g"><stop class="lk-garden__shine" offset="0" stop-opacity=".62" /><stop class="lk-garden__shine" offset=".34" stop-opacity=".2" /><stop class="lk-garden__shine" offset="1" stop-opacity="0" /></radialGradient>
        <linearGradient id="{{ $own }}w" gradientUnits="userSpaceOnUse" x1="{{ $shape === 'tall' ? 0 : $road['width'] }}" y1="{{ $shape === 'tall' ? 66 : 0 }}" x2="0" y2="{{ $shape === 'tall' ? $road['height'] : 0 }}"><stop class="lk-garden__way" offset="0" stop-opacity=".2" /><stop class="lk-garden__way" offset="1" stop-opacity=".46" /></linearGradient>
        @if ($shape === 'low')<linearGradient id="{{ $own }}h"><stop offset=".3" stop-color="#010A07" stop-opacity=".24" /><stop offset="1" stop-color="#010A07" stop-opacity="0" /></linearGradient>@endif
    </defs>
    @if ($road['moon'])
        <g transform="translate({{ implode(' ', $road['moon']) }})"><circle r="74" fill="url(#{{ $own }}g)" /><path class="lk-garden__light" d="M-9.5 11.6A15 15 0 1 0 5.4 -14 12.5 12.5 0 1 1 -9.5 11.6Z" transform="rotate(150)" /></g>
    @endif
    @foreach ($road['hills'] as $hill)<path class="lk-garden__hill" d="{{ $hill }}" @if ($shape === 'low') style="fill:url(#{{ $own }}h)" @endif />@endforeach
    <path d="{{ $road['road'] }}" fill="url(#{{ $own }}w)" />
    @if ($road['behind'])<path class="lk-garden__light lk-garden__walked" d="{{ $road['behind'] }}" />@endif
    <g class="lk-garden__shop" transform="translate({{ implode(' ', $road['far']) }})@if ($shape === 'low') scale(.8)@endif"><path d="M-20 0v-17a20 17 0 0 1 40 0V0Z" /><path class="lk-garden__light" d="M-6 0v-10a6 6 0 0 1 12 0V0ZM-15-8h5v-6h-5ZM10-8h5v-6h-5Z" /></g>
    @foreach ($road['lamps'] as $lamp)
        <g class="lk-garden__lamp{{ $lamp['lit'] ? ' is-lit' : '' }}" transform="translate({{ $lamp['x'] }} {{ $lamp['y'] }}) scale({{ $lamp['near'] }})">
            @if ($lamp['lit'])<circle cy="-41" r="42" fill="url(#{{ $own }}g)" /><ellipse rx="26" ry="5" fill="url(#{{ $own }}g)" />@endif
            <path d="M0 0v-31M-10-32h20M-6 0h12" /><path class="lk-garden__glass" d="M-7-32v-11a7 7 0 0 1 14 0v11Z" />
        </g>
    @endforeach
    <g class="lk-garden__door{{ $road['door']['lit'] ? ' is-lit' : '' }}" transform="translate({{ $road['door']['x'] }} {{ $road['door']['y'] }}) scale({{ $road['door']['near'] }})">
        @if ($road['door']['lit'])<circle cy="-36" r="92" fill="url(#{{ $own }}g)" /><path class="lk-garden__fall" d="M-15 0h30l-14 34h-62Z" />@endif
        <path class="lk-garden__wall" d="M-30 0v-46a30 30 0 0 1 60 0V0Z" /><path class="lk-garden__leaf" d="M-15 0v-36a15 15 0 0 1 30 0V0Z" /><path d="M9-26v6" />
    </g>
    @if ($road['walker'])<g class="lk-garden__walker" transform="translate({{ round($road['walker'][0], 1) }} {{ round($road['walker'][1], 1) }})"><circle r="{{ $shape === 'low' ? 26 : 46 }}" fill="url(#{{ $own }}g)" /><circle class="lk-garden__light" r="{{ $shape === 'low' ? 6 : 10 }}" /><circle class="lk-garden__eye" r="{{ $shape === 'low' ? 2.8 : 5 }}" /></g>@endif
    @foreach ($road['stones'] as $stone)<circle class="lk-garden__stone" cx="{{ $stone['x'] }}" cy="{{ $stone['y'] }}" r="{{ $stone['r'] }}" />@endforeach
    @if ($road['end'])<circle class="lk-garden__end" cx="{{ $road['end'][0] }}" cy="{{ $road['end'][1] }}" r="{{ $shape === 'low' ? 6 : 9 }}" />@endif
</svg>
