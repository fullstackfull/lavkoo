<html>
<table>
    <thead>
    <tr>
        <th>{{translate('vendor_Report')}}</th>
    </tr>
    <tr>
        <th>{{ translate('filter_Criteria') .' '.'-'}}</th>
        <th></th>
        <th>
            {{translate('search_Bar_Content').' '.'-'.' '. $data['search'] ?? 'N/A'}}
            <br>
            {{translate('store').' '.'-'.' '.ucwords(($data['vendor'] != 'all') ? $data['vendor']?->shop->name : translate('all') )}}
            <br>
            {{translate('date_type').' '.'-'.' '.translate($data['dateType'])}}
            <br>
            @if($data['from'] && $data['to'])
                {{translate('from').' '.'-'.' '.date('d M, Y',strtotime($data['from']))}}
                <br>
                {{translate('to').' '.'-'.' '.date('d M, Y',strtotime($data['to']))}}
                <br>
            @endif
        </th>
    </tr>
    <tr>
        <td> {{translate('SL')}}</td>
        @if($data['vendor'] == 'all')
        <td> {{translate('vendor_Info')}}    </td>
        @endif
        <td> {{translate('total_Order')}}    </td>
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
</html>
