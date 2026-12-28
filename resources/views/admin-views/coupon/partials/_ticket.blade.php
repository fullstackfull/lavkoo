{{-- The ticket a customer will hold: it follows every key of the form beside it. --}}
@php $sign = getCurrencySymbol(currencyCode: getCurrencyCode()); @endphp
<x-k.look>
    <x-k.ticket>
        <x-slot:head>
            <span data-k-when="coupon_type=free_delivery" hidden><x-k.scene name="van" :height="84" /></span>
            <strong class="k-ticket__off is-words" data-k-when="coupon_type=free_delivery" hidden>{{ translate('free_Delivery') }}</strong>
            <strong class="k-ticket__off" data-k-when="!coupon_type=free_delivery" dir="ltr"><span data-k-mirror="discount" data-k-empty="0"></span><small data-k-when="discount_type=percentage" hidden>%</small><small class="k-ticket__sign coupon-currency" data-k-when="!discount_type=percentage">{{ $sign }}</small></strong>
            <span class="k-ticket__name" dir="auto" data-k-mirror="title" data-k-empty="{{ translate('coupon_title') }}"></span>
            <span class="k-ticket__for" data-k-when="coupon_type=first_order" hidden>{{ translate('for_who_has_not_ordered_before') }}</span>
        </x-slot:head>
        <span class="k-ticket__code" data-k-mirror="code" data-k-mirror-as="letters" data-k-empty="{{ translate('coupon_code') }}"></span>
        <dl class="k-ticket__rows">
            <div data-k-when="min_purchase"><dt>{{ translate('minimum_purchase') }}</dt><dd dir="ltr"><span data-k-mirror="min_purchase"></span> <span class="k-ticket__sign coupon-currency">{{ $sign }}</span></dd></div>
            <div data-k-when="start_date"><dt>{{ translate('valid_from') }}</dt><dd data-k-mirror="start_date" data-k-mirror-as="day"></dd></div>
            <div data-k-when="expire_date"><dt>{{ translate('valid_until') }}</dt><dd data-k-mirror="expire_date" data-k-mirror-as="day"></dd></div>
        </dl>
    </x-k.ticket>
</x-k.look>
