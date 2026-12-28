@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('Customer_Info') => [
            translate('customer_Name') => SheetFacts::person(person: $data['customer'] ?? null),
            translate('Customer_Email') => $data['customer']->email,
            translate('customer_Phone') => $data['customer']->phone,
            translate('total_Order') => count($data['orders']),
        ],
        translate('filter_Criteria') => [
            translate('search') => $data['searchValue'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('customer_Order_List')" :facts="$facts"/>
        <tr>
            <th> {{translate('SL')}}    </th>
            <th> {{translate('Order_ID')}}    </th>
            <th> {{translate('Order_Date')}}    </th>
            <th> {{translate('Store_Name')}}    </th>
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
                <td> {{ucwords($order?->seller_is == 'seller' ? ($order?->seller?->shop->name ?? translate('not_found')) : translate('inhouse'))}}	</td>
                <td> {{orderMoney(order: $order, amount: $order['order_amount'] ?? 0)}}</td>
                <td> {{translate($order->payment_status)}}</td>
                <td> {{translate($order->order_status)}}</td>
            </tr>
        @endforeach
    </tbody>
</table>
