@use('App\Services\Reports\PlaceInWords')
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
    <x-sheet.head :title="translate('admin_Earning_Report')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}</td>
        <td> {{translate('duration')}}    </td>
        <td> {{translate('in-House_Earning')}}    </td>
        <td> {{translate('commission_Earning')}}</td>
        <td> {{translate('earn_From_Shipping')}}</td>
        <td> {{translate('deliveryMan_Incentive')}}</td>
        <td> {{translate('discount_Given')}}</td>
        <td> {{translate('VAT/TAX')}}</td>
        <td> {{translate('refund_Given')}}</td>
        <td> {{translate('total_Earning')}}</td>
    </tr>
        @foreach ($data['inhouseEarn'] as $key=>$earning)
            <tr>
                <td>{{$loop->iteration}} </td>
                <td>{{ PlaceInWords::of(place: $earning['duration']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['in_house_earning']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['commission_earning']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['earn_from_shipping']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['deliveryman_incentive']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['discount_given']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['vat_tax']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['refund_given']) }}</td>
                <td>{{orderMoney(order: $earning, amount: $earning['total_earning']) }}</td>
            </tr>
        @endforeach
    </thead>
</table>
