{{--
    Shipments of one order, as the customer sees them: one order, several parcels. Provider names and
    internal references are never shown. Renders nothing for an order with no provider shipments.
--}}
@php($fulfillmentView = app(\App\Services\Fulfillment\CustomerFulfillmentPresenter::class)->forOrder((int) $orderId))
@if ($fulfillmentView)
    <section class="lk-pane lk-parcels" data-order-shipments>
        <div class="lk-pane__head">
            <h2 class="lk-pane__title">{{ translate('your_shipments') }}</h2>
            <span>{{ $fulfillmentView['status_label'] }}</span>
        </div>
        @if ($fulfillmentView['notice'])
            <p class="lk-parcels__notice">{{ count($fulfillmentView['shipments']) > 1 ? $fulfillmentView['notice'] : translate('this_parcel_holds_a_part_of_your_order_only') }}</p>
        @endif
        <ol>
            @foreach ($fulfillmentView['shipments'] as $shipment)
                <li class="lk-parcel">
                    <x-lk.scene :name="$shipment['status'] === 'delivered' ? 'parcel_open' : 'parcel'" :height="78" />
                    <div>
                        <h3>{{ translate('shipment') }} <bdi>{{ $shipment['shipment_number'] }}</bdi></h3>
                        <p @class(['lk-state', 'is-good' => $shipment['status'] === 'delivered', 'is-back' => in_array($shipment['status'], ['returned', 'delayed']), 'is-waiting' => in_array($shipment['status'], ['on_the_way', 'preparing', 'confirmed'])])>
                            <x-lk.icon :name="match ($shipment['status']) { 'delivered' => 'check-circle', 'returned' => 'undo', 'delayed' => 'clock', 'on_the_way' => 'truck', default => 'gift' }" />{{ $shipment['status_label'] }}
                        </p>
                        <ul>
                            @foreach ($shipment['items'] as $item)
                                <li><span dir="auto">{{ $item['name'] }}</span> <bdi>× {{ $item['quantity'] }}</bdi></li>
                            @endforeach
                        </ul>
                        @isset ($shipment['sent_by'])
                            <p class="lk-parcel__number">{{ translate('sent_by') }} <bdi>{{ $shipment['sent_by'] }}</bdi></p>
                        @endisset
                        @if ($shipment['tracking_number'])
                            <p class="lk-parcel__number">{{ translate('tracking_number') }}
                                @if ($shipment['tracking_url'])
                                    <a href="{{ $shipment['tracking_url'] }}" target="_blank" rel="noopener noreferrer"><bdi>{{ $shipment['tracking_number'] }}</bdi><x-lk.icon name="external" size="16" /></a>
                                @else
                                    <bdi>{{ $shipment['tracking_number'] }}</bdi>
                                @endif
                            </p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    </section>
@endif
