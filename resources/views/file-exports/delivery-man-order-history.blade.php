@php
    $account = $data['rider_account'] ?? null;
    $earnings = [
        [translate('total_Earning') => riderMoneyOfEach(account: $account, figure: 'total_earn') ?? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $data['total_earn'] ?? 0))],
        null,
        [translate('withdrawable_balance') => riderMoneyOfEach(account: $account, figure: 'withdrawable_balance') ?? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $data['withdrawable_balance'] ?? 0))],
        null,
        [translate('already_Withdrawn') => riderMoneyOfEach(account: $account, figure: 'total_withdraw') ?? setCurrencySymbol(amount: usdToDefaultCurrency(amount: $data['delivery_man']?->wallet?->total_withdraw ?? 0))],
    ];
    $facts = [
        translate('delivery_Man_Information') => [
            translate('name') => $data['delivery_man']['f_name'] . ' ' . $data['delivery_man']['l_name'],
            translate('rating') => isset($data['delivery_man']?->rating[0]?->average) ? number_format($data['delivery_man']?->rating[0]?->average, 1) : 0,
            translate('total_Order') => $data['totalOrders'],
        ],
        ...$data['type'] === 'earn' ? [translate('earning_Analytics') => $earnings] : [translate('filter_Criteria') => [translate('search') => $data['search'] ?? null]],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate($data['type'] == 'earn' ? 'earnings_of_the_delivery_man' : 'delivery_Man_Order_List')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}    </td>
        <td> {{translate('order_ID')}}</td>
        <td> {{translate('order_Date')}}</td>
        @if ($data['type'] != 'earn')
        <td> {{translate('Total_Item')}}</td>
        @endif
        @if ($data['type'] == 'earn')
            <td> {{translate('earnings')}}</td>
        @endif
        <td> {{translate($data['type'] == 'earn' ? 'earning_status' : 'payment_status')}}</td>
        @if ($data['type'] == 'earn')
            <td> {{translate('payment_method')}}</td>
        @endif
        <td> {{translate('order_Status')}}</td>
    </tr>
    @foreach ($data['orders'] as $key=>$item)
        <tr>
            <td> {{++$key}}    </td>
            <td> {{$item->id}} </td>
            <td> {{ date_format( $item->created_at, 'd M ,Y, h:i:s A') }} </td>
            @if ($data['type'] != 'earn')
            <td> {{$item->total_qty}} </td>
            @endif
            @if ($data['type'] == 'earn')
                <td> {{ orderMoney(order: $item, amount: $item?->deliveryman_charge ?? 0) }}</td>
            @endif
            @if ($data['type'] == 'earn')
                <td> {{translate($item->order_status == 'delivered' && $item->payment_status == 'paid' ? 'earning_received' : 'not_received')}} </td>
            @else
                <td> {{translate($item->payment_status)}} </td>
            @endif
            @if ($data['type'] == 'earn')
                <td>{{translate($item->payment_method)}}</td>
            @endif
            <td> {{translate($item->order_status)}}</td>
        </tr>
    @endforeach
    </thead>
</table>
