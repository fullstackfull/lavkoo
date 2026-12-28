@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            ...SheetFacts::period(type: $data['dateType'] ?? null, from: $data['from'] ?? null, to: $data['to'] ?? null),
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('vendor_Earning_Report')" :facts="$facts"/>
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
            <td>{{$loop->iteration}}</td>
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
