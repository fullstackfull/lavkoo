{{-- What lies between the shop and whoever writes: their last orders here, or those a rider carries. Expects `lastChatUser`, `userType` and `between`, what App\Services\Vendor\WhatLiesBetween answers. --}}
@php
    $isCustomer = $userType == 'customer';
    $phone = (str_starts_with((string) $lastChatUser['phone'], '+') ? '' : $lastChatUser['country_code']) . $lastChatUser['phone'];
@endphp
<div class="k-between__head">
    @if ($between)
        <h3>
            {{ translate($isCustomer ? 'what_they_ordered_from_you' : 'orders_they_carry_for_you') }}@if ($between['many']): <span class="k-num">{{ number_format($isCustomer ? $between['many'] : $between['onTheWay']) }}</span>@endif
        </h3>
        @if ($isCustomer && $between['many'] > $between['last']->count())<a href="{{ route('vendor.orders.list', ['status' => 'all', 'filter' => 'all', 'customer_id' => $lastChatUser['id']]) }}">{{ translate('all_their_orders') }}</a>@endif
    @endif
    @if ($lastChatUser['phone'])<a class="k-between__phone" id="profile_phone" href="tel:{{ $phone }}"><x-k.icon name="phone" :size="16" /> <bdi dir="ltr">{{ $phone }}</bdi></a>@endif
</div>
@if ($between && $between['last']->isEmpty())
    <p class="k-between__none">{{ translate($isCustomer ? 'they_ordered_nothing_from_your_shop_yet' : 'they_carried_nothing_for_you_yet') }}</p>
@elseif ($between)
    <ol class="k-between__parcels">
        @foreach ($between['last'] as $order)
            <li>
                <a href="{{ route('vendor.orders.details', [$order['id']]) }}" aria-label="{{ translate('order') }} {{ $order['id'] }}">
                    <span class="k-between__goods" data-k-many="{{ min($order->details->count(), 2) }}">@foreach ($order->details->take(2) as $line)<img src="{{ getStorageImages(path: $line->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="60" loading="lazy">@endforeach</span>
                    <span class="k-between__said">
                        <b class="k-num">{{ $order['id'] }}</b>
                        <span class="k-between__sum k-num">{{ orderMoney(order: $order, amount: $order['order_amount']) }}</span>
                        @include('vendor-views.order.partials._state', ['status' => $order['order_status']])
                        <small>{{ dateForItsReaders($order['created_at'], $order['created_at']->isCurrentYear() ? 'j M' : 'j M Y') }}</small>
                    </span>
                </a>
            </li>
        @endforeach
    </ol>
@endif
