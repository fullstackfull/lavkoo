@php
    $ordersIn = fn (string $status): string => route('admin.orders.list', [$status]);
@endphp
<div class="k-stats k-overview__totals">
    <x-k.stat :label="translate('total_Order')" :value="$data['order']" icon="orders" :href="$ordersIn('all')" />
    <x-k.stat :label="translate('total_Stores')" :value="$data['store']" icon="store" :href="route('admin.vendors.vendor-list')" />
    <x-k.stat :label="translate('Total_Products')" :value="$data['product']" icon="catalog" />
    <x-k.stat :label="translate('Total_Customers')" :value="$data['customer']" icon="customers" :href="route('admin.customer.list')" />
</div>
<x-k.journey :title="translate('where_the_orders_are')"
             :steps="[
                 ['label' => translate('Pending'), 'count' => $data['pending'], 'href' => $ordersIn('pending')],
                 ['label' => translate('Confirmed'), 'count' => $data['confirmed'], 'href' => $ordersIn('confirmed')],
                 ['label' => translate('Packaging'), 'count' => $data['processing'], 'href' => $ordersIn('processing')],
                 ['label' => translate('Out_For_Delivery'), 'count' => $data['out_for_delivery'], 'href' => $ordersIn('out_for_delivery')],
                 ['label' => translate('Delivered'), 'count' => $data['delivered'], 'href' => $ordersIn('delivered')],
             ]"
             :exits="[
                 ['label' => translate('Canceled'), 'count' => $data['canceled'], 'href' => $ordersIn('canceled')],
                 ['label' => translate('Returned'), 'count' => $data['returned'], 'href' => $ordersIn('returned')],
                 ['label' => translate('Failed_To_Delivery'), 'count' => $data['failed'], 'href' => $ordersIn('failed')],
             ]" />
<x-k.attention :items="[
    ['count' => $data['failed'], 'text' => translate('deliveries_failed'), 'href' => $ordersIn('failed'), 'tone' => 'danger'],
    ['count' => $data['pending'], 'text' => translate('orders_wait_to_be_confirmed'), 'href' => $ordersIn('pending')],
    ['count' => $data['confirmed'], 'text' => translate('confirmed_orders_are_not_packed_yet'), 'href' => $ordersIn('confirmed')],
]" />
