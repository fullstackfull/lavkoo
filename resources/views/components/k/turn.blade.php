@props([
    'id',
    'choice' => false,    // one of several is chosen, nothing is switched
])
{{-- What a press on a switch is about to do, drawn before it is answered: the lamp of the panel lights up or goes out. The script that asks writes data-k-turn ("on" or "off"). --}}
<div {{ $attributes->merge(['class' => 'k-turn k-night', 'data-k-turn' => 'on']) }} id="{{ $id }}" @if ($choice) data-k-choice @endif aria-hidden="true"><i class="k-turn__lamp"></i></div>
