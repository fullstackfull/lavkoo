{{--
    Live: is the shop alive this minute? The minutes of the window beat as a heart does, high when many asked, with a mark under a minute in which
    something broke. A line that lies flat because nobody writes it down is broken, not calm: no traffic and no measurement are different facts.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;
    use App\Services\Monitoring\Support\Clock;

    ['window' => $window, 'collection' => $collection, 'rate' => $rate, 'traffic' => $traffic, 'visitors' => $visitors, 'statuses' => $statuses, 'routes' => $routes] = $panel;
    $isOk = fn (array $part): bool => ($part['state'] ?? null) === 'ok';
    $count = $isOk($traffic) ? $traffic : ($isOk($rate) ? $rate : null);
    $isQuiet = $count === null && ($traffic['state'] ?? null) === 'no_data';
    $points = array_values($panel['timeline']['points'] ?? []);
    $most = max(1, (int) collect($points)->max('hits'));

    // One beat to a minute, each in a place 60 wide.
    $wide = max(1, count($points)) * 60;
    $beats = '';
    foreach ($points as $place => $point) {
        $height = ($point['hits'] ?? 0) ? 12 + ($point['hits'] / $most) * 62 : 0;
        $from = $place * 60;
        $beats .= $height ? sprintf('L%d 90 q5 -7 10 0 L%d 96 L%d %.1f L%d %.1f L%d 90 q6 -9 12 0', $from + 6, $from + 21, $from + 27, 90 - $height, $from + 34, 90 + $height * .28, $from + 39) : '';
    }
    $answers = ['2xx' => [translate('answered_well'), 'well'], '3xx' => [translate('sent_on_to_another_address'), 'calm'], '4xx' => [translate('turned_away'), 'warn'], '5xx' => [translate('the_shop_broke_off'), 'bad']];
@endphp

<section class="k-live k-pane k-night k-stage {{ $count === null ? 'is-unfelt' : '' }}" aria-labelledby="k-live-title">
    <header>
        <h2 id="k-live-title">
            @if ($count !== null)<b class="k-num">{{ InWords::figure(value: $count['per_minute']) }}</b><span>{{ translate('requests_in_one_minute') }}</span>
            @else<span>{{ $isQuiet ? translate('nobody_asked_the_shop_for_anything') : translate('the_pulse_cannot_be_felt') }}</span>@endif
        </h2>
        <p>{{ strtr(translate('everything_here_is_the_mean_of_the_last_:time'), [':time' => InWords::counted(of: 'minute', count: (int) $window['minutes'])]) }}</p>
        @if (!in_array($range, ['live', '15m'], true))<p>{{ translate('a_longer_time_changes_nothing_on_this_page') }}</p>@endif
    </header>
    <div class="k-live__line" dir="ltr" aria-hidden="true">
        <svg viewBox="0 0 {{ $wide }} 124" preserveAspectRatio="none"><path d="M0 90 {{ $beats }} L{{ $wide }} 90" vector-effect="non-scaling-stroke" /></svg>
        @foreach ($points as $place => $point)
            <span style="--k-at: {{ round(($place + .5) / count($points) * 100, 2) }}%" class="{{ ($point['errors'] ?? 0) ? 'is-broken' : '' }}" data-k-tip="{{ dateForItsReaders(date: Clock::display($point['t'] ?? null), format: 'H:i') }}  {{ InWords::figure(value: $point['hits'] ?? 0) }}"></span>
        @endforeach
        @if ($count !== null)<i></i>@endif
    </div>
    <dl>
        <div><dt>{{ translate('people_on_the_pages') }}</dt><dd>{{ $isOk($visitors) ? InWords::figure(value: $visitors['active']) : InWords::missing(state: $visitors['state'] ?? 'no_data') }}</dd>@if ($isOk($visitors))<small>{{ strtr(translate('signed_in_:known_and_guests_:guests'), [':known' => InWords::figure(value: $visitors['authenticated']), ':guests' => InWords::figure(value: $visitors['guests'])]) }}</small>@endif</div>
        <div @if (($count['errors'] ?? 0) > 0) data-tone="bad" @endif><dt>{{ translate('the_shop_broke_off') }}</dt><dd>{{ $count !== null ? InWords::share(percent: $count['error_rate']) : InWords::missing(state: $traffic['state'] ?? 'no_data') }}</dd>@if ($count !== null)<small>{{ strtr(translate(':some_of_:all'), [':some' => InWords::figure(value: $count['errors']), ':all' => InWords::figure(value: $count['hits'])]) }}</small>@endif</div>
        <div><dt>{{ translate('one_in_20_takes_longer_than') }}</dt><dd>{{ $isOk($rate) ? InWords::took(milliseconds: $rate['p95']) : InWords::missing(state: $rate['state'] ?? 'no_data') }}</dd></div>
    </dl>
    @if (!$isOk($collection))
        <x-mon.server-says :note="$collection['note'] ?? null" :remedy="$collection['remedy'] ?? null" :source="$rate['source'] ?? null" />
    @endif
</section>

@if ($isOk($statuses))
    <section aria-labelledby="k-live-answers">
        <h2 class="k-title" id="k-live-answers">{{ translate('what_the_shop_answered') }}</h2>
        <ul class="k-mr-bars">
            @foreach ($statuses['classes'] as $class)
                @continue(!$class['hits'])
                <li data-tone="{{ $answers[$class['class']][1] }}"><span>{{ $answers[$class['class']][0] }}</span><i style="--k-share: {{ $class['share_pct'] }}%" aria-hidden="true"></i><b>{{ InWords::share(percent: $class['share_pct']) }}</b></li>
            @endforeach
        </ul>
    </section>
@endif

@if ($isOk($routes) && !empty($routes['rows']))
    <section aria-labelledby="k-live-asked">
        <h2 class="k-title" id="k-live-asked">{{ translate('what_people_ask_for_right_now') }}</h2>
        <x-mon.table :columns="[translate('address'), translate('was_asked_for'), translate('requests_in_one_minute'), translate('usually_takes'), translate('one_in_20_takes_longer_than'), translate('that_failed')]"
                     :rows="array_map(fn (array $row) => [
                         ['text' => $row['route'], 'href' => str_starts_with($row['route'], '__') ? null : route('admin.developer.lookup', ['path' => $row['route'], 'method' => $row['method']]), 'small' => $row['method'] . ' ' . ReadingNames::channel(channel: $row['channel'])],
                         ['text' => InWords::figure(value: $row['hits']), 'share' => $row['hits'] / max(1, max(array_column($routes['rows'], 'hits'))) * 100],
                         InWords::figure(value: $row['per_minute']),
                         InWords::took(milliseconds: $row['avg']),
                         InWords::took(milliseconds: $row['p95']),
                         ['text' => InWords::figure(value: $row['errors']), 'small' => $row['errors'] ? InWords::share(percent: $row['error_rate']) : null, 'tone' => ($row['severity'] ?? 'ok') === 'ok' ? null : 'bad'],
                     ], $routes['rows'])" />
    </section>
