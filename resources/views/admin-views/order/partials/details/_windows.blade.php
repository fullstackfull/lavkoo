{{-- Everything that opens over the page of an order. --}}
@foreach($order->details as $detail)
    @php($sold = $detail?->productAllStatus ?? json_decode($detail->product_details, true))
    @if(isset($sold['digital_product_type']) && $sold['digital_product_type'] == 'ready_after_sell')
        @include('admin-views.order.partials.details._file-window')
    @endif
@endforeach

@if ($order->verificationImages && count($order->verificationImages)>0)
    <div class="modal fade k-order__gallery" id="order_verification_modal" tabindex="-1" role="dialog" aria-modal="true" aria-label="{{translate('order_verification_images')}}" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen" role="document">
            <div class="modal-content">
                <button type="button" class="k-dialog__close is-on-night" data-bs-dismiss="modal" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
                <ul>
                    @foreach ($order->verificationImages as $image)
                        <li><img src="{{ getStorageImages(path: $image->image_full_url , type: 'backend-basic') }}" alt="{{ translate('order_verification') }} {{ $loop->iteration }}"></li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

@if(!empty((array) $shippingAddress))
    @include('admin-views.order.partials.details._address-drawer', ['copy' => $shippingAddress, 'kind' => 'shipping', 'drawer' => 'shippingAddressUpdateModal', 'heading' => translate('shipping_address'),
        'canvas' => 'location_map_canvas_shipping', 'search' => 'pac-input', 'ids' => ['street' => 'address', 'latitude' => 'latitude', 'longitude' => 'longitude']])
@endif
@if($billing)
    @include('admin-views.order.partials.details._address-drawer', ['copy' => $billing, 'kind' => 'billing', 'drawer' => 'billingAddressUpdateModal', 'heading' => translate('billing_address'),
        'canvas' => 'location_map_canvas_billing', 'search' => 'billing-pac-input', 'ids' => ['street' => 'billing_address', 'latitude' => 'billing_latitude', 'longitude' => 'billing_longitude']])
@endif

@if(getWebConfig('map_api_status') ==1 && !empty((array) $shippingAddress))
    <x-k.dialog id="locationModal" size="wide" :title="translate('location_on_Map')" :lead="$shippingAddress->address ?? ($billing->address ?? null)">
        <div class="modal-body"><div class="location-map k-order__map" id="location-map"><div id="location_map_canvas"></div></div></div>
    </x-k.dialog>
@endif

@if(getWebConfig(name: 'delivery_syria')['status'] ?? false)
    @include('admin-views.order._delivery-syria-dispatch-modal')
@endif

<x-k.dialog id="third_party_delivery_service_modal" size="narrow" scene="van_drive" :title="translate('a_courier_company')" :lead="translate('the_customer_sees_the_company_and_the_number_with_the_order')">
    <form action="{{route('admin.orders.update-deliver-info')}}" method="POST">
        @csrf
        <input type="hidden" name="order_id" value="{{$order['id']}}">
        <div class="modal-body k-order__fields is-one">
            <x-k.field :label="translate('delivery_service_name')" for="k-company" required>
                <input class="form-control" type="text" name="delivery_service_name" value="{{$order['delivery_service_name']}}" id="k-company" dir="auto" required>
            </x-k.field>
            <x-k.field :label="translate('tracking_id') . ' (' . translate('optional') . ')'" for="k-tracking">
                <input class="form-control" type="text" name="third_party_delivery_tracking_id" value="{{$order['third_party_delivery_tracking_id']}}" id="k-tracking" dir="auto">
            </x-k.field>
        </div>
        <div class="modal-footer">
            <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
            <button class="k-btn k-btn--primary" type="submit">{{translate('update')}}</button>
        </div>
    </form>
</x-k.dialog>

@if($order['order_status'] != 'delivered' && $physicalProduct)
    @include('admin-views.order.partials.details._riders')
@endif

@if (strlen((string) $order['order_note']) > 250)
    <x-k.dialog id="orderNoteModal" :title="translate('order_note')"><div class="modal-body"><p class="k-order__long" dir="auto">{{ $order['order_note'] }}</p></div></x-k.dialog>
@endif
@if(strlen((string) $order?->payment_note) > 250)
    <x-k.dialog id="paymentNoteModal" :title="translate('Payment_Note')"><div class="modal-body"><p class="k-order__long" dir="auto">{{ $order?->payment_note }}</p></div></x-k.dialog>
@endif
@if (strlen((string) ($order?->latestEditHistory?->order_due_payment_info['payment_note'] ?? '')) > 250)
    <x-k.dialog id="paymentNoteModal-payment_note" :title="translate('Payment_Note')"><div class="modal-body"><p class="k-order__long" dir="auto">{{ $order->latestEditHistory->order_due_payment_info['payment_note'] }}</p></div></x-k.dialog>
@endif

<div class="modal fade" id="quick-view" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content" id="quick-view-modal"></div>
    </div>
</div>

@include('admin-views.order.partials.modal.order-edit-due-amount-mark-as-paid', ['order' => $order])
@include('admin-views.order.partials.modal.order-edit-due-amount-switch-to-cod', ['order' => $order])
@include('admin-views.order.partials.modal.order-edit-return-amount-modal', ['order' => $order])
@include('admin-views.order.partials.modal._confirm-edit-order')
@include('admin-views.order.partials.offcanvas._edit-products-offcanvas', ['order' => $order])
