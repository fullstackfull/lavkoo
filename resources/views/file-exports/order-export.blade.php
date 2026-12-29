@use('App\Services\Documents\SheetFacts')
@php
    $inWords = fn (string $status): string => translate($status === 'failed' ? 'failed_to_deliver' : $status);
    $hasOwnDays = ($data['date_type'] ?? null) === 'custom_date' && filled($data['from'] ?? null) && filled($data['to'] ?? null);
    // Own days of which one is missing narrow nothing, and a span the list does not follow is not named.
    $period = in_array($data['date_type'] ?? null, ['today', 'this_week', 'this_month', 'this_year'], true) || $hasOwnDays ? $data['date_type'] : 'all';
    $facts = [
        translate('filter_criteria') => [
            translate('order_Status') => $data['order_status'] === 'all' ? null : $inWords($data['order_status']),
            translate('order_Type') => translate(match ($data['order_type']) {
                'admin' => 'inhouse',
                'default_type' => 'website_order',
                default => $data['order_type'],
            }),
            translate('store') => $data['seller']?->shop?->name ?? translate('all'),
            translate('customer_Name') => SheetFacts::person(person: $data['customer'] ?? null) ?: translate('All_Customers'),
            ...SheetFacts::period(type: $period, from: $hasOwnDays ? $data['from'] : null, to: $hasOwnDays ? $data['to'] : null),
            translate('search') => $data['searchValue'] ?? null,
        ],
        ...$data['order_status'] === 'all' ? [translate('order_Status') => SheetFacts::side(counts: collect($data['status_array'])->mapWithKeys(fn (int|string $count, string $status): array => [$inWords($status) => $count])->all())] : [],
    ];
@endphp
<table>
    <thead>
    <x-sheet.head :title="translate('order_List')" :facts="$facts"/>
    <tr>
        <th> {{ translate('SL') }}    </th>
        <th> {{ translate('Order_ID') }}    </th>
        <th> {{ translate('Order_Date') }}    </th>
        <th> {{ translate('Customer_Name') }}    </th>
        @if(isset($data['data-from']) && $data['data-from'] == 'admin')
            <th> {{ translate('Store_Name') }}    </th>
        @endif
        <th> {{ translate('Total_Items') }}    </th>
        <th> {{ translate('Item_Price') }}    </th>
        <th> {{ translate('Item_Discount') }}    </th>
        <th> {{ translate('Coupon_Discount') }}    </th>
        <th> {{ translate('referral_Discount') }} </th>
        <th> {{ translate('extra_Discount') }}    </th>
        <th> {{ translate('Discounted_Amount') }}    </th>
        <th> {{ translate('Vat/Tax') }}    </th>
        <th> {{ translate('Shipping') }}    </th>
        <th> {{ translate('Total_Amount') }}    </th>
        <th> {{ translate('Payment_Status') }}</th>
        @if($data['order_status'] == 'all')
            <th> {{ translate('Order_Status') }}</th>
        @endif
        <th> {{ translate('Edited_Status') }}</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($data['orders'] as $key=>$order)
        @php
            $orderTotalPriceSummary = \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order);
        @endphp
        @php
            if ($order->extra_discount_type == 'percent') {
                $extra_discount = $order->total_price*$order->extra_discount /100;
            }else {
                $extra_discount = $order->extra_discount;
            }
            $extraDiscountFinal = $order->is_shipping_free == 1 ? $extra_discount : 0;
            $totalAmount = ($order?->order_amount ?? 0) + $extraDiscountFinal;
        @endphp

        <tr>
            <td> {{++$key}}    </td>
            <td> {{$order->id}}    </td>
            <td> {{date('d M, Y h:i A',strtotime($order->created_at)) }}</td>
            <td> {{ucwords($order->is_guest == 0 ? nameForItsReaders(($order?->customer?->f_name ?? translate('not_found')) .' '. $order?->customer?->l_name) : translate('guest_customer')) }}    </td>
            @if(isset($data['data-from']) && $data['data-from'] == 'admin')
                <td> {{ucwords($order?->seller_is == 'seller' ? ($order?->seller?->shop->name ?? translate('not_found')) : translate('inhouse')) }}    </td>
            @endif
            <td> {{ $orderTotalPriceSummary['totalItemQuantity'] ?? 0 }} </td>
            <td> {{orderMoney(order: $order, amount: $orderTotalPriceSummary['itemPrice'] ?? 0) }} </td>
            <td> {{orderMoney(order: $order, amount: $order?->total_discount ?? 0) }} </td>
            <td> {{orderMoney(order: $order, amount: $orderTotalPriceSummary['couponDiscount'] ?? 0) }}</td>
            <td>{{orderMoney(order: $order, amount: $orderTotalPriceSummary['referAndEarnDiscount'] ?? 0) }}</td>
            @php
                $extraDiscountAmount = ($order?->is_shipping_free == 0 ? $orderTotalPriceSummary['extraDiscount'] : 0);
            @endphp
            <td> {{orderMoney(order: $order, amount: $extraDiscountAmount) }}</td>
            <td> {{orderMoney(order: $order, amount: $orderTotalPriceSummary['subTotal'] ?? 0) }}  </td>
            <td> {{orderMoney(order: $order, amount: $orderTotalPriceSummary['taxTotal'] ?? 0) }}    </td>
            <td> {{orderMoney(order: $order, amount: $orderTotalPriceSummary['shippingTotal'] ?? 0) }}    </td>
            <td> {{orderMoney(order: $order, amount: $orderTotalPriceSummary['totalAmount'] ?? 0) }}</td>
            <td> {{ translate($order->payment_status) }}</td>
            @if($data['order_status'] == 'all')
                <td> {{ translate($order->order_status) }}</td>
            @endif
            <td> {{ $order->edited_status ? translate('Modified') : translate('Unmodified') }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
