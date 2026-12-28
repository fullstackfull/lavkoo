{{-- The shop in figures, on a shelf beside each other. Every number is a real count unless the merchant typed one, and they count up once when they come into sight. --}}
@php
    $stats = $__resolver->storeStats();
    $statBlocks = $rawBlocks;
    $statsDark = ($s['style'] ?? 'boxed') === 'dark';
    $countUp = (bool) ($s['animate'] ?? true);
@endphp
@if (count($statBlocks))
    @include('theme-sections.partials.heading')
    <div class="ml-grid ml-stats {{ $statsDark ? 'ml-usp-dark' : '' }}" @if ($statsDark) data-lk-scheme="dark" @endif>
        @foreach ($statBlocks as $statBlock)
            @php
                $stat = $statBlock['settings'] ?? [];
                $statSource = $stat['source'] ?? 'products';
                $statValue = $statSource === 'custom'
                    ? ($stat['value'] ?? '')
                    : ($stats[$statSource] ?? 0);
            @endphp
            <div class="ml-stat ml-reveal" data-delay="{{ $loop->index % 6 }}">
                <span class="ml-stat__icon">@include('theme-sections.partials.usp-icon', ['icon' => $stat['icon'] ?? 'shipping'])</span>
                <b>@if (is_numeric($statValue))<span @if ($countUp) data-lk-count @endif>{{ number_format((int) $statValue) }}</span>@else{{ $statValue }}@endif{{ $stat['suffix'] ?? '' }}</b>
                <span class="ml-stat__label">{{ $stat['label'] ?? '' }}</span>
            </div>
        @endforeach
    </div>
@endif
