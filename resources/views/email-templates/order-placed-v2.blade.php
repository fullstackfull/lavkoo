@use('App\Models\Order')
@use('App\Models\Shop')
@use('App\Models\User')
@use('App\Services\Analytics\Support\ShareLink')
@php
    $order = Order::find($id);
    $shop = $order->seller_is === 'seller' ? Shop::where('seller_id', $order->seller_id)->first() : null;
    $userPhone = $order->is_guest
        ? ($order['shipping_address_data'] ?: $order['billing_address_data'])->phone
        : User::find($order->customer_id)->phone;
    $trackingLink = app(ShareLink::class)->forTransactionalEmail(route('track-order.result', ['order_id' => $order->id, 'phone_number' => $userPhone]), 'order_confirmation');
@endphp
<x-letter :title="translate('Order_Placed')">
    <div class="lk-mail-body">
        <x-letter.opening icon="order">{{ translate('thanks_for_the_order') }}</x-letter.opening>
        <h2>{{ translate('Your_Order_ID') }}</h2>
        <div class="lk-mail-code" dir="ltr">{{ $id }}</div>
        <div class="lk-mail-panel">
            <h3>{{ translate('vendor_details') }}</h3>
            <div>{{ $shop?->name ?? translate('Inhouse_Products') }}</div>
            <h3>{{ translate('payment_details') }}</h3>
            <div>{{ translateIfKnown(str_replace('_', ' ', $order->payment_method)) }}</div>
            <div>{{ $order->payment_status === 'paid' ? translate('paid') : translate('unpaid') }}</div>
            <div class="lk-mail-quiet"><span dir="ltr">{{ date('Y-m-d H:i', strtotime($order['created_at'])) }}</span></div>
            @include('admin-views.business-settings.email-template.partials-design.order-figures', ['data' => ['order' => $order], 'template' => ['order_information_status' => 1]])
        </div>
        <p>{{ translate('You_can_track_your_order_by_clicking_the_below_button') }}</p>
        <div class="lk-mail-action">
            <a href="{{ $trackingLink }}" rel="noreferrer">{{ translate('track_your_order') }}</a>
        </div>
    </div>
    <x-letter.closing/>
</x-letter>
