{{--
    Web vitals: what does a customer live through while a page comes? The page is drawn five times as it comes on a phone: the server answers, the
    first sign, the picture, the finger, the calm. Under each stands how long it took and how many visits found it good. The share of good visits
    is counted exactly; the time beside it is a mean and is called one.
--}}
@php
    use App\Services\Monitoring\InWords;

    ['window' => $window, 'collection' => $collection, 'metrics' => $metrics, 'timeline' => $timeline] = $panel;
    $scenes = [
        'ttfb' => [translate('the_server_answers'), translate('the_page_is_still_white')],
        'fcp' => [translate('the_first_sign'), translate('something_can_be_seen')],
        'lcp' => [translate('the_picture_is_there'), translate('now_the_page_looks_finished')],
        'inp' => [translate('it_answers_the_finger'), translate('from_a_touch_until_something_happens')],
        'cls' => [translate('it_stands_still'), translate('nothing_jumps_away_under_the_finger')],
    ];
    $rows = collect($metrics['rows'] ?? [])->keyBy('key');
    $ordered = collect($scenes)->keys()->filter(fn (string $key) => $rows->has($key))->map(fn (string $key) => $rows[$key]);
    $others = $rows->except(array_keys($scenes));
    $nameOf = fn (array $row): string => $scenes[$row['key']][0] ?? $row['key'];
    $value = fn ($number, array $row): ?string => $number === null ? null : ($row['unit'] === 'score' ? rtrim(rtrim(number_format((float) $number, 3), '0'), '.') : InWords::took(milliseconds: $number));
    $bandOf = fn (string $band): array => match ($band) { 'good' => [translate('good'), 'well'], 'needs_improvement' => [translate('it_will_do'), 'warn'], default => [translate('too_slow_or_restless'), 'bad'] };
    $goodOf = fn (array $row): ?float => collect($row['bands'])->firstWhere('band', 'good')['share_pct'] ?? null;
    $weakest = $ordered->filter(fn (array $row) => $row['state'] === 'ok' && $goodOf($row) !== null)->sortBy($goodOf)->first();
    $caveats = [
        'not_a_p75' => translate('the_known_way_to_judge_is_the_visit_that_was_slower_than_three_in_four_and_here_only_sums_are_kept_so_there_is_a_mean_and_an_exact_share'),
        'server_time_is_not_ttfb' => translate('the_answer_of_the_server_here_holds_the_way_through_the_net_the_room_of_the_requests_does_not'),
        'storefront_only' => translate('only_pages_of_the_website_are_measured_not_the_apps_and_not_the_panels'),
        'one_reading_per_load' => translate('a_page_tells_it_once_when_it_is_closed'),
        'clamped' => translate('impossible_times_are_cut_at_a_ceiling'),
    ];
@endphp

@if ($collection['state'] !== 'ok')
    <x-mon.missing :state="$collection['state']" :title="$collection['state'] === 'no_data' ? translate('no_browser_has_told_anything_yet') : translate('the_browsers_cannot_reach_this_page')" :note="$collection['note'] ?? null" :remedy="$collection['remedy'] ?? null" />
@endif

