{{-- The packing table: at each of its places the count, and the two parcels that have waited longest. --}}
@php
    use App\Utils\OrderManager;

    $places = [
        'pending' => ['name' => translate('to_confirm'), 'count' => $orderStatus['pending'], 'href' => route('vendor.orders.list', ['pending'])],
        'confirmed' => ['name' => translate('to_pack'), 'count' => $orderStatus['confirmed'], 'href' => route('vendor.orders.list', ['confirmed'])],
        'processing' => ['name' => translate('waits_for_the_rider'), 'count' => $orderStatus['processing'], 'href' => route('vendor.orders.list', ['processing'])],
    ];
    $behind = [
        ['name' => translate('delivered'), 'count' => $orderStatus['delivered'], 'href' => route('vendor.orders.list', ['delivered'])],
        ['name' => translate('failed_To_Deliver'), 'count' => $orderStatus['failed'], 'href' => route('vendor.orders.list', ['failed'])],
        ['name' => translate('returned'), 'count' => $orderStatus['returned'], 'href' => route('vendor.orders.list', ['returned'])],
        ['name' => translate('canceled'), 'count' => $orderStatus['canceled'], 'href' => route('vendor.orders.list', ['canceled'])],
    ];
    $oldest = collect($parcels)->flatten(1)->sortBy('created_at')->first();
@endphp
@if ($oldest)
    <p class="k-packing__first"><a href="{{ route('vendor.orders.details', [$oldest['id']]) }}" class="k-btn k-btn--primary">{{ translate('begin_with_order') }} <span class="k-num">{{ $oldest['id'] }}</span></a>
        <span>{{ translate('it_waits_since') }} {{ dateForItsReaders($oldest['created_at'], 'j F') }}</span></p>
@endif
<ol class="k-packing__table">
    @foreach ($places as $status => $place)
        <li @class(['k-packing__place', 'is-' . $status, 'is-empty' => !$place['count']])>
            <div class="k-packing__goods">
                @foreach ($parcels[$status] ?? [] as $order)
                    <a class="k-parcel" href="{{ route('vendor.orders.details', [$order['id']]) }}" style="--k-i: {{ $loop->index }}">
                        @if ($status === 'confirmed')
                            <img src="{{ getStorageImages(path: $order->details->first()?->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="58" height="66" loading="lazy">
                        @endif
                        <span class="k-parcel__said">
                            <b class="k-num">{{ $order['id'] }}</b>
                            <bdi>{{ $order['is_guest'] ? translate('guest_customer') : nameForItsReaders(trim($order->customer?->f_name . ' ' . $order->customer?->l_name)) }}</bdi>
                            @php($sum = orderMoney(order: $order, amount: OrderManager::getOrderTotalPriceSummary(order: $order)['totalAmount']))
                            <span class="k-num" style="--k-signs: {{ mb_strlen($sum) }}">{{ $sum }}</span>
                            <small>{{ dateForItsReaders($order['created_at'], 'j M') }}</small>
                        </span>
                    </a>
                @endforeach
                @if ($place['count'] > 2)<i class="k-packing__pile" aria-hidden="true"></i>@endif
                @if (!$place['count'])<span class="k-packing__none">{{ translate('nothing_here') }}</span>@endif
            </div>
            <a class="k-packing__name" href="{{ $place['href'] }}"><b class="k-num">{{ $place['count'] }}</b><span>{{ $place['name'] }}</span></a>
        </li>
    @endforeach
    <li @class(['k-packing__place', 'is-out', 'is-empty' => !$orderStatus['out_for_delivery']])>
        <div class="k-packing__goods"><x-k.scene name="van" :height="92" /></div>
        <a class="k-packing__name" href="{{ route('vendor.orders.list', ['out_for_delivery']) }}"><b class="k-num">{{ $orderStatus['out_for_delivery'] }}</b><span>{{ translate('out_For_Delivery') }}</span></a>
    </li>
</ol>
<ul class="k-packing__behind">
    @foreach ($behind as $left)
        <li><a href="{{ $left['href'] }}">{{ $left['name'] }} <b class="k-num">{{ $left['count'] }}</b></a></li>
    @endforeach
</ul>
