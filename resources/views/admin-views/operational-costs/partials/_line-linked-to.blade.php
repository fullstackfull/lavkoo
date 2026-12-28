{{-- What a line of an invoice was found to be about. Expects $item, $shipments, $channelOrders, $products. --}}
@if ($item->provider_fulfillment_id)
    <span>{{ translate('shipment') }}: <a href="{{ route('admin.fulfillment-providers.fulfillments.show', $item->provider_fulfillment_id) }}"><bdi>{{ $shipments[$item->provider_fulfillment_id] ?? '#' . $item->provider_fulfillment_id }}</bdi></a></span>
@elseif ($item->external_order_mapping_id)
    <span>{{ translate('channel_order') }}: <a href="{{ route('admin.operational-costs.profit.order', ['type' => 'channel_order', 'id' => $item->external_order_mapping_id]) }}"><bdi>{{ $channelOrders[$item->external_order_mapping_id]->external_order_id ?? '#' . $item->external_order_mapping_id }}</bdi></a></span>
@elseif ($item->order_id)
    <span>{{ translate('order') }}: <a href="{{ route('admin.operational-costs.profit.order', ['type' => 'order', 'id' => $item->order_id]) }}">#{{ $item->order_id }}</a></span>
@elseif ($item->product_id)
    <span>{{ translate('product') }} #{{ $item->product_id }}@isset($products[$item->product_id]) <bdi>{{ $products[$item->product_id] }}</bdi>@endisset</span>
    @if ($item->purchase_order_item_id)<span>{{ translate('purchase_order_line') }} #{{ $item->purchase_order_item_id }}</span>@endif
@else
    <span class="is-warning">{{ translate('not_linked') }}</span>
    @if ($item->external_reference)<small>{{ translate('the_reference_did_not_identify_exactly_one_shipment_or_order') }}</small>@endif
@endif
