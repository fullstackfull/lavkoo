{{-- Live coupons as tickets whose stub is the code, copied with one tap. Only codes anyone can redeem are listed (see SectionDataResolver::coupons).
     tickets: papers one tears. cards: a counter card with the figure large. strip: small tickets in a row one pushes on. --}}
@php($couponStyle = $s['style'] ?? 'tickets')
@include('theme-sections.partials.heading')
<div class="{{ $couponStyle === 'strip' ? 'ml-rail ml-coupon-strip' : 'ml-grid' }} ml-coupons--{{ $couponStyle }}">
    @foreach ($coupons as $coupon)
        <div class="ml-coupon-place ml-reveal"><div class="ml-coupon lk-ticket {{ $couponStyle === 'tickets' && $loop->index % 2 === 1 ? 'is-quiet' : '' }}">
            <div class="lk-ticket__said">
                <b class="ml-coupon__value">
                    @if ($coupon->coupon_type === 'free_delivery')
                        {{ translate('free_delivery') }}
                    @elseif (in_array($coupon->discount_type, ['percent', 'percentage'], true))
                        <bdi dir="ltr">{{ (int) $coupon->discount }}%</bdi>
                    @else
                        <bdi>{{ webCurrencyConverter(amount: $coupon->discount) }}</bdi>
                    @endif
                </b>
                <span class="ml-coupon__title">{{ $coupon->title }}</span>
                @if ($coupon->min_purchase > 0)
                    <small>{{ translate('minimum_purchase') }}: {{ webCurrencyConverter(amount: $coupon->min_purchase) }}</small>
                @endif
                <small>{{ translate('valid_until') }} {{ dateForItsReaders(date: $coupon->expire_date, format: 'd M Y') }}</small>
            </div>
            <div class="lk-ticket__stub">
                <button type="button" class="ml-coupon__code" data-ml-copy="{{ $coupon->code }}" data-lk-tip="{{ translate('copy_code') }}">
                    <bdi>{{ $coupon->code }}</bdi>
                    <span class="ml-coupon__copy"><x-lk.icon name="copy" /> {{ translate('copy_code') }}</span>
                    <span class="ml-coupon__copied" role="status"><x-lk.icon name="check" /> <span data-said="{{ translate('copied') }}"></span></span>
                </button>
            </div>
        </div></div>
    @endforeach
</div>
