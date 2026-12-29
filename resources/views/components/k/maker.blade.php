@props([
    'open' => false,    // it is asked for already: nothing is there yet, or what was sent came back with a word
])
{{-- What makes a new one stands folded at the head of the list and unfolds where it is: any [data-k-make] opens it, and so does #new in the address. --}}
<div {{ $attributes->merge(['class' => 'k-maker' . ($open ? ' is-open' : '')]) }} id="k-maker" data-k-maker>
    <div class="k-maker__inside">{{ $slot }}</div>
</div>
