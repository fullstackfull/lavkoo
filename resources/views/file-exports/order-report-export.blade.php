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
    <x-sheet.head :title="translate('order_report')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}</td>
        <td> {{translate('order_ID')}}    </td>
        <th>{{translate('total_Amount')}}</th>
        <th>{{translate('Due_Amount')}}</th>
        <th>{{translate('Return_Amount')}}</th>
        <td> {{translate('product_Discount')}}</td>
        <td> {{translate('coupon_Discount')}}</td>
        <td> {{translate('referral_Discount')}}</td>
        <td> {{translate('shipping_Charge')}}</td>
        <td> {{translate('VAT/TAX')}}</td>
        <td> {{translate('commission')}}</td>
        <td> {{translate('deliveryman_incentive')}}</td>
        <td> {{translate('status')}}</td>
    </tr>
    @foreach ($data['orders'] as $key=>$item)
        <tr>
            <td> {{++$key}} </td>
            <td> {{$item['id']}} </td>
            <td>{{ orderMoney(order: $item, amount: $item->order_amount + $item->edit_due_amount - $item->edit_return_amount) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->edit_due_amount ?? 0) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->edit_return_amount ?? 0) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->details_sum_discount ?? 0) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->discount_amount ?? 0) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->refer_and_earn_discount ?? 0) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->shipping_cost - ($item->extra_discount_type == 'free_shipping_over_order_amount' ? $item->extra_discount : 0)) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item?->total_tax_amount ?? $item?->details_sum_tax) }}</td>
            <td>{{ orderMoney(order: $item, amount: $item->admin_commission ?? 0) }}</td>
            <td>{{ ($item->delivery_type=='self_delivery' && $item->delivery_man_id) ? orderMoney(order: $item, amount: $item->deliveryman_charge ?? 0) : orderMoney(order: $item, amount: 0) }}</td>
            <td>{{translate($item['order_status'])}}</td>
        </tr>
    @endforeach
    </thead>
</table>
