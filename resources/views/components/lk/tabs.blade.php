@props(['label' => null])
{{-- A row of links or buttons with one lit pill that travels to the chosen one (`active`, `aria-selected` or `aria-current`, whichever the page already says). --}}
<div {{ $attributes->class(['lk-line-of-tabs']) }} data-lk-pill @if ($label) aria-label="{{ $label }}" @endif>{{ $slot }}</div>
