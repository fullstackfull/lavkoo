{{-- The label of the parcel: from whom, to whom, and where the bill goes. Expects $order, $shippingAddress, $billing, $physicalProduct and $totalDelivered. --}}
@php
    use App\Services\Orders\FileOfAnOrder;

    $shop = $order->seller?->shop;
@endphp
<section class="k-order__label k-packs__label" aria-label="{{ translate('shipping_address') }}">
    @if(!empty((array) $shippingAddress))
        @include('vendor-views.order.partials.details._address', ['copy' => $shippingAddress, 'heading' => translate('shipping_address'), 'window' => 'shippingAddressUpdateModal'])
    @elseif($physicalProduct)
        <p class="k-order__nobody">{{translate('no_shipping_address_found')}}</p>
    @endif
    @if (getWebConfig('map_api_status') == 1 && isset($shippingAddress->latitude) && isset($shippingAddress->longitude))
        @if (FileOfAnOrder::hasAPlace($shippingAddress))
            <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-toggle="modal" data-target="#locationModal"><x-k.icon name="pin" :size="16" /> {{ translate('On_Map') }}</button>
        @endif
    @endif
    @if($order['payment_method'] == 'cash_on_delivery' && $order['bring_change_amount'] > 0)
        <p class="k-order__change"><x-k.icon name="coins" :size="18" /> <span>{{ translate('Please_bring') }} <b class="k-num">{{ amountWithCode(amount: $order['bring_change_amount'], currencyCode: $order['bring_change_amount_currency']) }}</b> {{ translate('in_change_for_the_customer_when_making_the_delivery') }}</span></p>
    @endif
    @if(getWebConfig(name: 'order_verification'))
        <p class="k-order__code">{{translate('order_verification_code')}} <b class="k-num" dir="ltr">{{$order['verification_code'] }}</b></p>
    @endif
    @if(!empty((array) $billing))
        @if (FileOfAnOrder::isTheSameAddress($shippingAddress, $billing))
            <details class="k-order__same">
                <summary><span>{{ translate('billing_address') }} <small>{{ translate('is_the_same_address') }}</small></span> <x-k.icon name="chevron-down" :size="16" /></summary>
                @include('vendor-views.order.partials.details._address', ['copy' => $billing, 'heading' => translate('billing_address'), 'window' => 'billingAddressUpdateModal'])
            </details>
        @else
            @include('vendor-views.order.partials.details._address', ['copy' => $billing, 'heading' => translate('billing_address'), 'window' => 'billingAddressUpdateModal'])
        @endif
    @endif
    <div class="k-packs__sender">
        @if($order->seller_is == 'admin')
            <img src="{{ getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop') }}" alt="" width="44" height="44">
            <p><small>{{ translate('the_sender') }}</small> <b dir="auto">{{ getInHouseShopConfig(key: 'name') }}</b> <span>{{translate('orders_Served')}}: <span class="k-num">{{ $totalDelivered }}</span></span></p>
        @elseif(!empty($shop))
            <img src="{{ getStorageImages(path:$order->seller->shop->image_full_url , type: 'backend-basic') }}" alt="" width="44" height="44">
            <p>
                <small>{{ translate('the_sender') }}</small> <b dir="auto">{{ $order->seller->shop->name }}</b>
                <span><bdi class="k-num" dir="ltr">{{ $order->seller->shop->contact }}</bdi></span>
                <span dir="auto">{{ $order->seller->shop->address }}</span>
                <span>{{translate('orders_Served')}}: <span class="k-num">{{ $totalDelivered }}</span></span>
            </p>
        @else
            <p>{{ translate('no_shop_found') }}</p>
        @endif
    </div>
</section>
