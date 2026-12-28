@props(['kind' => 'quiet', 'icon' => null, 'href' => null, 'label' => null, 'small' => false, 'wide' => false, 'directional' => false, 'type' => 'button'])
{{-- kind: main (the lamp, one to a view) | quiet | line | text | back (takes something away) | round (glass, an icon and a `label`). It says itself that it waits and that it is done: lk.waits(button), lk.done(button),
     or `data-lk-waits` on its form. --}}
@php($tag = $href === null ? 'button' : 'a')
<{{ $tag }} @if ($href === null) type="{{ $type }}" @else href="{{ $href }}" @endif @if ($label) aria-label="{{ $label }}" data-lk-tip="{{ $label }}" @endif
    {{ $attributes->class(['lk-btn', "is-{$kind}", 'is-small' => $small, 'is-wide' => $wide]) }}>@if ($icon)<x-lk.icon :name="$icon" :directional="$directional" />@endif{{ $slot }}</{{ $tag }}>
