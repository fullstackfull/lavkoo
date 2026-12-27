@php
    use App\Utils\Helpers;

    $ordersIn = fn (string $status): string => route('admin.orders.list', [$status]);
    $inAll = fn (string $counted): ?string => isset($data[$counted]) ? number_format($data[$counted]) . ' ' . translate('in_total') : null;
@endphp
<x-k.attention class="k-desk__hand" :items="[
    [
        'count' => $data['waiting']['pending'],
        'text' => translate('orders_wait_to_be_confirmed'),
        'href' => $ordersIn('pending'),
        'leads' => true,
        'scene' => 'bag_full',
        'note' => $data['waiting_since'] ? translate('the_oldest_has_waited_since') . ' ' . dateForItsReaders($data['waiting_since'], 'j F') : null,
    ],
    ['count' => $data['waiting']['confirmed'], 'text' => translate('confirmed_orders_are_not_packed_yet'), 'href' => $ordersIn('confirmed')],
    ['count' => $data['waiting']['failed'], 'text' => translate('deliveries_failed'), 'href' => $ordersIn('failed'), 'tone' => 'danger'],
]">
    @if (Helpers::module_permission_check('catalog'))
        @foreach (['sold_out' => translate('products_are_sold_out'), 'low' => translate('products_are_running_out')] as $state => $words)
            <li data-k-stock="{{ $state }}" hidden>
                <a href="{{ route('admin.products.stock-limit-list', ['in_house']) }}" class="k-attention__item k-attention__item--{{ $state === 'sold_out' ? 'danger' : 'warning' }}">
                    <span class="k-attention__count k-num"></span>
                    <span class="k-attention__text">{{ $words }}</span>
                </a>
            </li>
        @endforeach
    @endif
</x-k.attention>
<x-k.journey class="k-desk__road" :title="translate('where_the_orders_are')"
             :steps="[
                 ['label' => translate('Pending'), 'count' => $data['pending'], 'href' => $ordersIn('pending'), 'key' => 'pending'],
                 ['label' => translate('Confirmed'), 'count' => $data['confirmed'], 'href' => $ordersIn('confirmed'), 'key' => 'confirmed'],
                 ['label' => translate('Packaging'), 'count' => $data['processing'], 'href' => $ordersIn('processing'), 'key' => 'processing'],
                 ['label' => translate('Out_For_Delivery'), 'count' => $data['out_for_delivery'], 'href' => $ordersIn('out_for_delivery'), 'key' => 'out_for_delivery'],
                 ['label' => translate('Delivered'), 'count' => $data['delivered'], 'href' => $ordersIn('delivered'), 'key' => 'delivered'],
             ]"
             :exits="[
                 ['label' => translate('Canceled'), 'count' => $data['canceled'], 'href' => $ordersIn('canceled'), 'key' => 'canceled', 'after' => 0],
                 ['label' => translate('Failed_To_Delivery'), 'count' => $data['failed'], 'href' => $ordersIn('failed'), 'key' => 'failed', 'after' => 3],
                 ['label' => translate('Returned'), 'count' => $data['returned'], 'href' => $ordersIn('returned'), 'key' => 'returned', 'after' => 4],
             ]" />
<x-k.totals class="k-desk__totals" :items="array_values(array_filter([
    ['label' => translate('orders'), 'value' => number_format($data['order']), 'icon' => 'orders', 'href' => $ordersIn('all'), 'name' => 'order', 'note' => translate('in_the_period')],
    ['label' => translate('new_customers'), 'value' => number_format($data['customer']), 'icon' => 'customers', 'href' => route('admin.customer.list'), 'name' => 'customer', 'note' => $inAll('getTotalCustomerCount')],
    ['label' => translate('new_stores'), 'value' => number_format($data['store']), 'icon' => 'store', 'href' => route('admin.vendors.vendor-list'), 'name' => 'store', 'note' => $inAll('getTotalVendorCount')],
    ['label' => translate('new_products'), 'value' => number_format($data['product']), 'icon' => 'catalog', 'name' => 'product', 'note' => translate('in_the_period')],
    isset($data['getTotalDeliveryManCount']) ? ['label' => translate('delivery_men'), 'value' => number_format($data['getTotalDeliveryManCount']), 'icon' => 'truck', 'href' => route('admin.delivery-man.list'), 'note' => translate('in_total')] : null,
]))" />