@if ($ordered->isNotEmpty())
    <section class="k-arrival k-pane k-night k-stage" aria-labelledby="k-arrival-title">
        <header>
            <h2 id="k-arrival-title">{{ $weakest ? strtr(translate('customers_wait_most_for_this_:what'), [':what' => $nameOf($weakest)]) : translate('nobody_has_told_yet_how_the_pages_come') }}</h2>
            @if ($collection['readings_in_window'])<p>{{ strtr(translate('told_by_the_browsers_of_the_customers_:count_times'), [':count' => InWords::figure(value: $collection['readings_in_window'])]) }}@if ($collection['last_reading_age_minutes'] !== null) <span>{{ strtr(translate('last_seen_:time'), [':time' => InWords::ago(seconds: $collection['last_reading_age_minutes'] * 60)]) }}</span>@endif</p>@endif
        </header>
        <ol>
            @foreach ($ordered as $row)
                @php $good = $goodOf($row); @endphp
                <li data-scene="{{ $row['key'] }}" data-tone="{{ $good === null ? 'none' : ($good >= 75 ? 'well' : ($good >= 50 ? 'warn' : 'bad')) }}">
                    <span class="k-arrival__phone" aria-hidden="true"><i class="is-bar"></i><i class="is-picture"></i><i class="is-line"></i><i class="is-line is-short"></i><i class="is-button"></i></span>
                    <h3>{{ $nameOf($row) }}</h3>
                    <p>{{ $scenes[$row['key']][1] }}</p>
                    @if ($row['state'] === 'ok')
                        <b>{{ $value($row['average'], $row) ?? translate('not_measured_here') }}</b>
                        <span class="k-arrival__bands" role="img" aria-label="{{ translate('good') }} {{ InWords::share(percent: $good ?? 0) }}">@foreach ($row['bands'] as $band)<i data-band="{{ $band['band'] }}" style="--k-share: {{ $band['share_pct'] ?? 0 }}%"></i>@endforeach</span>
                        <small>{{ $good === null ? translate('not_measured_here') : strtr(translate('good_for_:share_of_the_visits'), [':share' => InWords::share(percent: $good)]) }}</small>
                    @else<b class="is-word">{{ InWords::missing(state: $row['state']) }}</b>@endif
                </li>
            @endforeach
        </ol>
    </section>

    <section aria-labelledby="k-pages-title">
        <h2 class="k-title" id="k-pages-title">{{ translate('on_which_pages_people_wait') }}</h2>
        <div class="k-mr-folds">
            @foreach ($ordered->merge($others) as $row)
                @php $pages = $row['pages']; @endphp
                <x-mon.fold :title="$nameOf($row)" :said="$row['state'] === 'ok' ? strtr(translate('good_up_to_:good_and_too_slow_over_:poor'), [':good' => $value($row['thresholds']['good'], $row), ':poor' => $value($row['thresholds']['poor'], $row)]) : InWords::missing(state: $row['state'])" :open="$weakest && $weakest['key'] === $row['key']">
                    @if ($row['state'] === 'ok')
                        <ul class="k-mr-bars">
                            @foreach ($row['bands'] as $band)<li data-tone="{{ $bandOf($band['band'])[1] }}"><span>{{ $bandOf($band['band'])[0] }}</span><i style="--k-share: {{ $band['share_pct'] ?? 0 }}%" aria-hidden="true"></i><b>{{ InWords::share(percent: $band['share_pct'] ?? 0) }} <small class="k-num">{{ InWords::figure(value: $band['count']) }}</small></b></li>@endforeach
                        </ul>
                        @if ($row['counts_agree'] === false)<p class="k-mr-lead">{{ translate('the_times_and_the_counts_of_this_time_do_not_agree') }}</p>@endif
                        @if ($pages['state'] === 'ok' && !empty($pages['rows']))
                            <x-mon.table :columns="[translate('page'), translate('too_slow_or_restless'), translate('on_average'), translate('good'), translate('it_will_do'), translate('visits_judged')]"
                                         :rows="array_map(fn (array $page) => [
                                             $page['path'],
                                             $page['poor_share_pct'] === null ? null : ['text' => InWords::share(percent: $page['poor_share_pct']), 'share' => $page['poor_share_pct'], 'tone' => $page['poor_share_pct'] >= 50 ? 'bad' : null],
                                             $value($page['average'], $row),
                                             InWords::figure(value: $page['good']),
                                             InWords::figure(value: $page['needs_improvement']),
                                             InWords::figure(value: $page['rated']),
                                         ], $pages['rows'])" />
                            <p class="k-mr-lead">{{ $pages['any_poor'] ? translate('a_share_of_a_few_visits_moves_with_every_visit') : translate('no_page_was_too_slow_so_the_most_visited_come_first') }}@if ($pages['truncated']) {{ strtr(translate('only_the_first_:count_are_shown'), [':count' => $pages['limit']]) }}@endif</p>
                        @else
                            <x-mon.missing :state="$pages['state'] === 'ok' ? 'no_data' : $pages['state']" :note="$pages['note'] ?? null" />
                        @endif
                    @else
                        <x-mon.missing :state="$row['state']" :note="$row['note'] ?? null" />
                    @endif
                </x-mon.fold>
            @endforeach
        </div>
    </section>
@elseif ($collection['state'] === 'ok')
    <x-mon.missing :state="$metrics['state'] === 'ok' ? 'no_data' : $metrics['state']" :title="translate('nobody_has_told_yet_how_the_pages_come')" :note="$metrics['note'] ?? null" :remedy="$metrics['remedy'] ?? null" />
@endif

@if ($timeline['state'] === 'ok')
    <section aria-labelledby="k-told-title">
        <h2 class="k-title" id="k-told-title">{{ translate('what_was_told_over_time') }}</h2>
        <x-mon.sky :range="$range" :points="$timeline['points']" :name="translate('told')" back="errors" :back-name="translate('too_slow_or_restless')" :empty="translate('nobody_has_told_yet_how_the_pages_come')" />
        @if ($timeline['truncated'])<p class="k-mr-lead">{{ translate('this_time_holds_more_than_the_drawing_reads_so_it_ends_early') }}</p>@endif
    </section>
@endif

<div class="k-mr-folds">
    @if (!empty($panel['headline']))<x-mon.fold :title="translate('in_figures')"><x-mon.readings :metrics="$panel['headline']" /></x-mon.fold>@endif
    <x-mon.fold :title="translate('how_to_read_these_figures')">
        <ul class="k-mr-lines">@foreach ($panel['caveats'] as $caveat)<li><span>{{ $caveats[$caveat['key']] ?? $caveat['text'] }}</span></li>@endforeach</ul>
        <x-mon.server-says :note="$panel['figure']['why'] ?? null" :source="$collection['source'] ?? null" />
    </x-mon.fold>
    @if (!empty($panel['unrendered']))<x-mon.fold :title="translate('measured_and_not_drawn')" :said="count($panel['unrendered'])"><ul class="k-mr-names" dir="ltr">@foreach ($panel['unrendered'] as $series)<li><code>{{ $series['metric'] }}</code></li>@endforeach</ul></x-mon.fold>@endif
</div>
