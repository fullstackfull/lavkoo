{{-- How many coupons run, wait and are over: three figures that are also the filter of the list, and the three tickets that end before the others. --}}
@php
    use App\Services\Coupon\CouponsByTheirDays;
    use App\Services\Storefront\CouponCountry;

    $asked = requestString('days');
    $names = [
        CouponsByTheirDays::RUNNING => translate('valid_now'),
        CouponsByTheirDays::COMING => translate('they_begin_later'),
        CouponsByTheirDays::OVER => translate('their_days_are_over'),
    ];
    $written = CouponCountry::amountsOfEach(coupons: $endingFirst);
@endphp
<section class="k-pane k-night k-stage k-wallet">
    <nav class="k-wallet__figures" aria-label="{{ translate('coupon_list') }}">
        @foreach ($names as $days => $name)
            <a class="k-wallet__figure is-{{ $days }}" href="{{ route('admin.coupon.add', $asked === $days ? [] : ['days' => $days]) }}" @if ($asked === $days) aria-current="true" @endif>
                <b class="k-num" data-k-count>{{ number_format($howMany[$days]) }}</b>
                <span><i class="k-wallet__mark" aria-hidden="true"></i>{{ $name }}</span>
            </a>
        @endforeach
    </nav>
    @if ($endingFirst->isNotEmpty())
        <div class="k-wallet__tickets">
            <h2 class="k-title">{{ translate('they_end_before_the_others') }}</h2>
            <div class="k-wallet__pocket">
                @foreach ($endingFirst as $coupon)
                    <button type="button" class="k-wallet__ticket get-quick-view" data-id="{{ $coupon['id'] }}" aria-label="{{ translate('view') }} {{ $coupon['title'] }}">
                        <x-k.ticket :off="$coupon['coupon_type'] === 'free_delivery' ? translate('free_Delivery') : $written[$coupon['id']]['discount']" :name="$coupon['title']"
                                    :class="$coupon['coupon_type'] === 'free_delivery' || mb_strlen($written[$coupon['id']]['discount']) > 6 ? 'is-long' : ''"
                                    :rows="[[translate('valid_until'), dateForItsReaders($coupon['expire_date'], 'd M Y')]]" />
                    </button>
                @endforeach
            </div>
        </div>
    @endif
</section>
