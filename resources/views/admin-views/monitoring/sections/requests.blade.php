{{--
    Requests: what was asked of the shop, how long the people waited for it, and which addresses are to blame. The four rankings answer four
    different questions and are never one table: where the time goes, what is slow, what fails, what is asked most.
--}}
@php
    use App\Services\Monitoring\InWords;

    $collection = $panel['collection'];
    $summary = $panel['summary'];
    $now = $summary['current'] ?? [];
    $measured = ($summary['state'] ?? null) === 'ok' && ($now['has_data'] ?? false);
    $channels = ['web' => ['channel_web', 'globe'], 'admin' => ['channel_admin', 'sliders'], 'vendor' => ['channel_vendor', 'store'], 'api' => ['channel_api', 'smartphone']];
    $stopped = match ($collection['state'] ?? 'ok') {
        'ok' => null,
        'stale' => strtr(translate('nothing_was_counted_since_:time'), [':time' => InWords::lasting(seconds: $collection['age_seconds'])]),
        default => translate('requests_are_not_being_recorded'),
    };
    $waits = ['state' => 'ok', 'unit' => 'ms', 'points' => array_map(fn (array $point) => ['t' => $point['t'], 'v' => $point['avg_ms']], $panel['timeline']['points'] ?? [])];
    $rankings = ['total_time' => 'where_the_time_of_the_shop_goes', 'p95' => 'where_people_wait_longest', 'errors' => 'where_it_fails_most', 'hits' => 'what_is_asked_for_most'];
@endphp

@if (!$measured)
    <section class="k-asked k-pane k-night k-stage" aria-labelledby="k-asked-title">
        <header>
            <h2 class="k-asked__none" id="k-asked-title">{{ $stopped ?? translate('no_request_was_counted_in_this_time') }}</h2>
            <x-mon.server-says :note="$collection['note'] ?? $summary['note'] ?? null" :remedy="$collection['remedy'] ?? $summary['remedy'] ?? null" />
        </header>
        <x-mon.sky :range="$range" :points="[]" :name="translate('requests_to_the_server')" :state="$collection['state'] ?? null" />
    </section>
@else
    @if ($stopped)<x-mon.missing :state="$collection['state']" :note="$collection['note']" :remedy="$collection['remedy'] ?? null" :title="$stopped" />@endif
    <section class="k-asked k-pane k-night k-stage" aria-label="{{ translate('requests_to_the_server') }}">
        <header>
            <p class="k-asked__count"><b class="k-num">{{ InWords::figure(value: $now['hits']) }}</b><span>{{ translate('requests_to_the_server') }}</span></p>
            <p class="k-asked__wait">{{ strtr(translate('half_were_answered_within_:half_and_one_in_20_waited_longer_than_:slow'), [':half' => InWords::took(milliseconds: $now['p50']), ':slow' => InWords::took(milliseconds: $now['p95'])]) }}</p>
        </header>
        <x-mon.sky :range="$range" :points="$panel['timeline']['points'] ?? []" :name="translate('requests_to_the_server')" back="errors" :back-name="translate('that_failed')" />
        <x-mon.tide class="k-asked__tide" :range="$range" :chart="$waits" :name="translate('how_long_a_person_waited')" />
    </section>
    @if (!empty($panel['coverage']['note']))<x-mon.server-says :note="$panel['coverage']['note']" />@endif

    {{-- Who asked: the width of a door is its share of the requests. --}}
    <section class="k-askers" aria-label="{{ translate('who_asked') }}">
        <h2 class="k-title">{{ translate('who_asked') }}</h2>
        <ul>
            @foreach ($panel['channels']['rows'] ?? [] as $channel)
                @php [$word, $icon] = $channels[$channel['channel']] ?? [$channel['channel'], 'globe']; $has = ($channel['state'] ?? null) === 'ok'; @endphp
                <li style="--k-share: {{ max(1, $channel['share'] ?? 0) }}" data-tone="{{ ['critical' => 'bad', 'warning' => 'warn'][$channel['severity'] ?? ''] ?? 'well' }}">
                    <span class="k-askers__door" aria-hidden="true"><x-k.icon :name="$icon" /></span>
                    <b>{{ translate($word) }}</b>
                    @if ($has)
                        <p><span class="k-num">{{ InWords::share(percent: $channel['share']) }}</span> <small>{{ translate('share_of_all_requests') }}</small></p>
                        <dl>
                            <div><dt>{{ translate('usually_takes') }}</dt><dd>{{ InWords::took(milliseconds: $channel['summary']['p50']) }}</dd></div>
                            <div><dt>{{ translate('one_in_20_takes_longer_than') }}</dt><dd>{{ InWords::took(milliseconds: $channel['summary']['p95']) }}</dd></div>
                            <div><dt>{{ translate('that_failed') }}</dt><dd>{{ InWords::share(percent: $channel['summary']['error_rate']) }}</dd></div>
                            <div><dt>{{ translate('was_not_there_or_not_allowed') }}</dt><dd>{{ InWords::share(percent: $channel['summary']['client_error_rate']) }}</dd></div>
                        </dl>
                    @else
                        <p><small>{{ InWords::missing(state: $channel['state'] ?? 'no_data') }}</small></p>
                    @endif
                </li>
            @endforeach
        </ul>
        <a href="{{ route('admin.analytics.section', ['section' => 'acquisition']) }}">{{ translate('who_those_requests_were_and_where_they_came_from') }}</a>
    </section>

    <div class="k-mr-folds">
        @foreach ($panel['breakdowns'] as $breakdown)
            @php $isOk = ($breakdown['state'] ?? null) === 'ok'; $first = $breakdown['rows'][0] ?? null; @endphp
            <x-mon.fold :title="translate($rankings[$breakdown['key']] ?? $breakdown['title'])" :open="$loop->first" :lead="translate('ranking_' . $breakdown['key'])"
                        :said="$isOk ? null : (($breakdown['state'] ?? null) === 'no_failures' ? translate('no_route_failed_in_this_window') : InWords::missing(state: $breakdown['state'] ?? null))">
                @if ($isOk)
                    <x-mon.routes :rows="$breakdown['rows']" :by="$breakdown['key']" />
                @elseif (($breakdown['state'] ?? null) !== 'no_failures')
                    <x-mon.missing :state="$breakdown['state'] ?? 'no_data'" :note="$breakdown['note'] ?? null" :remedy="$breakdown['remedy'] ?? null" />
                @endif
            </x-mon.fold>
        @endforeach
        <x-mon.fold :title="translate('more_about_the_average_request')"><x-mon.readings :metrics="$panel['readings']" /></x-mon.fold>
    </div>
@endif
