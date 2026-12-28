{{-- The home page of one shop with its four places, and beside each place the days: which campaign hangs there, which is behind it, which comes. --}}
@php
    use App\Services\Commerce\CampaignCalendar;
    use App\Services\Commerce\CommerceWords;
    use App\Services\Storefront\StorefrontChoice;

    $dressed = $inTheShop->pluck('page')->unique()->values();
    $asked = requestString('on');
    $onPage = $dressed->contains($asked) ? $asked : 'home';
    $calendar = CampaignCalendar::daysOf(campaigns: $inTheShop, page: $onPage);
    $seen = CampaignCalendar::seenNow(campaigns: $inTheShop, page: $onPage);
    $step = $calendar['days'] > 50 ? 14 : 7;
@endphp
<section class="k-pane k-night k-stage k-hanging" aria-label="{{ translate('what_hangs_in_the_page_and_until_when') }}">
    @if (count($marketChoices) > 1)
        <nav class="k-hanging__shops" aria-label="{{ translate('markets') }}">
            <a href="{{ route('admin.commerce.campaigns.index') }}">{{ translate('all_markets') }}</a>
            @foreach ($marketChoices as $shop)
                <a href="{{ route('admin.commerce.campaigns.index', ['market' => $shop]) }}" @if ($shop === $market) aria-current="true" @endif><x-k.flag :market="$shop" :size="18" />{{ StorefrontChoice::nameOf($shop) }}</a>
            @endforeach
        </nav>
    @endif
    @if ($dressed->count() > 1 || $onPage !== 'home')
        <nav class="k-hanging__pages" aria-label="{{ translate('page') }}">
            @foreach ($dressed->push('home')->unique() as $slug)
                <a href="{{ route('admin.commerce.campaigns.index', array_filter(['market' => $market, 'on' => $slug])) }}" @if ($slug === $onPage) aria-current="true" @endif>{{ $nameOfThePage($slug) }}</a>
            @endforeach
        </nav>
    @endif
    <div class="k-hanging__wall" style="--k-today:{{ $calendar['today'] }}">
        <h2 class="k-hanging__page"><span class="k-front__bar" aria-hidden="true"><i></i><i></i><i></i></span><span>{{ $nameOfThePage($onPage) }}</span></h2>
        <div class="k-hanging__head" aria-hidden="true">
            @for ($day = $step === 14 ? 5 : 2; $day < $calendar['days'] - 2; $day += $step)
                @php $at = round($day / $calendar['days'] * 100, 2); @endphp
                <time class="{{ abs($at - $calendar['today']) < 9 ? 'is-by-today' : '' }}" style="--k-at:{{ $at }}">{{ dateForItsReaders($calendar['from']->copy()->addDays($day), 'j M') }}</time>
            @endfor
            <b>{{ translate('today') }}</b>
        </div>
        @foreach ($calendar['places'] as $slot => $hung)
            <div class="k-hanging__place {{ isset($seen[$slot]) ? 'is-dressed' : '' }}" style="--k-row:{{ $loop->iteration + 1 }}">
                @isset($seen[$slot])@include('admin-views.commerce.partials._what-hangs', ['section' => $seen[$slot]['section']])@endisset
                <strong>{{ CommerceWords::of(word: $slot) }}</strong>
                @if (!isset($seen[$slot]))<small>{{ translate('the_page_itself') }}</small>@endif
            </div>
            <ol class="k-hanging__days" style="--k-row:{{ $loop->iteration + 1 }}">
                @forelse ($hung as $ribbon)
                    @php
                        $name = $ribbon['campaign']->name;
                        $told = $ribbon['isSeen'] ? translate('seen_now') : ($ribbon['state'] === CampaignCalendar::LIVE ? translate('covered_by_a_campaign_of_higher_priority') : translate('upcoming'));
                        $when = collect([$ribbon['campaign']->starts_at, $ribbon['campaign']->ends_at])->map(fn ($moment) => $moment ? dateForItsReaders($moment, 'j M') : '…')->implode(' – ');
                    @endphp
                    <li class="k-ribbon is-{{ $ribbon['state'] }} {{ $ribbon['isSeen'] ? 'is-seen' : '' }}" style="--k-from:{{ $ribbon['from'] }};--k-to:{{ $ribbon['to'] }}">
                        <{{ $editable ? 'button' : 'span' }} @if ($editable) type="button" class="cp-edit" data-campaign="{{ json_encode($asFields($ribbon['campaign'])) }}" @endif data-k-tip="{{ $told }}: {{ $when }}">
                            <bdi>{{ $name }}</bdi><span class="visually-hidden">{{ $told }}, {{ $when }}</span>
                        </{{ $editable ? 'button' : 'span' }}>
                    </li>
                @empty
                    <li class="k-hanging__free">{{ translate('no_campaign_in_this_place') }}</li>
                @endforelse
            </ol>
        @endforeach
    </div>
    <p class="k-hanging__key"><span class="is-seen">{{ translate('seen_now') }}</span><span class="is-live">{{ translate('behind_it') }}</span><span class="is-coming">{{ translate('upcoming') }}</span></p>
</section>
