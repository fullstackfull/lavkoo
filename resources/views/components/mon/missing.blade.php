@props([
    'state' => 'no_data',   // the state of a Metric, or of a part of a panel
    'title' => null,        // what is not there, when it is more than the state says
    'note' => null,         // what the server said, in its own words
    'remedy' => null,       // what a person can do about it
    'source' => null,
])
{{-- What is not measured says so, and why; it is never a zero. A title already says that nothing is there; only another reason
     is said under it. What the server itself says and the way to repair it stand in the fold. --}}
@php $because = \App\Services\Monitoring\InWords::missing(state: $state); @endphp
<div {{ $attributes->merge(['class' => 'k-mr-missing']) }} data-state="{{ $state }}">
    <span class="k-mr-missing__arch" aria-hidden="true"><x-k.icon :name="match ($state) { 'failed', 'collector_offline', 'stale' => 'alert', 'not_configured' => 'plug', 'permission_denied' => 'lock', default => 'moon' }" :size="20" /></span>
    <div>
        <p class="k-mr-missing__title">{{ $title ?? $because }}</p>
        @if ($title && $state !== 'no_data')<p class="k-mr-missing__because">{{ $because }}</p>@endif
        {{ $slot }}
        <x-mon.server-says :note="$note" :remedy="$remedy" :source="$source" />
    </div>
</div>
