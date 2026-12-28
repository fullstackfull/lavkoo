{{-- The first letter of an order: how far it is, the button that follows it, who sells it and how it is paid, and its receipt. --}}
@use('App\Models\Order')
@use('App\Models\Shop')
@use('App\Models\User')
@use('App\Services\Analytics\Support\ShareLink')
@use('App\Services\Notification\LetterLook')
@php
    $order = Order::find($id);
    $shop = $order->seller_is === 'seller' ? Shop::where('seller_id', $order->seller_id)->first() : null;
    $userPhone = $order->is_guest
        ? ($order['shipping_address_data'] ?: $order['billing_address_data'])->phone
        : User::find($order->customer_id)->phone;
    $trackingLink = app(ShareLink::class)->forTransactionalEmail(route('track-order.result', ['order_id' => $order->id, 'phone_number' => $userPhone]), 'order_confirmation');
@endphp
<x-letter :title="translate('Order_Placed')" :glimpse="translate('order_number') . ': ' . $id">
    <x-letter.opening scene="parcel" :number="translate('order_number') . ': ' . $id">
        {{ translate('thanks_for_the_order') }}
        <x-slot:under>
            <x-letter.road :stations="[translate('letter_road_received'), translate('letter_road_prepared'), translate('letter_road_on_the_way'), translate('letter_road_with_you')]"/>
        </x-slot:under>
    </x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('You_can_track_your_order_by_clicking_the_below_button') }}</p>
        <x-letter.press :href="$trackingLink">{{ translate('track_your_order') }}</x-letter.press>
        <x-letter.paper>
            <x-letter.facts :facts="[translate('sold_by') => $shop?->name ?? translate('Inhouse_Products')]"/>
            @include('admin-views.business-settings.email-template.partials-design.order-facts', ['data' => ['order' => $order]])
            @include('admin-views.business-settings.email-template.partials-design.order-figures', ['data' => ['order' => $order], 'template' => ['order_information_status' => 1]])
        </x-letter.paper>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
