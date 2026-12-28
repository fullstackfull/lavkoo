@props(['tone' => 'info'])
{{-- Something to know beside a chapter. tone: info, good, warning, danger. --}}
<div {{ $attributes->merge(['class' => 'k-word' . ($tone === 'info' ? '' : ' k-word--' . $tone)]) }}>
    <x-k.icon :name="['danger' => 'alert', 'warning' => 'alert', 'good' => 'check'][$tone] ?? 'info'" :size="18" />
    <div>{{ $slot }}</div>
</div>
