{{-- Where the orders of the period stand: a pile of parcels for each end, as high as its part of them. --}}
@php($in = max(1, $order_count['total_order']))
<section class="k-piles">
    <h2>{{ translate('total_Orders') }}: <b class="k-num">{{ number_format($order_count['total_order']) }}</b></h2>
    <ul>
        @foreach ([['delivered_order', translate('delivered'), 'done', translate('this_count_is_the_summation_of_delivered_orders')], ['ongoing_order', translate('ongoing'), 'way', translate('orders_that_wait_are_prepared_or_on_their_way')], ['canceled_order', translate('canceled'), 'back', translate('orders_that_were_canceled_failed_or_came_back')]] as [$name, $words, $look, $tip])
            <li class="is-{{ $look }}" style="--k-tall: {{ round($order_count[$name] / $in * 100, 1) }}" @if (!$order_count[$name]) data-k-nothing @endif>
                <span class="k-piles__place" aria-hidden="true"><i></i></span>
                <b class="k-num">{{ number_format($order_count[$name]) }}</b>
                <span>{{ $words }}<x-k.icon name="info" :size="14" tabindex="0" data-k-tip="{{ $tip }}" /></span>
            </li>
        @endforeach
    </ul>
</section>
