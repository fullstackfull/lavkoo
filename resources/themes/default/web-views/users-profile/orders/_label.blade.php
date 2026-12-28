{{-- The address as the label on the parcel: from the shop, to whom. --}}
@use('App\Services\Address\AddressSnapshotLines')
@if( $order->order_type == 'default_type')
    @php($shipping = $order->shippingAddressSnapshot())
    @php($billing = $order->billingAddressSnapshot())
    @if($shipping || $billing)
        <section class="lk-waybill" aria-label="{{ translate('shipping_address') }}">
            @if($shipping)
                <div class="lk-waybill__to">
                    <h2>{{ translate('shipping_address') }}</h2>
                    <address>
                        <strong dir="auto">{{ $shipping['contact_person_name'] ?? '' }}</strong>
                        <span dir="auto">{{ $shipping['address'] ?? '' }}</span>
                        <span>@foreach(AddressSnapshotLines::location($shipping) as $line)<bdi title="{{ translate($line['label']) }}">{{ $line['value'] }}</bdi>@endforeach</span>
                        <bdi dir="ltr">{{ $shipping['phone'] ?? '' }}</bdi>
                    </address>
                </div>
            @endif
            @if($billing)
                <div class="lk-waybill__bill">
                    <h2>{{ translate('billing_address') }}</h2>
                    @if(AddressSnapshotLines::same($billing, $shipping))
                        <p>{{ translate('same_as_shipping_address') }}</p>
                    @else
                        <address>
                            <strong dir="auto">{{ $billing['contact_person_name'] ?? '' }}</strong>
                            <span dir="auto">{{ $billing['address'] ?? '' }}</span>
                            <span>@foreach(AddressSnapshotLines::location($billing) as $line)<bdi title="{{ translate($line['label']) }}">{{ $line['value'] }}</bdi>@endforeach</span>
                            <bdi dir="ltr">{{ $billing['phone'] ?? '' }}</bdi>
                        </address>
                    @endif
                </div>
            @endif
            <span class="lk-waybill__number"><bdi>#{{ $order->id }}</bdi></span>
        </section>
    @endif
@endif
