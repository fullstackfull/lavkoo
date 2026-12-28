@props(['seed' => 0, 'wide' => false])
{{-- What stands where nobody uploaded a picture: a small drawing of the house, never twice the same beside each other. `seed` is the number of the thing it stands for; `wide` for a strip across the page. --}}
@php
    $motif = $seed % 4;
    $tone = ['night', 'sand', 'sage'][(intdiv($seed, 4) + $seed) % 3];
@endphp
<x-lk.area name="drawn" />
<svg {{ $attributes->class(['lk-drawn', 'is-' . $tone]) }} viewBox="{{ $wide ? '-340 92 1480 408' : '0 0 800 500' }}" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false" @if ($tone === 'night') data-lk-scheme="dark" @endif @if ($seed % 2) style="transform: scaleX(-1)" @endif>
    <rect class="is-ground" x="-700" width="2200" height="500"/>
    <circle cx="560" cy="150" r="190" class="is-light" opacity=".16"/><circle cx="560" cy="150" r="92" class="is-light" opacity=".5"/>
    <path d="M-700 300C-480 370 -200 366 0 330S250 280 380 318 660 370 800 290 1300 260 1500 330V500H-700Z" class="is-far"/><path d="M-700 392C-460 430 -190 430 0 400S330 380 470 398 690 410 800 372 1280 350 1500 400V500H-700Z" class="is-near"/>
    <g fill="none" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
        @if ($motif === 0)
            <path d="M296 436V232a104 104 0 0 1 208 0V436M320 436V236a80 80 0 0 1 160 0V436M400 158V436M250 436H550"/><circle cx="386" cy="318" r="9"/><circle cx="414" cy="318" r="9"/>
        @elseif ($motif === 1)
            <path d="M280 436V262q0-34 36-38h28q36 4 36 38V436ZM308 222V176h44v46M322 176v-24h16v24M424 436V348q0-20 20-20h84q20 0 20 20v88ZM432 328v-34h108v34M230 436H600M280 322H380"/>
        @elseif ($motif === 2)
            <path d="M286 446C330 350 410 270 540 200"/>
            @foreach ([[318, 392, -8], [352, 344, 70], [386, 306, -22], [430, 268, 58], [468, 240, -32], [512, 214, 40]] as [$x, $y, $turn])<path d="M0 0C14-34 56-46 92-34 78 2 38 16 0 0Z" transform="translate({{ $x }} {{ $y }}) rotate({{ $turn }})"/>@endforeach
        @else
            <circle cx="338" cy="292" r="96"/><circle cx="462" cy="292" r="96"/><circle cx="338" cy="292" r="74"/><circle cx="462" cy="292" r="74"/>
        @endif
    </g>
</svg>
