{{-- Of all orders of the period: what arrived, what is on its way and what did not come to be, side by side, each as high as its share beside the highest. --}}
@php
    $stands = [
        'delivered_order' => ['completed', 'delivered', translate('this_count_is_the_summation_of_delivered_orders')],
        'ongoing_order' => ['ongoing', 'on-the-road', translate('this_count_is_the_summation_of') . ' ' . translate('pending') . ', ' . translate('confirmed') . ', ' . translate('packaging') . ', ' . translate('out_for_delivery_orders')],
        'canceled_order' => ['canceled', 'gone', translate('this_count_is_the_summation_of') . ' ' . translate('failed_to_deliver') . ', ' . translate('canceled') . ', ' . translate('and') . ' ' . translate('returned_orders')],
    ];
    $all = max(1, (int) $order_count['total_order']);
    $most = max(1, ...array_map(static fn (string $name): int => (int) $order_count[$name], array_keys($stands)));
@endphp
<section class="k-where">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('where_the_orders_stand') }}</h2><span class="k-note">{{ translate('total_Orders') }}: <b class="k-num">{{ number_format($order_count['total_order']) }}</b></span></header>
    <ul class="k-where__row">
        @foreach ($stands as $name => [$words, $mark, $counts])
            <li class="is-{{ $mark }}" style="--k-share: {{ round($order_count[$name] / $most * 100, 2) }}" data-k-tip="{{ $counts }}">
                <i class="k-where__share" aria-hidden="true"></i>
                <b class="k-num" data-k-count="{{ $order_count[$name] }}">{{ number_format($order_count[$name]) }}</b>
                <span><i class="k-mark k-mark--{{ $mark }}" aria-hidden="true"></i>{{ translate($words) }}<small class="k-num">{{ percentInFigures(figure: round($order_count[$name] / $all * 100, 1)) }}</small></span>
            </li>
        @endforeach
    </ul>
</section>
