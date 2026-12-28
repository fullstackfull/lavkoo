@props(['label' => null])
{{-- On or off, at once. The raw checkbox stands in the slot. --}}
<label {{ $attributes->class(['lk-switch']) }}>{{ $slot }}<span class="lk-switch__way" aria-hidden="true"></span>@if ($label)<span>{{ $label }}</span>@endif</label>
