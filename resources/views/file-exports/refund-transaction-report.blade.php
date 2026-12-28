@php
    $facts = [
        translate('filter_Criteria') => [
            translate('payment_Method') => translateIfKnown($data['paymentMethod'] ?? 'all'),
            translate('search') => $data['searchValue'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('refund_Transaction_Report_List')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}</td>
        <th>{{translate('Product_Image')}}</th>
        <th>{{translate('product_Name')}}</th>
        <th>{{translate('refund_ID')}}</th>
        <th>{{translate('order_ID')}}</th>
        <th>{{translate('shop_Name')}}</th>
        <th>{{translate('payment_Method')}}</th>
        <th>{{translate('payment_Status')}}</th>
        <th>{{translate('paid_By')}}</th>
        <th>{{translate('amount')}}</th>
        <th>{{translate('transaction_type')}}</th>
    </tr>
    @foreach ($data['transactions'] as $key=>$transaction)
        <tr>
            <td> {{++$key}} </td>
            <td></td>
            <td>{{ isset($transaction->orderDetails->product->name) ? Str::limit($transaction->orderDetails->product->name, 40) : translate('data_not_found') }}
            </td>
            <td>{{$transaction->refund_id}}</td>
            <td>{{$transaction->order_id}}</td>
            <td>
                {{$transaction->order->seller_is == 'seller' && $transaction->order->seller ? $transaction->order->seller->shop->name : translate('inhouse')}}
            </td>
            <td>
                {{translate(str_replace('_',' ',$transaction->payment_method))}}
            </td>
            <td>
                {{translate(str_replace('_',' ',$transaction->payment_status))}}
            </td>
            <td>
                {{translate($transaction->paid_by)}}
            </td>
            <td>
                {{orderMoney(order: $transaction, amount: $transaction->amount)}}
            </td>
            <td>
                {{ $transaction->transaction_type == 'Refund' ? translate('refunded') : translateIfKnown(str_replace('_',' ',$transaction->transaction_type))}}
            </td>
        </tr>
    @endforeach
    </thead>
</table>
