@extends('layouts.front-end.app')

@section('title', translate('coupons'))

@section('content')
    <x-lk.room :title="translate('coupons')" :text="count($coupons) > 0 ? translate('take_the_code_with_you_and_write_it_in_the_basket') : null">
        @if (count($coupons) > 0)
            <ul class="lk-coupons">
                @foreach ($coupons as $coupon)
                    @php
                        $isDelivery = $coupon->coupon_type === 'free_delivery';
                        $isShare = $coupon->discount_type === 'percentage';
                        $shop = $coupon->seller?->shop;
                        $daysLeft = (int) now()->startOfDay()->diffInDays($coupon->expire_date->copy()->startOfDay());
                        // The one that ends first is the lit one.
                        $isNext = $loop->first && $coupons->onFirstPage();
                    @endphp
                    <li>
                        <x-lk.ticket :quiet="!$isNext">
                            <h2 class="lk-coupons__gift">
                                @if ($isDelivery)
                                    {{ translate('free_delivery') }}
                                @else
                                    {{ strtr(translate('so_much_off'), [':part' => $isShare ? percentInFigures(figure: (float) $coupon->discount) : webCurrencyConverter(amount: $coupon->discount)]) }}
                                @endif
                            </h2>
                            <p>
                                @if ($coupon->seller_id === null)
                                    <a href="{{ route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]) }}">{{ getInHouseShopConfig(key: 'name') }}</a>
                                @elseif ((string) $coupon->seller_id === '0')
                                    {{ translate('all_shops') }}
                                @elseif ($shop)
                                    <a href="{{ route('vendor-shop', ['slug' => $shop['slug']]) }}">{{ $shop->name }}</a>
                                @else
                                    {{ translate('shop_not_found') }}
                                @endif
                            </p>
                            <p>
                                @if ($coupon->min_purchase > 0){{ strtr(translate('on_a_basket_of_this_much_or_more'), [':amount' => webCurrencyConverter(amount: $coupon->min_purchase)]) }}@endif
                                @if (!$isDelivery && $isShare && $coupon->max_discount > 0){{ translate('at_most') }} {{ webCurrencyConverter(amount: $coupon->max_discount) }}. @endif
                                @if ($coupon->coupon_type === 'first_order'){{ translate('for_the_first_order_only') }}@endif
                            </p>
                            <small @class(['is-soon' => $daysLeft <= 7])>
                                @if ($daysLeft === 0){{ translate('it_ends_today') }}@elseif ($daysLeft <= 7){{ strtr(translate('it_ends_in_so_many_days'), [':days' => countOf('day', $daysLeft)]) }}@else{{ translate('valid_until') }} <bdi>{{ dateForItsReaders(date: $coupon->expire_date, format: 'd F Y') }}</bdi>@endif
                            </small>
                            <x-slot:stub>
                                @if ($isDelivery)<x-lk.scene name="van" :height="44" />@endif
                                <b class="lk-coupons__code" dir="ltr">{{ $coupon->code }}</b>
                                <x-lk.button kind="quiet" small icon="copy" class="click-to-copy-data-value" :data-value="$coupon->code"><span data-lk-word aria-live="polite">{{ translate('copy') }}</span></x-lk.button>
                            </x-slot:stub>
                        </x-lk.ticket>
                    </li>
                @endforeach
            </ul>
            <x-lk.pager :pages="$coupons" class="mt-4" />
        @else
            <x-lk.empty scene="ticket" :title="translate('no_coupon_for_you_right_now')" :text="translate('as_soon_as_a_shop_gives_one_it_stands_here_with_its_code')">
                <x-lk.button kind="main" :href="route('products')">{{ translate('explore_more') }}</x-lk.button>
            </x-lk.empty>
        @endif
    </x-lk.room>
@endsection
