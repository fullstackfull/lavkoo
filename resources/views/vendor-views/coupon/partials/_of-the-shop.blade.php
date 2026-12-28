{{-- One coupon of the shop as the ticket it is: what it takes off on the stub, and on the paper its name, its days, how often it was used, its switch and what can be done with it. --}}
@php
    $isFree = $coupon['coupon_type'] === 'free_delivery';
    $isOut = strtotime($coupon['expire_date']) < strtotime('today') || $coupon['status'] != 1;
@endphp
<article class="k-own-ticket {{ $isOut ? 'is-out' : '' }}">
    <div class="k-own-ticket__stub">
        @if ($isFree)
            <x-k.scene name="van" :height="54" />
            <strong class="is-words">{{ translate('free_Delivery') }}</strong>
        @else
            <strong class="k-num {{ mb_strlen($amounts['discount']) > 6 ? 'is-long' : '' }}">{{ $amounts['discount'] }}</strong>
        @endif
        <code>{{ $coupon['code'] }}</code>
    </div>
    <div class="k-own-ticket__paper">
        <header>
            <h4 dir="auto" title="{{ $coupon['title'] }}">{{ $coupon['title'] }}</h4>
            @if ($vendorOwnsCoupon)
                <form action="{{ route('vendor.coupon.update-status', [$coupon['id'], $coupon->status ? 0 : 1]) }}" method="post" id="coupon_status{{ $coupon['id'] }}-form" class="coupon_status_form">
                    @csrf
                    <label class="switcher">
                        <input type="checkbox" class="switcher_input toggle-switch-message" id="coupon_status{{ $coupon['id'] }}" name="status" value="1" {{ $coupon->status == 1 ? 'checked' : '' }}
                               aria-label="{{ translate('status') }} {{ $coupon['code'] }}"
                               data-modal-id="toggle-status-modal" data-toggle-id="coupon_status{{ $coupon['id'] }}"
                               data-on-image="coupon-status-on.png" data-off-image="coupon-status-off.png"
                               data-on-title="{{ translate('want_to_Turn_ON_Coupon_Status') . '?' }}" data-off-title="{{ translate('want_to_Turn_OFF_Coupon_Status') . '?' }}"
                               data-on-message="<p>{{ translate('if_enabled_this_coupon_will_be_available_on_the_website_and_customer_app') }}</p>"
                               data-off-message="<p>{{ translate('if_disabled_this_coupon_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                        <span class="switcher_control"></span>
                    </label>
                </form>
            @else
                <label class="switcher">
                    <input type="checkbox" class="switcher_input toggle-switch-input" {{ $coupon->status ? 'checked' : '' }} disabled aria-label="{{ translate('status') }} {{ $coupon['code'] }}">
                    <span class="switcher_control"></span>
                </label>
            @endif
        </header>
        <p class="k-own-ticket__terms">
            <span>{{ translate('minimum_purchase') }}: <b class="k-num">{{ $amounts['minimumPurchase'] }}</b></span>
            @if (!$isFree && $amounts['maximumDiscount'] !== null)<span>{{ translate('maximum_discount') }}: <b class="k-num">{{ $amounts['maximumDiscount'] }}</b></span>@endif
        </p>
        <x-k.term :from="$coupon['start_date']" :to="$coupon['expire_date']" />
        <footer>
            <span>{{ translate('it_was_used') }}: <b class="k-num">{{ number_format($coupon['order_count']) }}</b>@if ($coupon['limit']) <small>{{ translate('for_each_customer') }}: <span class="k-num">{{ number_format($coupon['limit']) }}</span></small>@endif</span>
            <span class="k-own-ticket__do">
                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon get-quick-view" data-id="{{ $coupon['id'] }}" title="{{ translate('view') }}" aria-label="{{ translate('view') }} {{ $coupon['code'] }}"><x-k.icon name="eye" :size="16" /></button>
                @if ($vendorOwnsCoupon)
                    <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon edit" href="{{ route('vendor.coupon.update', [$coupon['id']]) }}" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }} {{ $coupon['code'] }}"><x-k.icon name="edit" :size="16" /></a>
                    <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete delete-data" data-id="coupon-{{ $coupon['id'] }}" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }} {{ $coupon['code'] }}"><x-k.icon name="trash" :size="16" /></button>
                    <form action="{{ route('vendor.coupon.delete',[$coupon['id']]) }}" method="post" id="coupon-{{ $coupon['id'] }}">@csrf @method('delete')</form>
                @endif
            </span>
        </footer>
        @unless ($vendorOwnsCoupon)<p class="k-own-ticket__whose">{{ translate('a_coupon_of_the_platform_which_your_shop_does_not_change') }}<span>{{ translate('discount_bearer') }}: {{ \App\Services\CouponService::whoPaysInWords(coupon: $coupon) }}</span></p>@endunless
    </div>
</article>
