{{-- The ways through the shop as threads: each runs from page to page in the order they were opened, as thick as many visits walked it, and ends in a knot where the visit ended. Under it one visitor can be
     followed step by step, which no sum can answer, because every sum has thrown the order away. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
    use Illuminate\Support\Carbon;

    $ways = $data['ways']['ways'] ?? [];
    $most = max(1, ...array_column($ways, 'visits') ?: [1]);
    $longest = max(1, ...array_map(static fn (array $way): int => count($way['steps']), $ways) ?: [1]);
@endphp
<section class="k-pane k-night k-stage k-threads" style="--k-steps: {{ max(3, $longest) }}" aria-label="{{ translate('which_ways_do_they_walk') }}">
    @if ($ways === [])
        @include('admin-views.analytics.sections._empty', ['state' => 'no_traffic'])
    @else
        <ol>
            @foreach ($ways as $way)
                <li style="--k-thick: {{ round(2 + 12 * $way['visits'] / $most, 1) }}px">
                    <p><b class="k-num">{{ $way['share'] }}%</b><small>{{ translate('visits') }}: <span class="k-num">{{ number_format($way['visits']) }}</span></small></p>
                    <ol @class(['k-threads__way', 'is-ordered' => last($way['steps']) === 'ordered'])>
                        @foreach ($way['steps'] as $step)
                            <li><span class="k-threads__knot"><x-k.icon :name="WordsOfTheVisits::PAGE_ICONS[$step]" :size="18" /></span><span>{{ WordsOfTheVisits::ofKindOfPage($step) }}</span></li>
                        @endforeach
                    </ol>
                </li>
            @endforeach
        </ol>
        <p class="k-legend"><span><i class="k-threads__left" aria-hidden="true"></i>{{ translate('the_visit_ended_there') }}</span></p>
        <p class="k-note">{{ translate('read_from_the_newest_visits') }}: {{ number_format($data['ways']['visits']) }}</p>
    @endif
</section>

<section class="k-pane k-follow" aria-label="{{ translate('follow_one_visitor') }}">
    <div class="k-follow__ask">
        <h2 class="k-title">{{ translate('follow_one_visitor') }}</h2>
        <form method="GET" action="{{ route('admin.analytics.section', ['section' => 'journeys']) }}">
            <input type="text" class="k-input" name="visitor" value="{{ $data['visitor'] }}" placeholder="{{ translate('visitor_id') }}" aria-label="{{ translate('visitor_id') }}" maxlength="64" autocomplete="off" dir="ltr">
            <input type="hidden" name="range" value="{{ $window->key }}">
            <button type="submit" class="k-btn k-btn--primary">{{ translate('look_up') }}</button>
        </form>
        <p class="k-note">{{ translate('a_visitor_id_is_the_random_first_party_cookie_value_it_is_not_a_name_an_email_or_anything_that_identifies_a_person_by_itself') }}</p>
    </div>
    @if ($data['journey'] === null)
        <p class="k-follow__none"><strong>{{ translate('nobody_selected') }}</strong>{{ translate('enter_a_visitor_id_above_to_see_every_session_and_event_recorded_for_it') }}</p>
    @elseif (($data['journey']['state'] ?? '') !== 'ok')
        <p class="k-follow__none" role="status"><strong>{{ translate('not_found') }}</strong>{{ translate('no_visitor_with_that_id_has_been_recorded') }}</p>
    @else
        @php($visitor = $data['journey']['visitor'])
        <x-k.facts :items="[
            [translate('first_seen'), dateForItsReaders($visitor->first_seen_at, 'j F Y · H:i')],
            [translate('last_seen'), dateForItsReaders($visitor->last_seen_at, 'j F Y · H:i')],
            [translate('first_touch'), WordsOfTheVisits::of(dimension: 'source', key: (string) $visitor->first_source) . ' · ' . WordsOfTheVisits::of(dimension: 'medium', key: (string) $visitor->first_medium)],
            [translate('visits'), number_format($visitor->sessions)],
            [translate('orders'), number_format($visitor->orders)],
            [translate('signed_in_first_on'), $visitor->identified_at ? dateForItsReaders($visitor->identified_at, 'j F Y · H:i') : null],
        ]">
            <div><dt>{{ translate('lifetime_revenue') }}</dt><dd @if (!$data['has_one_money']) data-k-tip="{{ translate('totals_of_different_currencies_are_not_added') }}" @endif>{{ $data['has_one_money'] ? amountWithCode(amount: $visitor->revenue, currencyCode: $data['currency_code']) : '—' }}</dd></div>
        </x-k.facts>
    @endif
</section>

@if (($data['journey']['state'] ?? '') === 'ok')
    @foreach ($data['journey']['sessions'] as $session)
        <section class="k-pane k-walk">
            <header class="k-pane__head">
                <h3 class="k-title">{{ translate('visit') }}: {{ dateForItsReaders($session->started_at, 'l j F · H:i') }}</h3>
                <span class="k-note">{{ WordsOfTheVisits::of(dimension: 'source', key: (string) $session->source) }} · {{ WordsOfTheVisits::of(dimension: 'medium', key: (string) $session->medium) }}@if ($session->campaign) · <bdi>{{ $session->campaign }}</bdi>@endif · {{ WordsOfTheVisits::of(dimension: 'device', key: (string) $session->device) }} · {{ translate('pageviews') }}: {{ $session->pageviews }} · {{ translate('time_on_the_shop') }}: <span class="k-num">{{ gmdate($session->duration_seconds >= 3600 ? 'H:i:s' : 'i:s', $session->duration_seconds) }}</span></span>
            </header>
            @php($events = $data['journey']['events'][$session->id] ?? [])
            @if ($events === [])
                <p class="k-note">{{ translate('no_event_recorded_for_this_visit') }}</p>
            @else
                <ol class="k-walk__steps">
                    @foreach ($events as $event)
                        <li @class(['is-order' => $event->name === 'order_placed'])>
                            <time datetime="{{ $event->occurred_at }}">{{ Carbon::parse($event->occurred_at)->format('H:i:s') }}</time>
                            <strong>{{ WordsOfTheVisits::of(dimension: 'event', key: $event->name) }}</strong>
                            <span><bdi>{{ WordsOfTheVisits::ofPlace(event: $event, names: $data['names'] ?? []) }}</bdi></span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endforeach
@endif
