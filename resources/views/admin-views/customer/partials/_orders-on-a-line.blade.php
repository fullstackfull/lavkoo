{{-- Everything the customer ordered on one line that ends today. Expects `bought`, `line` (App\Services\Customer\OrdersOnALine), `orderStatusArray`. --}}
@php
    use App\Services\Customer\OrdersOnALine;
    use App\Utils\Helpers;

    $mayOpenOrders = Helpers::module_permission_check('orders');
    $figures = [
        'arrived' => ['completed' => $orderStatusArray['completed']],
        'open' => ['ongoing' => $orderStatusArray['ongoing']],
        'left' => ['canceled' => $orderStatusArray['canceled'], 'returned' => $orderStatusArray['returned'], 'failed' => $orderStatusArray['failed']],
        'refunded' => ['refunded' => $orderStatusArray['refunded']],
    ];
@endphp
<section class="k-fruit" aria-labelledby="k-fruit-title">
    <h2 class="visually-hidden" id="k-fruit-title">{{ translate('purchases') }}</h2>
    <dl class="k-fruit__sums">
        <div><dt>{{ translate('total_orders') }}</dt><dd class="k-num">{{ number_format($orderStatusArray['total_order']) }}</dd></div>
        @if ($bought->spent)<div><dt>{{ translate('spent_on_them') }}</dt><dd>@foreach ($bought->spent as $sum)<span class="k-num">{{ $sum }}</span>@endforeach</dd></div>@endif
        @if ($bought->last)<div class="is-quiet"><dt>{{ translate('last_order_placed') }}</dt><dd>{{ dateForItsReaders($bought->last, 'j F Y') }}</dd></div>@endif
    </dl>
    <div class="k-fruit__line">
        <svg viewBox="0 0 {{ OrdersOnALine::WIDTH }} {{ OrdersOnALine::HEIGHT }}" role="group" aria-label="{{ translate('every_circle_is_an_order_as_large_as_its_sum') }}">
            <path class="k-fruit__twig" d="M0 {{ OrdersOnALine::HEIGHT / 2 }} C160 {{ OrdersOnALine::HEIGHT / 2 - 7 }} 220 {{ OrdersOnALine::HEIGHT / 2 + 8 }} 330 {{ OrdersOnALine::HEIGHT / 2 }} S560 {{ OrdersOnALine::HEIGHT / 2 - 7 }} 640 {{ OrdersOnALine::HEIGHT / 2 }}" />
            @foreach ($line['dots'] as $dot)
                @php
                    $order = $dot['order'];
                    $says = orderMoney(order: $order, amount: $order['order_amount']);
                    $stands = translate('order') . ' ' . $order['id'] . ', ' . translate($order['order_status'] === 'processing' ? 'packaging' : ($order['order_status'] === 'failed' ? 'failed_to_deliver' : $order['order_status'])) . ', ' . dateForItsReaders($order['created_at'], 'j F Y');
                @endphp
                <{{ $mayOpenOrders ? 'a' : 'g' }} class="k-fruit__one is-{{ $dot['state'] }}" style="--k-i: {{ $loop->index }}" @if ($mayOpenOrders) href="{{ route('admin.orders.details', ['id' => $order['id']]) }}" @endif
                    aria-label="{{ $says }}, {{ $stands }}" data-k-tip="{{ $says }}" data-k-tip-note="{{ $stands }}">
                    <circle cx="{{ $dot['x'] }}" cy="{{ $dot['y'] }}" r="{{ $dot['r'] }}" />
                </{{ $mayOpenOrders ? 'a' : 'g' }}>
            @endforeach
        </svg>
        <p class="k-fruit__months" aria-hidden="true">
            @foreach ($line['months'] as $month)<span style="--k-at: {{ $month['at'] }}">{{ dateForItsReaders($month['day'], 'M') }}</span>@endforeach
            <b>{{ translate('today') }}</b>
        </p>
    </div>
    <ul class="k-fruit__key">
        @foreach ($figures as $state => $counts)
            <li class="is-{{ $state }}">
                @foreach ($counts as $status => $count)<span @class(['is-none' => $count === 0])>{{ translate($status) }} <b class="k-num">{{ number_format($count) }}</b></span>@endforeach
            </li>
        @endforeach
    </ul>
    <p class="k-fruit__note">{{ !$line['dots'] ? translate('no_orders_yet') : ($line['isCut'] ? translate('only_the_newest_orders_are_drawn') : translate('every_circle_is_an_order_as_large_as_its_sum')) }}</p>
</section>
