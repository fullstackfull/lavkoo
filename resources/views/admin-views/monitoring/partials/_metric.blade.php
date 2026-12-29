{{--
    One reading on one line: what it is, and what it says. A press on it opens where the figure comes from, what the server noted about it and,
    where nothing could be read, what has to be done. A reading that failed never falls back to a zero.

    Expects: $metric (App\Services\Monitoring\Metric), $label, and optionally $hint and $tone (warn | bad); a page's own $tone that is no word is left alone.
--}}
@php
    use App\Services\Monitoring\InWords;

    $isRead = $metric?->isOk() ?? false;
    [$figure, $unit] = $isRead ? InWords::reading(metric: $metric) : [InWords::missing(state: $metric?->state), null];
@endphp
<details class="k-mr-reading {{ $isRead ? '' : 'is-missing' }}" @if (is_string($tone ?? null)) data-tone="{{ $tone }}" @endif>
    <summary>
        <span class="k-mr-reading__name">{{ $label }}</span>
        @if ($isRead)
            <span class="k-mr-reading__is"><b class="{{ is_numeric($metric->value) ? 'k-num' : '' }}" dir="auto">{{ \Illuminate\Support\Str::limit($figure, 60) }}</b>@if ($unit)<i>{{ $unit }}</i>@endif</span>
        @else
            <span class="k-mr-reading__is">{{ $figure }}</span>
        @endif
    </summary>
    <div class="k-mr-reading__more">
        @isset($hint)<p>{{ $hint }}</p>@endisset
        @if ($metric?->remedy)<p class="k-mr-says__how">{{ \App\Services\Monitoring\RemedyInWords::of(remedy: $metric->remedy) }}</p>@endif
        <div dir="ltr" lang="en">
            @if ($metric?->note)<p>{{ $metric->note }}</p>@endif
            @if ($metric?->remedy)<p class="k-mr-says__do">{{ $metric->remedy }}</p>@endif
            <small>{{ $metric?->source ?? 'not measured' }}</small>
        </div>
    </div>
</details>
