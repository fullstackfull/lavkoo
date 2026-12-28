@props([
    'metrics',          // name => App\Services\Monitoring\Metric; what a sentence or a drawing of the page already says is left out by the page
    'tones' => [],      // name => warn | bad
])
{{-- Readings one under the other, in as many columns as fit. --}}
<div {{ $attributes->merge(['class' => 'k-mr-readings']) }}>
    @foreach ($metrics as $name => $metric)
        @include('admin-views.monitoring.partials._metric', ['metric' => $metric, 'label' => \App\Services\Monitoring\ReadingNames::of(name: $name), 'tone' => $tones[$name] ?? null])
    @endforeach
    {{ $slot }}
</div>
