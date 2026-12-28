@props(['label', 'for' => null, 'hint' => null, 'error' => null, 'icon' => null, 'needed' => false, 'free' => false])
{{-- The frame of a field; the field itself stays in the page as it is, with its name, its id and its rules. A list goes into <x-lk.select>. `free` writes "optional". --}}
<div {{ $attributes->class(['lk-field']) }}>
    <label class="lk-field__label" @if ($for) for="{{ $for }}" @endif>{{ $label }}@if ($needed)<span class="lk-field__need" aria-hidden="true">*</span>@endif @if ($free)<span class="lk-field__free">{{ translate('optional') }}</span>@endif</label>
    <div class="lk-field__box">@if ($icon)<x-lk.icon :name="$icon" />@endif{{ $slot }}</div>
    @if ($hint)<small class="lk-field__hint">{{ $hint }}</small>@endif
    @if ($error)<span class="lk-field__wrong" role="alert">{{ $error }}</span>@endif
</div>
