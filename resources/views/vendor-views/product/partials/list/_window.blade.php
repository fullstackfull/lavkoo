{{-- The window of the shop: what a customer can buy stands in the light, and behind it each reason why something cannot be bought has its own place. Every place is the filter that shows it. Expects `window`, `atWindow`, `type` and `list`. --}}
@php
    use App\Services\Catalog\ShopWindow;

    $isOpen = static fn (string $state): bool => $atWindow === $state;
    $behind = [
        [ShopWindow::WAITING, translate('waits_for_the_platform'), $type === 'new-request', $type === 'new-request' ? route('vendor.products.list', ['type' => 'all']) : route('vendor.products.list', ['type' => 'new-request'])],
        [ShopWindow::SENT_BACK, translate('sent_back_to_you'), $type === 'denied', $type === 'denied' ? route('vendor.products.list', ['type' => 'all']) : route('vendor.products.list', ['type' => 'denied'])],
        [ShopWindow::SOLD_OUT, translate('out_of_stock'), $isOpen(ShopWindow::SOLD_OUT), $list($isOpen(ShopWindow::SOLD_OUT) ? [] : ['stands' => ShopWindow::SOLD_OUT])],
        [ShopWindow::HIDDEN, translate('taken_out_by_you'), $isOpen(ShopWindow::HIDDEN), $list($isOpen(ShopWindow::HIDDEN) ? [] : ['stands' => ShopWindow::HIDDEN])],
    ];
@endphp
<section class="k-vitrine" aria-label="{{ translate('what_can_be_bought_in_your_shop') }}">
    <div @class(['k-vitrine__glass', 'is-bare' => $window['goods']->isEmpty()])>
        <a class="k-vitrine__sign" @if ($isOpen(ShopWindow::FOR_SALE)) aria-current="true" @endif href="{{ $list($isOpen(ShopWindow::FOR_SALE) ? [] : ['stands' => ShopWindow::FOR_SALE]) }}">
            <b class="k-num" data-k-count="{{ $window[ShopWindow::FOR_SALE] }}">{{ number_format($window[ShopWindow::FOR_SALE]) }}</b>
            <span>{{ translate('offered_for_sale') }}</span>
        </a>
        <ul class="k-vitrine__goods">
            @foreach ($window['goods'] as $place => $good)
                <li style="--k-i: {{ $place }}"><a href="{{ route('vendor.products.view', [$good['id']]) }}" title="{{ $good['name'] }}"><img src="{{ getStorageImages(path: $good->thumbnail_full_url, type: 'backend-product') }}" alt="{{ $good['name'] }}" width="86" height="116"></a></li>
            @endforeach
        </ul>
        <div class="k-vitrine__sill">
            @if ($window[ShopWindow::LOW] > 0)
                <a class="k-vitrine__low" @if ($isOpen(ShopWindow::LOW)) aria-current="true" @endif href="{{ $list($isOpen(ShopWindow::LOW) ? [] : ['stands' => ShopWindow::LOW]) }}">
                    <i data-k-bottle="drop" data-k-level=".2" data-k-state="low" aria-hidden="true"></i>{{ translate('running_low_among_them') }}: <b class="k-num">{{ number_format($window[ShopWindow::LOW]) }}</b>
                </a>
            @elseif ($window['goods']->isEmpty())
                <span>{{ translate('the_window_of_your_shop_is_empty') }}</span>
            @endif
        </div>
    </div>

    <ul class="k-behind">
        @foreach ($behind as [$state, $name, $isHere, $address])
            <li>
                <a @class(['k-behind__place', 'is-' . $state, 'is-none' => $window[$state] === 0]) @if ($isHere) aria-current="true" @endif href="{{ $address }}">
                    <span class="k-behind__thing" aria-hidden="true">
                        @switch($state)
                            @case(ShopWindow::WAITING)
                                <svg viewBox="0 0 64 58"><path class="is-body" d="M6 18h52v34a4 4 0 0 1-4 4H10a4 4 0 0 1-4-4z"/><path class="is-lid" d="M11 5h42l7 13H4z"/><path class="is-tape" d="M27 5h10l2 13v9H25v-9z"/><g class="is-rings"><circle cx="27" cy="40" r="7.5"/><circle cx="37" cy="40" r="7.5"/></g></svg>
                                @break
                            @case(ShopWindow::SENT_BACK)
                                <svg viewBox="0 0 64 58"><path class="is-body" d="M6 18h52v34a4 4 0 0 1-4 4H10a4 4 0 0 1-4-4z"/><path class="is-lid" d="M11 5h42l7 13H4z"/><path class="is-paper" d="M17 9h30v36l-3.75 3.5L39.5 45l-3.75 3.5L32 45l-3.75 3.5L24.5 45l-3.75 3.5L17 45z"/><path class="is-back" d="M39 34v-3a7 7 0 0 0-7-7h-7m0 0 5-5m-5 5 5 5"/></svg>
                                @break
                            @case(ShopWindow::SOLD_OUT)
                                <i data-k-bottle="square" data-k-level="0" data-k-state="gone"></i><i data-k-bottle="drop" data-k-level="0" data-k-state="gone"></i>
                                @break
                            @default
                                <svg viewBox="0 0 64 58"><path class="is-cloth" d="M32 4c-9 0-13 5-14 13L9 51c4 4 8 1 11 3s7 2 12 0 8 2 12 0 7 1 11-3l-9-34C45 9 41 4 32 4z"/><path class="is-fold" d="M25 18c-1 12-3 22-6 33M32 14v38M39 18c1 12 3 22 6 33"/></svg>
                        @endswitch
                    </span>
                    <b class="k-num" data-k-count="{{ $window[$state] }}">{{ number_format($window[$state]) }}</b>
                    <span class="k-behind__name">{{ $name }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</section>
