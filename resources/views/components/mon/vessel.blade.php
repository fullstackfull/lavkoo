@props([
    'name',
    'pct' => null,          // how full, or null when nobody measured it
    'warning' => null,
    'critical' => null,
    'state' => 'no_data',   // why there is no figure
])
{{-- A vessel as full as the reading says, with the two lines it should stay under. An unmeasured vessel is an empty outline, not an empty vessel. --}}
@php $tone = match (true) { $pct === null => null, $critical !== null && $pct >= $critical => 'bad', $warning !== null && $pct >= $warning => 'warn', default => 'well' }; @endphp
<article {{ $attributes->merge(['class' => 'k-vessel']) }} data-tone="{{ $tone ?? 'none' }}" style="--k-full: {{ min(100, max(0, $pct ?? 0)) }}%">
    <div class="k-vessel__glass" role="img" aria-label="{{ $name }}: {{ $pct === null ? \App\Services\Monitoring\InWords::missing(state: $state) : \App\Services\Monitoring\InWords::share(percent: $pct) }}">
        <span class="k-vessel__in"></span>
        @foreach (['is-warning' => $warning, 'is-critical' => $critical] as $kind => $limit)
            @if ($limit !== null)<span class="k-vessel__limit {{ $kind }}" style="--k-at: {{ $limit }}%"><i>{{ \App\Services\Monitoring\InWords::share(percent: $limit) }}</i></span>@endif
        @endforeach
    </div>
    <div class="k-vessel__said">
        <h2>{{ $name }}</h2>
        @if ($pct === null)
            <p>{{ \App\Services\Monitoring\InWords::missing(state: $state) }}</p>
        @else
            <p class="k-vessel__figure"><b class="k-num">{{ \App\Services\Monitoring\InWords::share(percent: round($pct, 1)) }}</b></p>
        @endif
        {{ $slot }}
    </div>
</article>
