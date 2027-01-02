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
    @if ($data['to_order'] ?? 0)
        <li>
            <a href="{{ route('admin.marketplace.purchase-orders.suggested') }}" class="k-attention__item k-attention__item--warning">
                <span class="k-attention__count k-num">{{ number_format($data['to_order']) }}</span>
                <span class="k-attention__text">{{ translate('to_order_from_your_suppliers') }}</span>
            </a>
        </li>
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
{{-- Who came in the period: everyone a head, a shop front or a bottle, until there are too many of them and a mark stands for more than one. --}}
<section class="k-arrivals k-desk__totals" aria-labelledby="k-arrivals-title">
    <header>
        <h2 class="k-title" id="k-arrivals-title">{{ translate('what_is_new') }}</h2>
        <p class="k-note">
            <a href="{{ $ordersIn('all') }}">{{ translate('orders') }}: <b class="k-num" data-k-total="order">{{ number_format($data['order']) }}</b></a>
            @isset($data['getTotalDeliveryManCount'])
                <a href="{{ route('admin.delivery-man.list') }}">{{ translate('delivery_men') }}: <b class="k-num">{{ number_format($data['getTotalDeliveryManCount']) }}</b></a>
            @endisset
        </p>
    </header>
    <ul>
        <li class="k-arrivals__door" aria-hidden="true"><svg viewBox="0 0 62 62" width="62" height="62"><path class="is-glow" d="M12 60V29a19 19 0 0 1 38 0v31Z"/><path d="M12 60V29a19 19 0 0 1 38 0v31"/><path d="M19 60V31a12 12 0 0 1 24 0v29"/><path d="M19 31.5 34 36v24"/><circle class="is-dot" cx="30.5" cy="48" r="1.5"/><path d="M31 2.5v7"/></svg></li>
        @foreach ([
            ['name' => 'customer', 'label' => translate('new_customers'), 'href' => route('admin.customer.list'), 'all' => $inAll('getTotalCustomerCount')],
            ['name' => 'store', 'label' => translate('new_stores'), 'href' => route('admin.vendors.vendor-list'), 'all' => $inAll('getTotalVendorCount')],
            ['name' => 'product', 'label' => translate('new_products'), 'href' => null, 'all' => null],
        ] as $new)
            <li class="k-arrivals__of" data-k-crowd="{{ $new['name'] }}" style="--k-many:0">
                <i class="k-arrivals__crowd" aria-hidden="true"></i>
                <{{ $new['href'] ? 'a' : 'div' }} class="k-arrivals__said" @if ($new['href']) href="{{ $new['href'] }}" @endif>
                    <b class="k-num" data-k-total="{{ $new['name'] }}">{{ number_format($data[$new['name']]) }}</b>
                    <span>{{ $new['label'] }}@if ($new['all'])<small>{{ $new['all'] }}</small>@endif<small data-k-each="{{ translate('every_mark_stands_for') }}" hidden></small></span>
                </{{ $new['href'] ? 'a' : 'div' }}>
            </li>
        @endforeach
    </ul>
</section>
