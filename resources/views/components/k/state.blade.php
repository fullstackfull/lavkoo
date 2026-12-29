@props(['status'])
{{-- Where one order stands: a round mark whose fill is told apart without its colour, and its word beside it. The apps of the shop draw the same marks. --}}
@php
    $fill = match ($status) {
        'confirmed' => 'confirmed',
        'processing' => 'prepared',
        'out_for_delivery' => 'on-the-road',
        'delivered' => 'delivered',
        'canceled', 'failed', 'returned' => 'gone',
        default => 'waiting',
    };
@endphp
<span {{ $attributes->merge(['class' => 'k-state' . ($fill === 'gone' ? ' is-gone' : '')]) }}><i class="k-mark k-mark--{{ $fill }}" aria-hidden="true"></i><span>{{ $slot }}</span></span>
