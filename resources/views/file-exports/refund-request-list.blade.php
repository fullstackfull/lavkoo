@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('refund_status') => translateIfKnown($data['status']),
            translate('total_refund_requests') => count($data['refundList']),
            translate('store_Name') => ($data['vendor'] ?? null)?->shop?->name,
            translate('Filter_By') => ($data['data-from'] ?? null) === 'admin' ? translateIfKnown($data['filter_By']) : null,
            ...SheetFacts::period(type: null, from: $data['from'] ?? null, to: $data['to'] ?? null),
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('refund_Order_List')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}    </td>
        <td> {{translate('order_ID')}}    </td>
        <td> {{translate('order_Date')}}</td>
        <td> {{translate('product_Information')}}    </td>
        <td> {{translate('product_Amount')}}</td>
        <td> {{translate('Refund_Amount')}}</td>
        <td> {{translate('customer_Name')}}    </td>
        @if(isset($data['data-from']) && $data['data-from'] == 'admin')
        <td> {{translate('store_Name')}}</td>
        @endif
        <td> {{translate('delivery_Name')}}</td>
        <td> {{translate('Refund_reason')}}</td>
    </tr>
    @foreach ($data['refundList'] as $key=>$item)
        @php($product =  json_decode($item?->orderDetails->product_details))
        <tr>
            <td> {{++$key}}    </td>
            <td> {{$item->order_id}}</td>
            <td> {{date('d M, Y h:i A',strtotime($item->order->created_at))}}</td>
            <td>
                {{$product->name ?? translate('product_not_found')}}
                <br>
                {{translate('qty')}}: {{$item?->quantity ?? $item?->orderDetails->qty}}
            </td>
            <td>
                {{ orderMoney(order: $item?->orderDetails, amount: $product->unit_price - getProductDiscount(product: (array)$product, price: $product->unit_price)) }}
            </td>
            <td> {{ orderMoney(order: $item, amount: $item->amount ?? 0) }}</td>
            <td> {{ucwords(($item?->customer?->f_name ?? translate('not_found')) .' '. $item?->customer?->l_name)}}    </td>
            @if(isset($data['data-from']) && $data['data-from'] == 'admin')
            <td> {{ucwords($item?->order?->seller_is == 'seller' ? ($item?->order?->seller?->shop?->name ?? translate('not_found')) : translate('inhouse'))}}</td>
            @endif
            <td> {{ucwords($item?->order?->delivery_type == 'self_delivery' ? (isset($item?->order?->deliveryMan) ? $item?->order?->deliveryMan?->f_name.' '.$item?->order?->deliveryMan?->l_name : translate('not_found')) : ($item?->order?->delivery_service_name ?: translate('not_found')))}}@if ($item?->order?->delivery_type !== 'self_delivery' && filled($item?->order?->third_party_delivery_tracking_id))<br>{{ translate('tracking_number') }}: {{ $item->order->third_party_delivery_tracking_id }}@endif    </td>
            <td> {{translate($item->refund_reason)}}</td>
        </tr>
    @endforeach
    </thead>
</table>
