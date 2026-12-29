@props(['label', 'for' => null, 'required' => false, 'hint' => null, 'kind' => null])
{{-- One setting on one line: what it is at the start, its answer (the slot) at the end. kind: switch (the answer is small), whole (it needs the width), middle (both are one line high). --}}
<div {{ $attributes->merge(['class' => 'k-line form-group' . ($kind ? ' k-line--' . $kind : '')]) }}>
    <div class="k-line__ask">
        <{{ $for ? 'label' : 'span' }} class="k-line__name" @if ($for) for="{{ $for }}" @endif>{{ $label }}@if ($required) <span class="k-line__must" aria-hidden="true">*</span>@endif</{{ $for ? 'label' : 'span' }}>
        @if ($hint)<p class="k-line__hint">{{ $hint }}</p>@endif
        {{ $ask ?? '' }}
    </div>
    <div class="k-line__answer">{{ $slot }}</div>
</div>
