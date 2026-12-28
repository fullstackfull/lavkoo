{{-- The ticket a customer will hold, and under it what one use of it costs the shop, counted with the figures of the form. --}}
@php
    use App\Services\Coupon\CouponFigures;

    $sign = getCurrencySymbol(currencyCode: getCurrencyCode());
    $nothing = setCurrencySymbol(amount: 0, currencyCode: getCurrencyCode());
@endphp
<x-k.look class="k-look--with-example">
    <x-k.ticket>
        <x-slot:head>
            <span data-k-when="coupon_type=free_delivery" hidden><x-k.scene name="van" :height="70" /></span>
            <strong class="k-ticket__off is-words" data-k-when="coupon_type=free_delivery" hidden>{{ translate('free_Delivery') }}</strong>
            <strong class="k-ticket__off" data-k-when="!coupon_type=free_delivery" dir="ltr"><small class="k-ticket__sign" data-k-when="!discount_type=percentage">{{ $sign }}</small> <span data-k-mirror="discount" data-k-empty="0"></span><small data-k-when="discount_type=percentage" hidden>%</small></strong>
            <span class="k-ticket__name" dir="auto" data-k-mirror="title" data-k-empty="{{ translate('coupon_title') }}"></span>
            <span class="k-ticket__for" data-k-when="customer_id" hidden>{{ translate('for_whom') }}: <bdi data-k-mirror="customer_id"></bdi></span>
        </x-slot:head>
        <span class="k-ticket__code" data-k-mirror="code" data-k-mirror-as="letters" data-k-empty="{{ translate('coupon_code') }}"></span>
        <dl class="k-ticket__rows">
            <div data-k-when="min_purchase"><dt>{{ translate('minimum_purchase') }}</dt><dd dir="ltr"><span class="k-ticket__sign">{{ $sign }}</span> <span data-k-mirror="min_purchase"></span></dd></div>
            <div data-k-when="expire_date"><dt>{{ translate('valid_until') }}</dt><dd data-k-mirror="expire_date" data-k-mirror-as="day"></dd></div>
        </dl>
    </x-k.ticket>

    <section class="k-example" data-k-example data-k-nothing="{{ $nothing }}">
        <h3>{{ translate('one_order_with_your_figures') }}</h3>
        <div class="k-example__bar" aria-hidden="true"><i class="k-example__paid"></i><i class="k-example__given"></i></div>
        <dl>
            <div class="k-example__one is-basket"><dt>{{ translate('the_basket') }}</dt><dd class="k-num" data-k-basket>{{ $nothing }}</dd></div>
            <div class="k-example__one is-paid"><dt>{{ translate('the_customer_pays') }}</dt><dd class="k-num" data-k-paid>{{ $nothing }}</dd></div>
            <div class="k-example__one is-given"><dt>{{ translate('your_shop_gives') }}</dt><dd class="k-num" data-k-given>{{ $nothing }}</dd></div>
        </dl>
        <p class="k-example__most" data-k-most hidden>{{ translate('the_most_it_costs_you_in_one_order') }}: <b class="k-num"></b></p>
        <p class="k-example__most" data-k-each hidden>{{ translate('the_most_one_customer_can_save_with_it') }}: <b class="k-num"></b></p>
        <p class="k-example__word" data-k-delivery hidden>{{ translate('your_shop_pays_the_delivery_of_every_order_that_uses_it') }}</p>
        <p class="k-example__word" data-k-waits>{{ translate('write_the_discount_and_the_smallest_basket_and_the_example_stands_here') }}</p>
        <p class="k-example__word is-wrong" data-k-above-the-basket role="status" hidden>{{ translate(CouponFigures::DISCOUNT_ABOVE_THE_MINIMUM) }}</p>
        <p class="k-example__word is-wrong" data-k-all-of-it role="status" hidden>{{ translate(CouponFigures::PERCENTAGE_NOT_UNDER_A_HUNDRED) }}</p>
    </section>
</x-k.look>
