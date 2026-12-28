{{--
    The overview: what is not well first, in words and with the way there; then the house with a light on every door; then the road of one
    request through the machines; and folded under it what the verdict is made of, what is open and what happened.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\WhatToDoFirst;
    use App\Services\Monitoring\Support\Clock;

    $attention = $panel['attention'] ?? [];
    $roomNames = collect($groups)->flatten(1)->keyBy('key');
    $moment = static fn (string $at): string => dateForItsReaders(date: $at, format: 'j M, H:i');
@endphp

@include('admin-views.monitoring.partials._verdict')

@if ($attention)
    <section class="k-first" aria-label="{{ translate('what_comes_first') }}">
        @foreach ($attention as $item)
            @php [$sentence, $follows] = WhatToDoFirst::of(item: $item); @endphp
            <article class="k-first__item" data-severity="{{ $item['severity'] }}">
                <span class="k-first__arch" aria-hidden="true"><x-k.icon :name="$roomNames[$item['section']]['icon'] ?? 'lock'" :size="$loop->first ? 26 : 18" /></span>
                <div>
                    <h2>{{ $sentence }}</h2>
                    <p>{{ $follows }}</p>
                    <x-mon.server-says :note="empty($item['remedy']) ? null : $item['detail']" :remedy="$item['remedy'] ?? null" />
                </div>
                @if ($item['section'] !== 'overview')
                    <a class="k-btn {{ $loop->first ? 'k-btn--primary' : 'k-btn--quiet' }}" href="{{ route('admin.monitoring.section', ['section' => $item['section'], 'range' => $range]) }}">{{ strtr(translate('to_the_room_:room'), [':room' => translate($roomNames[$item['section']]['label'] ?? $item['section'])]) }}</a>
                @endif
            </article>
        @endforeach
    </section>
@else
    <p class="k-first__calm"><x-k.icon name="check-circle" :size="22" />{{ translate('nothing_needs_you_now') }}</p>
@endif

@include('admin-views.monitoring.partials._house')

{{-- The road of a request: it comes from a shopper and stops at every machine it needs. Hatched is what this shop does not have, dotted what nobody measured. --}}
<section class="k-mr-road-of" aria-labelledby="k-mr-road-title">
    <h2 class="k-title" id="k-mr-road-title">{{ translate('the_road_of_a_request_through_the_machines') }}</h2>
    @php $figuresOf = collect($panel['services'])->keyBy('key'); $serviceOf = ['database' => 'database', 'redis' => 'redis_and_cache', 'queue' => 'queue', 'storage' => 'storage', 'payment' => 'payment', 'shipping' => 'shipping', 'sms' => 'sms', 'email' => 'email', 'push' => 'push_notifications', 'laravel' => 'web_store']; @endphp
    <ol class="k-mr-road">
        @foreach (collect($panel['map']['nodes'])->groupBy('tier')->sortKeys() as $tier => $nodes)
            <li class="{{ $nodes->count() === 1 ? 'is-single' : '' }}">
                @foreach ($nodes as $node)
                    @php $service = $figuresOf[$serviceOf[$node['id']] ?? ''] ?? null; $goesTo = $service['section'] ?? ($node['id'] === 'webserver' ? 'webserver' : null); @endphp
                    <{{ $goesTo ? 'a' : 'span' }} class="k-mr-stop" data-state="{{ $node['state'] }}" @if ($goesTo) href="{{ route('admin.monitoring.section', ['section' => $goesTo, 'range' => $range]) }}" @endif>
                        <i aria-hidden="true"></i>
                        <span><b>{{ translate($node['label']) }}</b>
                        <small>{{ match (true) {
                            $node['id'] === 'user' => translate('they_open_a_page'),
                            isset($service['value']) && $service['unit'] === 'ms' => InWords::took(milliseconds: $service['value']),
                            isset($service['value']) && $service['unit'] === 'seconds' => strtr(translate('waits_for_:time'), [':time' => InWords::lasting(seconds: $service['value'])]),
                            isset($service['value']) && $service['unit'] === '%' => strtr(translate('full_:share'), [':share' => InWords::share(percent: $service['value'])]),
                            $node['state'] === 'healthy' => translate('it_runs'),
                            $node['state'] === 'unavailable' => translate('not_used_here'),
                            default => translate('nobody_asked_it_in_the_last_hour'),
                        } }}</small></span>
                    </{{ $goesTo ? 'a' : 'span' }}>
                @endforeach
            </li>
        @endforeach
    </ol>
</section>

<div class="k-mr-folds">
    @if (!empty($panel['incidents']))
        <x-mon.fold :title="translate('open_incidents')" :said="count($panel['incidents'])" tone="bad">
            <ol class="k-mr-lines">
                @foreach ($panel['incidents'] as $incident)
                    <li data-severity="{{ $incident['severity'] }}">
                        <span class="k-mr-lines__what"><b><bdi>{{ \App\Services\Monitoring\AlarmsInWords::title(title: $incident['title'])[0] }}</bdi></b><small>{{ $incident['reference'] }}</small></span>
                        <span>{{ translate($incident['severity']) }}</span>
                        <span>{{ $incident['status'] === 'open' ? translate('nobody_took_it_yet') : translate($incident['status']) }}</span>
                        <time>{{ $moment($incident['started_at']) }}</time>
                        @if ($incident['probable_cause'])<p dir="auto">{{ $incident['probable_cause'] }}</p>@endif
                    </li>
                @endforeach
            </ol>
            <a class="k-btn k-btn--quiet" href="{{ route('admin.monitoring.section', ['section' => 'incidents', 'range' => $range]) }}">{{ translate('to_the_incidents') }}</a>
        </x-mon.fold>
    @endif

    <x-mon.fold :title="translate('what_the_verdict_is_made_of')" :said="($panel['health']['score'] ?? '—') . ' / 100'" :lead="translate('a_signal_that_cannot_be_measured_is_left_out_and_never_counted_as_healthy')">
        <ul class="k-mr-scale">
            @foreach (collect($panel['health']['signals'])->sortBy(fn ($signal) => $signal['measured'] ? $signal['score'] : 101) as $signal)
                <li class="{{ $signal['measured'] ? '' : 'is-missing' }}" style="--k-weight: {{ $signal['weight'] }}; --k-score: {{ $signal['score'] ?? 0 }}">
                    <span class="k-mr-scale__name">{{ translate($signal['label']) }}</span>
                    <span class="k-mr-scale__bar" aria-hidden="true"></span>
                    <span class="k-mr-scale__is">@if ($signal['score'] === null){{ translate('not_measured') }}@else<b class="k-num">{{ $signal['score'] }}</b>@endif</span>
                    <x-mon.server-says :note="$signal['display']" :remedy="$signal['remedy'] ?? null" :source="$signal['source']" />
                </li>
            @endforeach
        </ul>
        <p class="k-mr-lead">{{ translate('the_thicker_the_bar_the_more_it_counts') }}</p>
    </x-mon.fold>

    <x-mon.fold :title="translate('services')" :said="strtr(translate(':count_need_you'), [':count' => collect($panel['services'])->whereIn('state', ['critical', 'degraded'])->count()])">
        <ul class="k-mr-services">
            @foreach ($panel['services'] as $service)
                <li data-state="{{ $service['state'] }}">
                    <a href="{{ route('admin.monitoring.section', ['section' => $service['section'], 'range' => $range]) }}">{{ translate($service['label']) }}</a>
                    <span>{{ match ($service['state']) { 'healthy' => translate('it_runs'), 'degraded' => translate('it_is_slowed_down'), 'critical' => translate('it_needs_you'), 'no_data' => translate('nobody_asked_it_in_the_last_hour'), 'not_configured' => translate('its_measuring_is_not_set_up_yet'), default => translate('it_is_not_measured_here') } }}</span>
                    @if (!empty($service['last_healthy']))<span>{{ translate('it_last_answered_well') }}: {{ $moment(Clock::display($service['last_healthy'])->toDateTimeString()) }}</span>@endif
                    <x-mon.server-says :note="$service['detail'] ?? null" :source="$service['source'] ?? null" />
                </li>
            @endforeach
        </ul>
    </x-mon.fold>

    @if (!empty($panel['events']))
        <x-mon.fold :title="translate('what_happened_lately')" :said="$moment($panel['events'][0]['at'])">
            <ol class="k-mr-lines">
                @foreach ($panel['events'] as $event)
                    <li data-severity="{{ $event['severity'] }}">
                        <span class="k-mr-lines__what"><b><bdi>{{ \App\Services\Monitoring\EventsInWords::said(title: $event['title']) }}</bdi></b></span>
                        <span>{{ \App\Services\Monitoring\EventsInWords::kind(kind: $event['type']) }}</span>
                        <time>{{ $moment($event['at']) }}</time>
                    </li>
                @endforeach
            </ol>
        </x-mon.fold>
    @endif
</div>
