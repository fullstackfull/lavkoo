{{-- What one asks before buying, and only what the shop knows of it today. --}}
@php
    $isThere = $product['product_type'] !== 'physical' || $product->current_stock > 0;
    $onDelivery = $product['product_type'] == 'physical' && (getWebConfig(name: 'cash_on_delivery')['status'] ?? 0);
    $online = getWebConfig(name: 'digital_payment')['status'] ?? 0;
    $payment = $onDelivery ? ($online ? 'pay_online_or_on_delivery' : 'cash_on_delivery') : ($online ? 'digital_payment' : null);
    $daysToReturn = $product['product_type'] == 'physical' && $product->refundable ? app(\App\Services\Marketplace\CategoryGovernanceService::class)->returnWindowDays(categoryId: $product->category_id) : 0;
    $shortestExpiry = app(\App\Services\Marketplace\Batches\BatchesFollowTheStock::class)->shortestExpiryToShow(productId: $product->id);
@endphp
<ul class="lk-facts">
    <li @class(['is-there' => $isThere, 'is-gone' => !$isThere])><x-lk.icon :name="$isThere ? 'check-circle' : 'clock'" />{{ translate($isThere ? 'available_now' : 'out_of_stock') }}</li>
    @if ($product->minimum_order_qty > 1)
        <li><x-lk.icon name="layers" /><span>{{ translate('minimum_order_quantity') }}: <bdi>{{ $product->minimum_order_qty }}</bdi></span></li>
    @endif
    @if ($shortestExpiry)
        <li><x-lk.icon name="hourglass" /><span>{{ translate('nearest_expiry') }}: <bdi>{{ dateForItsReaders($shortestExpiry, 'j M Y') }}</bdi></span></li>
    @endif
    @if ($payment)
        <li><x-lk.icon :name="$onDelivery ? 'cash' : 'card'" />{{ translate($payment) }}</li>
    @endif
    @if ($daysToReturn > 0)
        <li><x-lk.icon name="undo" />{{ translate('return_within') }} {{ countOf(of: 'day', count: $daysToReturn) }}</li>
    @endif
    @if ($product['product_type'] == 'digital')
        <li><x-lk.icon name="download" />{{ translate('Digital_Product') }}</li>
    @endif
    @if ($__authenticity)
        <li><x-lk.icon name="shield-check" />{{ $__authenticity }}</li>
    @endif
    @if ($__offEnds)
        <li><x-lk.icon name="hourglass" />{{ translate('discount_for_a_limited_time') }}</li>
    @endif
</ul>
