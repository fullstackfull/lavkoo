{{-- The ways through the shop as threads: as thick as many visits walked them, from page to page in the order they were opened, and frayed where the visit ended. $all: WaysThroughTheShop::of() --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $ways = $all['ways'] ?? [];
    $most = max(1, ...array_column($ways, 'visits') ?: [1]);
    $longest = max(1, ...array_map(static fn (array $way): int => count($way['steps']), $ways) ?: [1]);
@endphp
<section class="k-pane k-night k-stage k-threads" style="--k-steps: {{ max(3, $longest) }}" aria-label="{{ translate('which_ways_do_they_walk') }}">
    @if ($ways === [])
        @include('admin-views.analytics.sections._empty', ['state' => 'no_traffic'])
    @else
        <header class="k-threads__head">
            <p>{{ translate('walked_most_often') }}<strong>@foreach ($ways[0]['steps'] as $step)@if (!$loop->first)<x-k.icon name="chevron-end" :size="20" :directional="true" />@endif<bdi>{{ WordsOfTheVisits::ofKindOfPage($step) }}</bdi>@endforeach</strong></p>
            @if (count($ways[0]['steps']) === 1)<p class="k-threads__and">{{ translate('and_nothing_after_it') }}</p>@endif
        </header>
        <ol>
            @foreach ($ways as $way)
                <li style="--k-thick: {{ round(2 + 12 * $way['visits'] / $most, 1) }}px">
                    <p><b class="k-num">{{ percentInFigures(figure: $way['share']) }}</b><small>{{ translate('visits') }}: <span class="k-num">{{ number_format($way['visits']) }}</span></small></p>
                    <ol @class(['k-threads__way', 'is-ordered' => last($way['steps']) === 'ordered'])>
                        @foreach ($way['steps'] as $step)
                            <li><span class="k-threads__knot"><x-k.icon :name="WordsOfTheVisits::PAGE_ICONS[$step]" :size="18" /></span><span>{{ WordsOfTheVisits::ofKindOfPage($step) }}</span></li>
                        @endforeach
                    </ol>
                </li>
            @endforeach
        </ol>
        <p class="k-legend"><span><i class="k-threads__left" aria-hidden="true"></i>{{ translate('the_visit_ended_there') }}</span></p>
        <p class="k-note">{{ translate('read_from_the_newest_visits') }}: {{ number_format($all['visits']) }}</p>
    @endif
</section>
