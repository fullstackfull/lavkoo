@php
    use App\Services\CouponService;
    use App\Services\Storefront\CouponCountry;

    $written = CouponCountry::amountsOfEach(coupons: [$coupon])[$coupon->id];
@endphp
<button type="button" class="k-dialog__close is-on-night" data-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
<div class="k-coupon-card">
    <div class="k-pane k-night k-coupon-card__stage">
        <x-k.ticket :code="$coupon->code">
            <x-slot:head>
                @if ($coupon->coupon_type == 'free_delivery')
                    <x-k.scene name="van" :height="96" :label="translate('free_delivery')" />
                    <strong class="k-ticket__off is-words">{{ translate('free_delivery') }}</strong>
                @else
                    <strong class="k-ticket__off {{ mb_strlen($written['discount']) > 6 ? 'is-long' : '' }}" id="discount">{{ $written['discount'] }}</strong>
                @endif
                <span class="k-ticket__name" id="title" dir="auto">{{ $coupon->title }}</span>
                <span class="k-ticket__for">{{ translate(str_replace('_', ' ', $coupon->coupon_type)) }}</span>
            </x-slot:head>
            <span class="visually-hidden">{{ translate('code') }}: <span id="coupon_code">{{ $coupon->code }}</span></span>
        </x-k.ticket>
    </div>
    <div class="k-coupon-card__said">
        <x-k.term :from="$coupon->start_date" :to="$coupon->expire_date" />
        <x-k.facts lines>
            <div><dt>{{ translate('minimum_purchase') }}</dt><dd id="min_purchase">{{ $written['minimumPurchase'] }}</dd></div>
            @if ($coupon->coupon_type != 'free_delivery' && $coupon->discount_type == 'percentage')
                <div id="max_discount_modal_div"><dt>{{ translate('maximum_discount') }}</dt><dd id="max_discount">{{ $written['maximumDiscount'] }}</dd></div>
            @endif
            <div><dt>{{ translate('Start_Date') }}</dt><dd id="start_date">{{ dateForItsReaders($coupon->start_date, 'd M Y') }}</dd></div>
            <div><dt>{{ translate('expire_date') }}</dt><dd id="expire_date">{{ dateForItsReaders($coupon->expire_date, 'd M Y') }}</dd></div>
            <div><dt>{{ translate('discount_bearer') }}</dt><dd>{{ CouponService::whoPaysInWords(coupon: $coupon) }}</dd></div>
        </x-k.facts>
    </div>
</div>
