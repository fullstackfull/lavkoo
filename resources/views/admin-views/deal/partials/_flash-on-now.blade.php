{{-- The flash deals a customer can open at this moment: each a poster in its own colour with the clock that runs to the end of its last day. --}}
@php
    use App\Services\Storefront\StorefrontChoice;
    use Illuminate\Support\Carbon;

    $clocks = $runningDeals->map(static function ($deal) use ($promotionMarkets) {
        $begins = $deal->start_date->copy()->startOfDay();
        $ends = $deal->end_date->copy()->endOfDay();

        return [
            'deal' => $deal,
            'whole' => (int) $begins->diffInSeconds($ends),
            'left' => max(0, (int) Carbon::now()->diffInSeconds($ends, false)),
            'markets' => $promotionMarkets->applies() ? $promotionMarkets->of($deal) : [],
        ];
    });
@endphp
@if ($clocks->isEmpty())
    <section class="k-pane k-night k-stage k-quiet-clock">
        <x-k.scene name="hourglass" :height="150" />
        <div>
            <h2>{{ translate('no_flash_deal_runs_now') }}</h2>
            @if ($nextDeal)
                <p>{{ translate('the_next_one_begins_on') }}: <b>{{ dateForItsReaders($nextDeal->start_date, 'j F') }}</b></p>
                <p class="k-quiet-clock__next" dir="auto">{{ $nextDeal['title'] }}</p>
            @else
                <p>{{ translate('a_flash_deal_shows_customers_a_few_products_for_a_few_days_and_a_clock_beside_them') }}</p>
            @endif
        </div>
    </section>
@else
    <section class="k-stage k-posters" data-k-posters aria-label="{{ translate('flash_deals') }}: {{ translate('running_now') }}">
        <div class="k-posters__wall">
            @foreach ($clocks as $clock)
                @php $deal = $clock['deal']; @endphp
                <article class="k-poster k-night" data-k-poster="{{ $deal['id'] }}" @if (!$loop->first) hidden @endif
                         style="{{ $deal['background_color'] ? '--k-own:' . e($deal['background_color']) . ';' : '' }}--k-gone:{{ round((1 - $clock['left'] / max(1, $clock['whole'])) * 100, 2) }}">
                    @if ($deal['banner'])<img class="k-poster__picture" src="{{ getStorageImages(path: $deal->banner_full_url, type: 'backend-banner') }}" alt="" @if (!$loop->first) loading="lazy" @endif>@endif
                    <div class="k-ring" role="timer" data-k-left="{{ $clock['left'] }}" data-k-whole="{{ $clock['whole'] }}">
                        <svg viewBox="0 0 200 200" aria-hidden="true"><circle class="k-ring__hours" cx="100" cy="100" r="92" pathLength="120" /><circle class="k-ring__way" cx="100" cy="100" r="80" /><circle class="k-ring__left" cx="100" cy="100" r="80" pathLength="100" /></svg>
                        <p><span>{{ translate('days_left') }}</span><b class="k-num" data-k-days>{{ intdiv($clock['left'], 86400) }}</b><time class="k-num" data-k-clock>{{ gmdate('H:i:s', $clock['left'] % 86400) }}</time></p>
                    </div>
                    <div class="k-poster__said">
                        <h2 dir="auto">{{ $deal['title'] }}</h2>
                        <p>{{ dateForItsReaders($deal['start_date'], 'j F') }} – {{ dateForItsReaders($deal['end_date'], 'j F Y') }}</p>
                    </div>
                    <a class="k-poster__goods" href="{{ route('admin.deal.add-product', [$deal['id']]) }}">
                        @if ($deal->active_products_count)
                            <span>{{ translate('products') }}: <span class="k-num">{{ $deal->active_products_count }}</span></span>
                            <span class="k-arches">
                                @foreach ($deal->activeProducts as $member)
                                    <img src="{{ getStorageImages(path: $member->product->thumbnail_full_url, type: 'backend-product') }}" alt="{{ $member->product['name'] }}" title="{{ $member->product['name'] }}" loading="lazy">
                                @endforeach
                            </span>
                        @else
                            <span class="k-poster__bare">{{ translate('no_product_stands_in_it_yet') }}</span>
                            <b>{{ translate('add_product') }}</b>
                        @endif
                    </a>
                </article>
            @endforeach
        </div>
        @if ($clocks->count() > 1)
            <nav class="k-posters__places" aria-label="{{ translate('running_now') }}">
                @foreach ($clocks as $clock)
                    <button type="button" data-k-poster-of="{{ $clock['deal']['id'] }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                        @if ($clock['markets'])
                            @foreach (array_slice($clock['markets'], 0, 3) as $market)<x-k.flag :market="$market" :size="22" />@endforeach
                            <span>{{ StorefrontChoice::nameOf($clock['markets'][0]) }}</span>
                        @else
                            <span dir="auto">{{ $promotionMarkets->applies() ? translate('every_market') : $clock['deal']['title'] }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        @endif
    </section>
@endif
