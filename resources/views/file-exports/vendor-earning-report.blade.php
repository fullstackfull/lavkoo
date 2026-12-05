<html>
<table>
    <thead>
    <tr>
        <th>{{translate('vendor_Earning_Report')}}</th>
    </tr>
    <tr>

        <th>{{ translate('filter_Criteria') .' '.'-'}}</th>
        <th></th>
        <th>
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
        <td> {{translate('vendor_Info')}}    </td>
        <td> {{translate('earn_From_Order')}}    </td>
        <td> {{translate('earn_From_Shipping')}}</td>
        <td> {{translate('deliveryman_Incentive')}}</td>
        <td> {{translate('commission_Given')}}</td>
        <td> {{translate('discount_Given')}}</td>
        <td> {{translate('tax_Collected')}}</td>
        <td> {{translate('refund_Given')}}</td>
        <td> {{translate('total_Earning')}}</td>
    </tr>
   @foreach($data['vendorEarnTable'] as $key=>$seller_earn)
        <tr>
            <td>{{$loop->iteration++}}</td>
            <td>{{ $seller_earn['vendor_info'] }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['earn_from_order']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['earn_from_shipping']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['deliveryman_incentive']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['commission_given']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['discount_given']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['tax_collected']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['refund_given']) }}</td>
            <td>{{orderMoney(order: $seller_earn, amount: $seller_earn['total_earning']) }}</td>
        </tr>
    @endforeach
    </thead>
</table>
</html>
