{{-- Over the basket and the checkout of the shop for whoever came out of a small shop: the way back, and who really sells. The colours are those of the shop. Expects $from (`StorefrontVisit::seenOn()`). --}}
<x-lk.area name="storefront" here />
@php($card = $from['card'])
<div class="container">
    <aside class="lk-way-back" aria-label="{{ translate('the_way_back') }}">
        @include('web-views.profiles._picture', ['class' => 'lk-way-back__face', 'width' => 46, 'height' => 46, 'early' => true])
        <p>
            <a href="{{ $from['url'] }}">{{ translate('back_to_the_shop_of') }} <bdi>{{ $card['name'] }}</bdi></a>
            <small>
                {{ strtr(translate('your_order_is_with_the_shop'), [':shop' => $web_config['company_name']]) }}.
                @if ($card['is_person']) {{ strtr(translate('somebody_chooses_products_and_does_not_sell_them'), [':name' => $card['name']]) }} @endif
                @if (getWebConfig(name: 'business_mode') === 'multi') {{ translate('each_product_is_sold_and_sent_by_the_shop_named_on_it') }} @endif
            </small>
        </p>
        <form method="POST" action="{{ $from['leave'] }}">
            @csrf
            <button type="submit" class="lk-window__shut" aria-label="{{ translate('take_this_line_away') }}" data-lk-tip="{{ translate('take_this_line_away') }}"><x-lk.icon name="close" size="18" /></button>
        </form>
    </aside>
</div>
