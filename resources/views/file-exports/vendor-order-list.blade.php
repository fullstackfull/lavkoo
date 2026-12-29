@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('vendor_Info') => [
            translate('Shop_Name') => $data['shop']->name,
            translate('shop_Phone') => $data['shop']->contact,
            translate('shop_address') => $data['shop']->address,
            translate('total_Order') => count($data['orders']),
        ],
        translate('order_Status') => SheetFacts::side(counts: collect($data['statusArray'])->mapWithKeys(fn (int|string $count, string $status): array => [translate($status === 'failed' ? 'failed_to_deliver' : $status) => $count])->all()),
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('vendor_Order_List')" :facts="$facts"/>
    <tr>
        <th> {{translate('SL')}}    </th>
        <th> {{translate('Order_ID')}}    </th>
        <th> {{translate('Order_Date')}}    </th>
        <th> {{translate('customer_Name')}}    </th>
        <th> {{translate('Total_Amount')}}    </th>
        <th> {{translate('Payment_Status')}}</th>
        <th> {{translate('Order_Status')}}</th>
    </tr>
    </thead>

    <tbody>
    @foreach ($data['orders'] as $key=>$order)
        <tr>
            <td> {{++$key}}	</td>
            <td> {{$order->id}}	</td>
            <td> {{date('d M, Y h:i A',strtotime($order->created_at))}}</td>
            <td> {{ucwords($order->is_guest == 0 ? nameForItsReaders(($order?->customer?->f_name ?? translate('not_found')) .' '. $order?->customer?->l_name) : translate('guest_customer'))}}	</td>
            <td> {{orderMoney(order: $order, amount: $order['order_amount'] ?? 0)}}</td>
            <td> {{translate($order->payment_status)}}</td>
            <td> {{translate($order->order_status)}}</td>
        </tr>
    @endforeach
    </tbody>
</table>
