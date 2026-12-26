{{-- What a discount of the platform's is and what it asks a shop to pay, as the shop and the administration both read it. --}}
@use('App\Services\DiscountShares\DiscountTerms')
@use('App\Services\Storefront\CouponCountry')
@php($details = $terms->details)
<div class="fw-semibold">
    {{ $terms->title ?? translate($terms->source === DiscountTerms::SET ? 'bundle_buy_the_set' : 'coupon') }}
    @if ($terms->reference !== null)
        <span class="k-text-subtle k-num" dir="ltr">{{ $terms->reference }}</span>
    @endif
</div>
<div>
    @if ($coupon !== null)
        @if ($details['coupon_type'] === 'free_delivery')
            {{ translate('free_delivery') }}
        @elseif ($terms->percentOff !== null)
            {{ translate('discount') }}: <span class="k-num">{{ $terms->percentOff }}%</span>
            @if ($details['max_discount'] > 0)
                ({{ translate('maximum_discount') }}: <span class="k-num">{{ CouponCountry::inMoneyOf(coupon: $coupon, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $details['max_discount']), currencyCode: getCurrencyCode())) }}</span>)
            @endif
        @else
            {{ translate('discount') }}: <span class="k-num">{{ CouponCountry::inMoneyOf(coupon: $coupon, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $details['discount']), currencyCode: getCurrencyCode())) }}</span>
        @endif
        <span class="k-text-subtle">· {{ translate('minimum_purchase') }}: <span class="k-num">{{ CouponCountry::inMoneyOf(coupon: $coupon, callback: fn () => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $details['min_purchase']), currencyCode: getCurrencyCode())) }}</span></span>
    @else
        {{ translate('discount') }}: <span class="k-num">{{ $terms->percentOff }}%</span>
    @endif
</div>
@if ($details['starts'] || $details['ends'])
    <div class="k-text-subtle">{{ translate('validity') }}: <span class="k-num" dir="ltr">{{ substr((string) $details['starts'], 0, 10) ?: '…' }} – {{ substr((string) $details['ends'], 0, 10) ?: '…' }}</span></div>
@endif
