@use('App\Services\Documents\SheetFacts')
@php
    $facts = [
        translate('filter_Criteria') => [
            translate('status') => translateIfKnown($data['status'] ?? 'all'),
            translate('store') => SheetFacts::shop(shop: $data['vendor'] ?? null),
            translate('customer') => $data['customer'] === null ? translate('no_customer_found') : SheetFacts::person(person: $data['customer'] ?? null) ?? translate('All_Customers'),
            ...SheetFacts::period(type: $data['dateType'] ?? null, from: $data['from'] ?? null, to: $data['to'] ?? null),
            translate('search') => $data['search'] ?? null,
        ],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('order_Transaction_Report_List')" :facts="$facts"/>
    <tr>
        <td> {{translate('SL')}}</td>
        <td> {{translate('order_ID')}}    </td>
        @if(isset($data['data-from']) && $data['data-from'] == 'admin')
        <td> {{translate('shop_Name')}}    </td>
        @endif
        <td> {{translate('customer_Name')}}</td>
        <td> {{translate('total_Product_Amount')}}</td>
        <td> {{translate('product_Discount')}}</td>
        <td> {{translate('coupon_Discount')}}</td>
        <td> {{translate('referral_Discount')}}</td>
        <td> {{translate('discounted_Amount')}}</td>
        <td> {{translate('VAT/TAX')}}</td>
        <td> {{translate('shipping_Charge')}}</td>
        <td> {{translate('order_Amount')}}</td>
        <td> {{translate('Due_Amount')}}</td>
        <td> {{translate('Return_Amount')}}</td>
        <td> {{translate('delivered_By')}}</td>
        <td> {{translate('deliveryman_Incentive')}}</td>
        <td> {{translate('admin_Discount')}}</td>
        <td> {{translate('vendor_Discount')}}</td>
        <td> {{translate('admin_Commission')}}</td>
        @if(isset($data['data-from']) && $data['data-from'] == 'admin')
            <td> {{translate('admin_Net_Income')}}</td>
        @endif
        <td> {{translate('vendor_Net_income')}}</td>
        <td> {{translate('payment_Method')}}</td>
        <td> {{translate('payment_Status')}}</td>
    </tr>
    @foreach($data['transactions'] as $key => $transaction)
        <tr>
            <td>{{ $key }}</td>
            <td>
                <a class="title-color" href="{{ route('admin.orders.details', ['id' => $transaction['order_id']]) }}">
                    {{ $transaction['order_id'] }}
                </a>
            </td>
            @if(isset($data['data-from']) && $data['data-from'] == 'admin')
                <td>
                    {{ $transaction['shop_name'] }}
                </td>
            @endif
            <td>
                @if (!$transaction['is_guest'] && isset($transaction['customer_name']))
                    {{ $transaction['customer_name']  }}
                @elseif($transaction['is_guest'])
                    {{ translate('guest_customer') }}
                @else
                    {{translate('not_found')}}
                @endif
            </td>
            <td>
                {{ orderMoney(order: $transaction, amount: $transaction['total_product_amount']) }}
            </td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['product_discount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['coupon_discount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['referral_discount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['discounted_amount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['tax']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['shipping_charge']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['order_amount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['edit_due_amount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['edit_return_amount']) }}</td>
            <td>{{ translateIfKnown($transaction['delivered_by']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['deliveryman_incentive']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['admin_discount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['vendor_discount']) }}</td>
            <td>{{ orderMoney(order: $transaction, amount: $transaction['admin_commission']) }}</td>
            @if(isset($data['data-from']) && $data['data-from'] == 'admin')
                <td>{{ orderMoney(order: $transaction, amount: $transaction['admin_net_income']) }}</td>
            @endif
            <td>{{ orderMoney(order: $transaction, amount: $transaction['vendor_net_income']) }}</td>
            <td>{{ ucwords(translateIfKnown(str_replace('_',' ', $transaction['payment_method']))) }}</td>
            <td>
                {{ translate(str_replace('_',' ', $transaction['payment_status'])) }}
            </td>
        </tr>
    @endforeach
    </thead>
</table>
