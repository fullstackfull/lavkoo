@php
    $onlyDigital = $order->details->isNotEmpty() && $order->details->every(fn($detail) => (json_decode($detail->product_details)->product_type ?? 'physical') !== 'physical');
    $orderSteps = array_values(array_filter([
        'pending' => [translate('order_placed'), 'bag'],
        'confirmed' => [translate('confirmed'), 'check'],
        'processing' => !$onlyDigital ? [translate('packaging'), 'box'] : null,
        'out_for_delivery' => !$onlyDigital ? [translate('out_for_delivery'), 'truck'] : null,
        'delivered' => [translate('delivered'), 'home'],
    ]));
    $orderStepNames = !$onlyDigital ? ['pending', 'confirmed', 'processing', 'out_for_delivery', 'delivered'] : ['pending', 'confirmed', 'delivered'];
    $orderStepReached = array_search(needle: $order['order_status'], haystack: $orderStepNames, strict: true);
@endphp

@if ($order['order_type'] === 'default_type' && $orderStepReached !== false)
    <ol class="lk-way" aria-label="{{ translate('track_order') }}">
        @foreach ($orderSteps as $position => [$name, $icon])
            <li class="{{ $position < $orderStepReached ? 'is-done' : ($position === $orderStepReached ? 'is-here' : '') }}"
                @if ($position === $orderStepReached) aria-current="step" @endif>
                <i class="lk-i lk-i-{{ $icon }}" aria-hidden="true"></i>
                <span>{{ $name }}</span>
            </li>
        @endforeach
    </ol>
@endif
