{{-- The ways of all visits, and one visitor who can be followed step by step, which no sum can answer, because every sum has thrown the order away. Whoever asked for a visitor sees that one first. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
    use Illuminate\Support\Carbon;
@endphp
@includeWhen($data['journey'] === null, 'admin-views.analytics.partials._ways-as-threads', ['all' => $data['ways']])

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
            [translate('first_seen'), dateForItsReaders($visitor->first_seen_at, 'j F Y, H:i')],
            [translate('last_seen'), dateForItsReaders($visitor->last_seen_at, 'j F Y, H:i')],
            [translate('first_touch'), collect([WordsOfTheVisits::of(dimension: 'source', key: (string) $visitor->first_source), WordsOfTheVisits::of(dimension: 'medium', key: (string) $visitor->first_medium)])->unique()->implode(session('direction') === 'rtl' ? '، ' : ', ')],
            [translate('visits'), number_format($visitor->sessions)],
            [translate('orders'), number_format($visitor->orders)],
            [translate('signed_in_first_on'), $visitor->identified_at ? dateForItsReaders($visitor->identified_at, 'j F Y, H:i') : null],
        ]">
            <div><dt>{{ translate('lifetime_revenue') }}</dt><dd @if (!$data['has_one_money']) data-k-tip="{{ translate('totals_of_different_currencies_are_not_added') }}" @endif>{{ $data['has_one_money'] ? amountWithCode(amount: $visitor->revenue, currencyCode: $data['currency_code']) : '—' }}</dd></div>
        </x-k.facts>
    @endif
</section>

@if (($data['journey']['state'] ?? '') === 'ok')
    @foreach ($data['journey']['sessions'] as $session)
        <section class="k-pane k-walk">
            <header class="k-pane__head">
                <h3 class="k-title">{{ translate('visit') }}: {{ dateForItsReaders($session->started_at, 'l j F, H:i') }}</h3>
                <ul class="k-walk__of">
                    @foreach (collect([WordsOfTheVisits::of(dimension: 'source', key: (string) $session->source), WordsOfTheVisits::of(dimension: 'medium', key: (string) $session->medium), $session->campaign, WordsOfTheVisits::of(dimension: 'device', key: (string) $session->device)])->filter()->unique() as $said)<li><bdi>{{ $said }}</bdi></li>@endforeach
                    <li>{{ translate('pageviews') }}: <span class="k-num">{{ $session->pageviews }}</span></li>
                    <li>{{ translate('time_on_the_shop') }}: <span class="k-num">{{ gmdate($session->duration_seconds >= 3600 ? 'H:i:s' : 'i:s', $session->duration_seconds) }}</span></li>
                </ul>
            </header>
            @php($steps = collect($data['journey']['events'][$session->id] ?? [])->chunkWhile(static fn (object $event, int $at, $sofar): bool => $event->name === $sofar->last()->name && $event->occurred_at === $sofar->last()->occurred_at))
            @if ($steps->isEmpty())
                <p class="k-note">{{ translate('no_event_recorded_for_this_visit') }}</p>
            @else
                <ol class="k-walk__steps">
                    @foreach ($steps as $together)
                        @php($event = $together->first())
                        @php($places = $together->map(static fn (object $one): string => WordsOfTheVisits::ofPlace(event: $one, names: $data['names'] ?? []))->filter()->unique())
                        <li @class(['is-order' => $event->name === 'order_placed'])>
                            <time datetime="{{ $event->occurred_at }}">{{ Carbon::parse($event->occurred_at)->format('H:i:s') }}</time>
                            <strong>{{ WordsOfTheVisits::of(dimension: 'event', key: $event->name) }}@if ($together->count() > 1) <span class="k-num">×{{ $together->count() }}</span>@endif</strong>
                            @if ($places->isNotEmpty())<span @if ($places->count() > 2) tabindex="0" data-k-tip="{{ WordsOfTheVisits::of(dimension: 'event', key: $event->name) }}" data-k-tip-note="{{ $places->implode("\n") }}" @endif><bdi>{{ $places->first() }}</bdi>@if ($places->count() > 1) – <bdi>{{ $places->last() }}</bdi>@endif</span>@endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endforeach
@endif
@includeWhen($data['journey'] !== null, 'admin-views.analytics.partials._ways-as-threads', ['all' => $data['ways']])
