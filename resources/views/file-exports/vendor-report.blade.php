@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('store') => SheetFacts::shop(shop: $data['vendor'] ?? null),
            ...SheetFacts::period(type: $data['dateType'] ?? null, from: $data['from'] ?? null, to: $data['to'] ?? null),
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('vendor_Report')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}</td>
        @if($data['vendor'] == 'all')
        <td> {{translate('vendor_Info')}}    </td>
        @endif
        <td> {{translate('total_Order_Amount')}}    </td>
        <td> {{translate('commission')}}</td>
        <td> {{translate('refund_Rate')}}</td>
    </tr>
    @foreach ($data['orders'] as $key=>$order)
        <tr>
            <td> {{++$key}}</td>
            @if($data['vendor'] == 'all')
                <td>
                    {{$order?->seller?->shop?->name ?? translate('data_not_found')}}
                    <br>
                    {{$order->seller?->f_name.' '.$order->seller?->l_name }}
                </td>
            @endif
            <td>{{ orderMoney(order: $order, amount: $order->total_order_amount) }}</td>
            <td>{{ orderMoney(order: $order, amount: $order->total_admin_commission) }}</td>
            <td>
                {{ $order->total_refund_amount !== null && $order->total_order_amount > 0 ? number_format(($order->total_refund_amount / $order->total_order_amount) * 100, 2) . '%' : '0%' }}
            </td>
        </tr>
    @endforeach
    </thead>
</table>
