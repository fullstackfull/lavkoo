{{-- Where the order is now, in the words of the shop. --}}
<h{{ $level ?? 2 }} @class(['lk-where__now', 'is-lost' => $road->left !== null])>{{ match (true) {
    $road->left !== null => $road->left['name'],
    $road->hasArrived() => translate('your_order_has_arrived'),
    $order['order_status'] === 'confirmed' => translate('the_shop_said_yes_to_your_order'),
    $order['order_status'] === 'processing' => translate('the_shop_is_packing_your_order'),
    $order['order_status'] === 'out_for_delivery' => translate('your_order_is_on_its_way_to_you'),
    default => translate('the_shop_has_your_order'),
} }}</h{{ $level ?? 2 }}>
@if ($order['expected_delivery_date'] && $road->left === null && !$road->hasArrived())
    <p class="lk-where__when">{{ translate('expected_on') }} <time datetime="{{ $order['expected_delivery_date'] }}">{{ dateForItsReaders(date: $order['expected_delivery_date'], format: 'l j F') }}</time></p>
@elseif ($road->left !== null)
    <p class="lk-where__when">{{ translate($road->cameBack() ? 'it_had_arrived_and_went_back_to_the_shop' : 'it_left_the_road_before_your_door') }}</p>
@endif
