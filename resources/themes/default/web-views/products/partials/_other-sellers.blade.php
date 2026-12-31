{{-- The offers of several sellers of this article beside each other, the first of them first. Each is the product of its seller, so choosing one opens it. Expects $product, $card. --}}
<x-lk.area name="sellers" script later />
@php
    $__money = static fn (float $amount): string => webCurrencyConverter(amount: $amount);
    $__rule = app(\App\Services\ProductCards\OrderOfOffers::class)->rule();
@endphp
<section class="lk-offers" id="other-sellers" aria-labelledby="other-sellers-title" data-lk-offers>
    <header class="lk-offers__head">
        <h2 id="other-sellers-title">{{ translate('who_sells_it') }}</h2>
        <p>{{ countOf(of: 'seller', count: $card['sellers']) }}@if ($card['reviews'] > 0) <span aria-hidden="true">·</span> <x-lk.stars :value="$card['rating']" :count="$card['reviews']" /> <small>{{ translate('the_average_of_the_reviews_at_all_these_sellers') }}</small>@endif</p>
    </header>
    <ol class="lk-offers__list">
        @foreach ($card['offers'] as $offer)
            <li @class(['lk-offer', 'is-this' => $offer['is_this'], 'is-gone' => !$offer['can_be_bought']])
                data-lk-offer="{{ json_encode(collect($offer['variants'])->mapWithKeys(static fn (array $variant): array => [$variant['of_this'] => ['type' => $variant['type'], 'price' => $__money($variant['price']), 'total' => $__money($variant['total']), 'is_there' => $variant['in_stock']]]), JSON_UNESCAPED_UNICODE) }}">
                <div class="lk-offer__who">
                    <a href="{{ route('vendor-shop', ['slug' => $offer['seller']['shop_slug']]) }}"><b dir="auto">{{ $offer['seller']['name'] }}</b></a>
                    @if ($offer['seller']['rating'] > 0)
                        <x-lk.stars :value="$offer['seller']['rating']" :count="$offer['seller']['reviews']" />
                    @endif
                </div>
                <dl class="lk-offer__costs">
                    <div><dt>{{ translate('price') }}</dt><dd><x-lk.price data-lk-price :now="$__money($offer['price'])" /></dd></div>
                    <div><dt>{{ translate('delivery') }}</dt><dd>{{ $offer['delivery'] > 0 ? strtr(translate('from_:amount'), [':amount' => $__money($offer['delivery'])]) : translate('free') }}</dd></div>
                    <div class="lk-offer__total"><dt>{{ translate('price_with_delivery') }}</dt><dd><bdi data-lk-total>{{ $__money($offer['total']) }}</bdi></dd></div>
                </dl>
                <div class="lk-offer__do">
                    <small class="lk-offer__there" data-lk-there="{{ translate('in_stock') }}" data-lk-gone="{{ translate('out_of_stock') }}">{{ translate(!$offer['in_stock'] ? 'out_of_stock' : ($offer['can_be_bought'] ? 'in_stock' : 'closed_Now')) }}</small>
                    @if ($offer['is_this'])
                        <span class="lk-offer__here"><x-lk.icon name="check" size="18" />{{ translate('you_are_looking_at_this_offer') }}</span>
                    @else
                        <x-lk.button kind="line" small :href="route('product', ['slug' => $offer['slug']])" data-lk-choose>{{ translate('choose_this_seller') }}</x-lk.button>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
    <p class="lk-offers__rule">{{ translate('first_stands_what_can_be_bought_now') }} {{ translate('after_that_counts') }}: {{ implode(' ' . translate('and_then') . ' ', array_map(static fn (string $what): string => translate('card_order_' . $what), $__rule)) }}. {{ translate('no_seller_can_pay_for_a_place') }}</p>
</section>
