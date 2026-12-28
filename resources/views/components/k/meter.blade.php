@props([
    'value',            // how much is used, a number
    'of' => null,       // the limit, a number; null when there is none
    'said' => null,     // how it is written, when it is more than the number
    'near' => 80,       // from which share on it is nearly used up
])
{{-- How much of a limit is used: the figure, and the level under it. Without a limit there is a figure and no level. --}}
@php
    $part = $of ? min(100, max(0, $value / $of * 100)) : null;
@endphp
<span {{ $attributes->merge(['class' => 'k-meter' . ($part === null || $part <= 0 ? ' is-empty' : ($part >= 100 ? ' is-over' : ($part >= $near ? ' is-near' : '')))]) }}>
    <span class="k-meter__said"><b class="k-num">{{ $said ?? number_format($value) }}</b>@if ($of !== null)<span>{{ translate('of') }} <span class="k-num">{{ number_format($of) }}</span></span>@endif</span>
    @if ($part !== null)<i class="k-meter__bar" style="--k-part:{{ round($part, 1) }}" aria-hidden="true"></i>@endif
</span>
