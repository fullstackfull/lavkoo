@props([
    'items',        // the names of the steps in their order
    'at' => 0,      // the place of the one that is being done; all of them are done when it is past the last
])
{{-- A piece of work that is done in this order and no other. --}}
<ol {{ $attributes->merge(['class' => 'k-steps']) }}>
    @foreach (array_values($items) as $place => $name)
        <li class="{{ $place < $at ? 'is-done' : ($place === $at ? 'is-now' : '') }}" @if ($place === $at) aria-current="step" @endif>{{ $name }}</li>
    @endforeach
</ol>
