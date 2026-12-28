{{-- The pages with people on them as lamps that hang in the dark shop: large where many are, lit where somebody did something in the last five minutes; under them what happened minute by minute, and below that
     what it was. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
    use Illuminate\Support\Carbon;

    $minutes = $live['window_minutes'];
    $now = Carbon::now()->startOfMinute();
    $byMinute = collect($live['per_minute'])->pluck('events', 'minute');
    $beats = collect(range($minutes - 1, 0))->map(static fn (int $ago): int => (int) ($byMinute[$now->copy()->subMinutes($ago)->format('Y-m-d H:i:00')] ?? 0));
    $peak = max(1, (int) $beats->max());
    $pages = collect($live['pages'] ?? [])->take(8);
    $most = max(1, (int) $pages->max('people'));
    $here = (int) collect($live['pages'] ?? [])->sum('here');
    // The same thing again and again within one minute is told once, with how often.
    $asItWas = static fn (object $event): array => [$event->name, $event->value, $event->currency, $event->channel, substr((string) $event->occurred_at, 0, 16)];
    $happened = collect($live['events'] ?? [])->chunkWhile(static fn (object $event, int $at, $sofar): bool => $asItWas($event) === $asItWas($sofar->last()));
@endphp
<section @class(['k-pane k-night k-stage k-lamps', 'is-quiet' => $pages->count() <= 3]) aria-label="{{ translate('right_now') }}">
    <header class="k-lamps__said">
        <b class="k-lamps__many k-num" data-live="active">{{ number_format($live['active_sessions']) }}</b>
        <p><strong>{{ translate('visits_in_the_shop') }}</strong><span>{{ $minutes === 30 ? translate('in_the_last_half_hour') : translate('in_the_last_minutes') . ': ' . $minutes }}</span><span>{{ translate('did_something_in_the_last_five_minutes') }}: <b class="k-num">{{ number_format($here) }}</b></span></p>
    </header>
    @if ($pages->isEmpty())
        <p class="k-lamps__dark">{{ $live['active_sessions'] > 0 ? translate('nobody_told_which_page_they_are_on') : translate('no_customer_activity_in_this_window_this_is_a_real_zero_not_a_collection_failure') }}</p>
    @else
        <ol class="k-lamps__hang">
            @foreach ($pages as $page)
                @php($name = WordsOfTheVisits::of(dimension: 'path', key: $page['path']))
                <li @class(['is-lit' => $page['here'] > 0]) style="--k-big: {{ round(sqrt($page['people'] / $most), 3) }}; --k-low: {{ [0, 3, 1, 4, 2, 5, 1, 3][$loop->index] }}" data-k-page="{{ $page['path'] }}"
                    data-k-tip="{{ $name }}" data-k-tip-note="{{ translate('visits') }}: {{ $page['people'] }}{{ "\n" }}{{ translate('did_something_in_the_last_five_minutes') }}: {{ $page['here'] }}">
                    <i class="k-lamps__cord" aria-hidden="true"></i>
                    <span class="k-lamps__lamp"><b class="k-num">{{ number_format($page['people']) }}</b></span>
                    <strong><bdi>{{ $name }}</bdi></strong>
                </li>
            @endforeach
        </ol>
    @endif
    <div class="k-lamps__beats" role="img" aria-label="{{ translate('events_per_minute') }}">
        @foreach ($beats as $ago => $count)<i @class(['is-still' => $count === 0]) style="--k-beat: {{ round($count / $peak, 3) }}" data-k-tip="{{ $now->copy()->subMinutes($minutes - 1 - $ago)->format('H:i') }}" data-k-tip-note="{{ translate('events') }}: {{ $count }}"></i>@endforeach
    </div>
    <p class="k-lamps__time"><span class="k-num">{{ $now->copy()->subMinutes($minutes - 1)->format('H:i') }}</span><span>{{ translate('events') }}: <b class="k-num" data-live="events">{{ number_format($live['total_events']) }}</b></span><span>{{ translate('now') }}</span></p>
</section>

<section class="k-pane k-just" aria-label="{{ translate('the_last_things_that_happened') }}">
    <header class="k-pane__head">
        <h2 class="k-title">{{ translate('the_last_things_that_happened') }}</h2>
        @if ($live['total_events'] > $live['feed_limit'])<span class="k-note">{{ translate('newest') }}: {{ $live['feed_limit'] }}</span>@endif
    </header>
    @if ($live['events'] === [])
        <x-k.empty icon="pulse" :title="translate('quiet')" :text="translate('no_customer_activity_in_this_window_this_is_a_real_zero_not_a_collection_failure')" />
    @else
        <ol class="k-just__list" data-live="feed">
            @foreach ($happened as $together)
                @php($event = $together->first())
                @php($places = $together->map(static fn (object $one): string => WordsOfTheVisits::ofPlace(event: $one, names: $live['names'] ?? []))->filter()->unique())
                <li>
                    <time datetime="{{ $event->occurred_at }}">{{ Carbon::parse($event->occurred_at)->format('H:i') }}</time>
                    <strong>{{ WordsOfTheVisits::of(dimension: 'event', key: $event->name) }}@if ($together->count() > 1) <span class="k-just__times k-num">×{{ $together->count() }}</span>@endif</strong>
                    <span @if ($places->count() > 1) tabindex="0" data-k-tip-note="{{ $places->implode("\n") }}" data-k-tip="{{ WordsOfTheVisits::of(dimension: 'event', key: $event->name) }}" @endif>@foreach ($places as $place)<bdi>{{ $place }}</bdi> @endforeach</span>
                    <b dir="ltr">{{ $event->value ? amountWithCode(amount: $event->value, currencyCode: $event->currency) : '' }}</b>
                    <small>{{ WordsOfTheVisits::ofChannel($event->channel) }}</small>
                </li>
            @endforeach
        </ol>
    @endif
</section>
