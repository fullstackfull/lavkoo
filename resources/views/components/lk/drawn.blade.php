@props(['seed' => 0, 'wide' => false])
{{-- What stands where nobody uploaded a picture: a colonnade of niches, and in the lit one a thing of the house. Never twice the same beside each other: `seed` is the number of the thing it stands for. `wide` for a
     strip across the page, whose picture is asked for early. --}}
@php
    $things = ['bottle_full', 'lipstick_chart', 'gift', 'shelf', 'bag_full', 'hourglass'];
    $tone = ['night', 'sand', 'sage'][(intdiv($seed, 6) + $seed) % 3];
@endphp
<x-lk.area name="drawn" />
<span {{ $attributes->class(['lk-drawn', 'is-' . $tone]) }} aria-hidden="true" @if ($tone === 'night') data-lk-scheme="dark" @endif>
    <i class="lk-drawn__niche"></i><i class="lk-drawn__niche"></i><i class="lk-drawn__niche"></i>
    <x-lk.scene :name="$things[$seed % 6]" :height="480" class="lk-drawn__thing" :early="$wide" />
</span>
