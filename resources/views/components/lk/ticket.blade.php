@props(['quiet' => false])
{{-- A paper one tears: what it gives in the default slot, the part torn off (a code, a button) in `stub`. --}}
<div {{ $attributes->class(['lk-ticket', 'is-quiet' => $quiet]) }}><div class="lk-ticket__said">{{ $slot }}</div><div class="lk-ticket__stub">{{ $stub ?? '' }}</div></div>
