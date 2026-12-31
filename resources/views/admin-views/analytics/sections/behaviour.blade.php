{{-- The pages of the shop as a floor seen from above at night: a room is as large as how often its page was opened, the light in it is how many visits were there, and a door is where they came in. Pages are
     kept by their kind, so /product/{slug} is one room and not ten thousand; the products have a page of their own. --}}
@php
    use App\Services\Analytics\Reporting\FloorPlan;
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $pages = collect($data['pages']['rows'] ?? [])->where('pageviews', '>', 0)->sortByDesc('pageviews')->values();
    $rooms = $pages->take(9);
    $rest = (int) $pages->skip(9)->sum('pageviews');
    $sizes = [...$rooms->pluck('pageviews')->all(), ...($rest > 0 ? [$rest] : [])];
    rsort($sizes);
    $doors = collect($data['landing']['rows'] ?? [])->pluck('sessions', 'key');
    $most = max(1, (int) $rooms->max('sessions'));
    $all = max(1, (int) $doors->sum());
    $isRest = false;
@endphp
<section class="k-pane k-night k-stage k-floor" aria-label="{{ translate('pages') }}">
    @if ($rooms->isEmpty())
        @include('admin-views.analytics.sections._empty', ['state' => $data['pages']['state'] ?? 'no_traffic'])
    @else
        <header class="k-floor__head">
            <p>{{ translate('opened_most_often') }}<strong>{{ WordsOfTheVisits::of(dimension: 'path', key: (string) $rooms[0]['key']) }} <small>{{ translate('times') }}: <span class="k-num">{{ number_format($rooms[0]['pageviews']) }}</span></small></strong></p>
            @if ($doors->isNotEmpty())<p>{{ translate('most_come_in_by') }}<strong>{{ WordsOfTheVisits::of(dimension: 'landing_path', key: (string) $doors->sortDesc()->keys()->first()) }} <small class="k-num">{{ percentInFigures(figure: round(100 * $doors->max() / $all, 1)) }}</small></strong></p>@endif
        </header>
        <ol class="k-floor__plan">
            @foreach (FloorPlan::of(sizes: $sizes, wide: 2.6) as $index => $place)
                @php
                    $isRest = !$isRest && $rest > 0 && $sizes[$index] === $rest && ($rooms[$index]['pageviews'] ?? null) !== $rest;
                    $room = $isRest ? null : $rooms->shift();
                    $door = $room ? (int) ($doors[$room['key']] ?? 0) : 0;
                    $name = $room ? WordsOfTheVisits::of(dimension: 'path', key: (string) $room['key']) : translate('other_pages');
                @endphp
                <li @class(['k-floor__room', 'is-small' => $place['w'] < 13 || $place['h'] < 24, 'has-a-door' => $door > 0]) style="--x: {{ $place['x'] }}%; --y: {{ $place['y'] }}%; --w: {{ $place['w'] }}%; --h: {{ $place['h'] }}%; --k-light: {{ round(($room['sessions'] ?? 0) / $most, 3) }}"
                    data-k-tip="{{ $name }}" data-k-tip-note="{{ translate('times_opened') }}: {{ number_format($sizes[$index]) }}@if ($room){{ "\n" }}{{ translate('visits') }}: {{ number_format($room['sessions']) }}@endif">
                    <strong><bdi>{{ $name }}</bdi></strong>
                    <b class="k-num">{{ number_format($sizes[$index]) }}</b>
                    @if ($door > 0)<span class="k-floor__door"><i aria-hidden="true"></i><span>{{ translate('came_in_here') }}: <span class="k-num">{{ number_format($door) }}</span></span></span>@endif
                </li>
            @endforeach
        </ol>
        <p class="k-legend k-floor__key"><span><i class="is-lit" aria-hidden="true"></i>{{ translate('the_brighter_the_more_visits_were_there') }}</span><span><i class="is-door" aria-hidden="true"></i>{{ translate('came_in_here') }}</span></p>
    @endif
</section>
<div class="k-visits__two is-even">
    @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['pages'], 'title' => translate('pages'), 'label' => translate('page'), 'dimension' => 'path', 'counts' => 'pageviews', 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false])
    @include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['landing'], 'title' => translate('landing_pages'), 'label' => translate('page'), 'dimension' => 'landing_path', 'showRevenue' => false])
</div>
