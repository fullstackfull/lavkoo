@php
    use App\Services\CouponService;

    $isFree = $coupon->coupon_type == 'free_delivery';
    $printed = static fn (mixed $amount): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode());
@endphp
<button type="button" class="k-dialog__close is-on-night" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
<div class="k-coupon-card">
    <div class="k-pane k-night k-coupon-card__stage">
        <x-k.ticket :code="$coupon->code">
            <x-slot:head>
                @if($coupon->coupon_type == 'free_delivery')
                    <x-k.scene name="van" :height="96" :label="translate('free_delivery')" />
                    <strong class="k-ticket__off is-words">{{ translate('free_delivery') }}</strong>
                @else
                    <strong class="k-ticket__off" id="discount">{{ $coupon->discount_type=='amount' ? $printed($coupon->discount) : percentInFigures(figure: $coupon->discount) }}</strong>
                @endif
                <span class="k-ticket__name" id="title" dir="auto">{{ $coupon->title }}</span>
                <span class="k-ticket__for">{{ translate(str_replace('_',' ',$coupon->coupon_type)) }}</span>
            </x-slot:head>
            <span class="visually-hidden">{{ translate('code') }}: <span id="coupon_code">{{ $coupon->code }}</span></span>
        </x-k.ticket>
    </div>
    <div class="k-coupon-card__said">
        <x-k.term :from="$coupon->start_date" :to="$coupon->expire_date" />
        <x-k.facts lines>
            <div><dt>{{ translate('minimum_purchase') }}</dt><dd id="min_purchase">{{ $printed($coupon->min_purchase) }}</dd></div>
            @if($coupon->coupon_type != 'free_delivery' && $coupon->discount_type == 'percentage')
                <div id="max_discount_modal_div"><dt>{{ translate('maximum_discount') }}</dt><dd id="max_discount">{{ $printed($coupon->max_discount) }}</dd></div>
            @endif
            <div><dt>{{ translate('Start_Date') }}</dt><dd id="start_date">{{ dateForItsReaders($coupon->start_date, 'd M Y') }}</dd></div>
            <div><dt>{{ translate('expire_date') }}</dt><dd id="expire_date">{{ dateForItsReaders($coupon->expire_date, 'd M Y') }}</dd></div>
            @if($spend ?? null)
                <div id="coupon_budget_spent_div"><dt>{{ translate('discount_given_so_far') }}</dt><dd id="coupon_budget_spent">{{ $spend['spent'] }} / {{ $spend['budget'] }}</dd></div>
                @if($spend['cap'])
                    <div id="coupon_uses_div"><dt>{{ translate('times_redeemed') }}</dt><dd id="coupon_uses">{{ $spend['uses'] }} / {{ $spend['cap'] }}</dd></div>
                @endif
            @endif
            <div><dt>{{ translate('discount_bearer') }}</dt><dd>{{ CouponService::whoPaysInWords(coupon: $coupon) }}</dd></div>
        </x-k.facts>
    </div>
</div>
