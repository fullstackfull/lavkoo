@php
    use App\Services\Analytics\Reporting\VisitsAsRivers;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $rivers = VisitsAsRivers::drawn(rows: $data['sources']['rows'] ?? [], bought: $data['bought']);
    $visits = max(1, array_sum(array_column($rivers['springs'], 'visits')));
    $ends = [VisitsAsRivers::ORDERED => translate('ended_with_an_order'), VisitsAsRivers::LOOKED => translate('looked_around'), VisitsAsRivers::LEFT => translate('left_at_the_first_page')];
    $nameOf = static fn (?string $key): string => $key === null ? translate('other_sources') : WordsOfTheVisits::of(dimension: 'source', key: $key);
    $oftenBought = static fn (array $row): float => $row['sessions'] > 0 ? round(100 * min($data['bought'][$row['key']] ?? 0, $row['sessions']) / $row['sessions'], 1) : 0.0;
    $bestSeller = collect($data['sources']['rows'] ?? [])->filter(static fn (array $row): bool => ($data['bought'][$row['key']] ?? 0) > 1)->sortByDesc($oftenBought)->first();
@endphp
<section class="k-pane k-night k-stage k-rivers" aria-label="{{ translate('sources') }}">
    @if ($rivers['springs'])
        <header class="k-rivers__head">
            <p>{{ translate('most_come_from') }}<strong>{{ $nameOf($rivers['springs'][0]['key']) }}</strong></p>
            @if ($bestSeller)<p>{{ translate('buys_most_often') }}<strong>{{ $nameOf((string) $bestSeller['key']) }} <small class="k-num">{{ percentInFigures(figure: $oftenBought($bestSeller)) }}</small></strong></p>@endif
        </header>
        <div class="k-rivers__field" data-k-rivers>
            <ol class="k-rivers__springs">
                @foreach ($rivers['springs'] as $index => $spring)
                    <li style="--k-at: {{ $spring['at'] }}" tabindex="0" data-k-spring="{{ $index }}"><strong><bdi>{{ $nameOf($spring['key']) }}</bdi></strong><span class="k-num">{{ number_format($spring['visits']) }}</span></li>
                @endforeach
            </ol>
            <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true">
                @foreach ($rivers['arms'] as $arm)
                    <path class="is-{{ $arm['mouth'] }}" data-k-spring="{{ $arm['spring'] }}" d="{{ $arm['path'] }}" data-k-tip="{{ $nameOf($rivers['springs'][$arm['spring']]['key']) }}" data-k-tip-note="{{ $ends[$arm['mouth']] }}: {{ number_format($arm['visits']) }}" />
                @endforeach
            </svg>
            <ul class="k-rivers__mouths">
                @foreach ($rivers['mouths'] as $mouth => $end)
                    <li class="is-{{ $mouth }}" style="--k-at: {{ $end['at'] }}"><b class="k-num">{{ percentInFigures(figure: round(100 * $end['visits'] / $visits, 1)) }}</b><span>{{ $ends[$mouth] }}</span><small class="k-num">{{ number_format($end['visits']) }}</small></li>
                @endforeach
            </ul>
        </div>
    @else
        @include('admin-views.analytics.sections._empty', ['state' => $data['sources']['state'] ?? 'no_traffic'])
    @endif
</section>

@include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['sources'], 'title' => translate('sources'), 'label' => translate('source'), 'dimension' => 'source', 'earned' => $data['earned']])

<div class="k-visits__two is-even">
    @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['mediums'], 'title' => translate('how_they_found_us'), 'label' => translate('how_they_found_us'), 'dimension' => 'medium', 'first' => 6, 'showRevenue' => false])
    @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['campaigns'], 'title' => translate('campaigns'), 'label' => translate('campaign'), 'dimension' => 'campaign', 'first' => 6, 'earned' => $data['earned_by_campaign'], 'showEngagement' => false])
</div>
<div class="k-visits__two is-even">
    @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['landing'], 'title' => translate('landing_pages'), 'label' => translate('page'), 'dimension' => 'landing_path', 'first' => 6, 'showRevenue' => false])
    @include('admin-views.analytics.partials._few', ['breakdown' => $data['basis'], 'title' => translate('how_each_visit_was_attributed'), 'dimension' => 'attribution_basis', 'isWhole' => true, 'note' => translate('a_shop_whose_visits_nearly_all_come_straight_to_it_often_loses_the_address_they_came_from')])
</div>
@include('admin-views.analytics.partials._as-far-as-events')
