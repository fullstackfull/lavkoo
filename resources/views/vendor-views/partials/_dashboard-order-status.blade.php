<x-k.journey :title="translate('where_the_orders_are')"
             :steps="[
                 ['key' => 'pending', 'label' => translate('pending'), 'count' => $orderStatus['pending'], 'href' => route('vendor.orders.list', ['pending'])],
                 ['key' => 'confirmed', 'label' => translate('confirmed'), 'count' => $orderStatus['confirmed'], 'href' => route('vendor.orders.list', ['confirmed'])],
                 ['key' => 'processing', 'label' => translate('packaging'), 'count' => $orderStatus['processing'], 'href' => route('vendor.orders.list', ['processing'])],
                 ['key' => 'out_for_delivery', 'label' => translate('out_For_Delivery'), 'count' => $orderStatus['out_for_delivery'], 'href' => route('vendor.orders.list', ['out_for_delivery'])],
                 ['key' => 'delivered', 'label' => translate('delivered'), 'count' => $orderStatus['delivered'], 'href' => route('vendor.orders.list', ['delivered'])],
             ]"
             :exits="[
                 ['key' => 'canceled', 'after' => 0, 'label' => translate('canceled'), 'count' => $orderStatus['canceled'], 'href' => route('vendor.orders.list', ['canceled'])],
                 ['key' => 'failed', 'after' => 3, 'label' => translate('failed_To_Deliver'), 'count' => $orderStatus['failed'], 'href' => route('vendor.orders.list', ['failed'])],
                 ['key' => 'returned', 'after' => 4, 'label' => translate('returned'), 'count' => $orderStatus['returned'], 'href' => route('vendor.orders.list', ['returned'])],
             ]" />
<x-k.attention :items="[
    ['count' => $orderStatus['failed'], 'text' => translate('deliveries_failed'), 'href' => route('vendor.orders.list', ['failed']), 'tone' => 'danger'],
    ['count' => $orderStatus['pending'], 'text' => translate('orders_wait_to_be_confirmed'), 'href' => route('vendor.orders.list', ['pending'])],
    ['count' => $orderStatus['confirmed'], 'text' => translate('confirmed_orders_are_not_packed_yet'), 'href' => route('vendor.orders.list', ['confirmed'])],
]" />
