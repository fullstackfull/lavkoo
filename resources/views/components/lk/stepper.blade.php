@props(['label' => null])
{{-- How many: less, the raw field, more, each as the page needs them. Buttons with `data-lk-step="-1|1"` count by themselves between the min and max of the field and tell it with a change. --}}
<div {{ $attributes->class(['lk-stepper']) }} role="group" @if ($label) aria-label="{{ $label }}" @endif>{{ $slot }}</div>