@endif

@php
    $senders = array_filter(['platforms' => translate('with_what_people_come'), 'devices' => translate('on_which_device_the_visit_began')], fn (string $part) => $isOk($panel[$part] ?? []), ARRAY_FILTER_USE_KEY);
@endphp
@if ($senders || $isOk($visitors))
    <div class="k-live__who">
        @foreach ($senders as $part => $title)
            <section>
                <h2 class="k-title">{{ $title }}</h2>
                <ul class="k-mr-bars">
                    @foreach ($panel[$part]['rows'] as $row)
                        <li><span>{{ ReadingNames::sender(name: $row['label']) }}@isset($row['avg_ms']) <small>{{ InWords::took(milliseconds: $row['avg_ms']) }}</small>@endisset</span><i style="--k-share: {{ $row['share_pct'] }}%" aria-hidden="true"></i><b>{{ InWords::share(percent: $row['share_pct']) }}</b></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
        @if ($isOk($visitors) && $visitors['sessions'] > 0)
            <section>
                <h2 class="k-title">{{ translate('who_is_on_the_pages') }}</h2>
                <ul class="k-mr-bars">
                    @foreach ($visitors['by_type'] as $type)
                        <li><span>{{ ReadingNames::sender(name: $type['type']) }}</span><i style="--k-share: {{ round($type['sessions'] / $visitors['sessions'] * 100, 1) }}%" aria-hidden="true"></i><b class="k-num">{{ InWords::figure(value: $type['visitors']) }}</b></li>
                    @endforeach
                </ul>
                <p class="k-mr-lead">{{ translate('the_apps_are_not_counted_here_only_pages_of_the_website') }}</p>
            </section>
        @endif
    </div>
@endif

<div class="k-mr-folds">
    @if ($isOk($statuses))
        <x-mon.fold :title="translate('every_answer_by_its_number')" :said="count($statuses['top'])">
            <x-mon.table :columns="[translate('answer'), translate('how_often'), translate('share')]" :rows="array_map(fn (array $status) => [['text' => $status['status'], 'small' => $answers[$status['class']][0] ?? null], InWords::figure(value: $status['hits']), ['text' => InWords::share(percent: $status['share_pct']), 'share' => $status['share_pct']]], $statuses['top'])" />
        </x-mon.fold>
    @endif
    @php
        $unread = array_filter([
            [translate('requests_in_one_minute'), $traffic], [translate('people_on_the_pages'), $visitors], [translate('what_people_ask_for_right_now'), $routes], [translate('with_what_people_come'), $panel['platforms']],
            [translate('on_which_device_the_visit_began'), $panel['devices']], [translate('from_which_country_people_come'), (array) $panel['country']], [translate('with_which_browser_people_come'), (array) $panel['browsers']],
        ], fn (array $row) => ($row[1]['state'] ?? 'ok') !== 'ok');
    @endphp
    @if ($unread)
        <x-mon.fold :title="translate('what_is_not_measured_here')" :said="count($unread)" :open="$count === null">
            <div class="k-live__unread">@foreach ($unread as [$name, $part])<x-mon.missing :state="$part['state']" :title="$name" :note="$part['note'] ?? null" :remedy="$part['remedy'] ?? null" :source="$part['source'] ?? null" />@endforeach</div>
        </x-mon.fold>
    @endif
</div>
