{{-- The order that is nearest to the customer's door, large, on its road. --}}
<section class="lk-stage lk-lead" data-lk-scheme="dark" aria-label="{{ translate('nearest_to_your_door') }}">
    <div class="lk-lead__said">
        <p class="lk-lead__where">{{ match ($order['order_status']) {
            'pending' => translate('the_shop_has_your_order'),
            'confirmed' => translate('the_shop_said_yes_to_your_order'),
            'processing' => translate('the_shop_is_packing_your_order'),
            default => translate('your_order_is_on_its_way_to_you'),
        } }}</p>
        @include('web-views.users-profile.orders._facts', ['level' => 2])
        @include('web-views.users-profile.orders._goods', ['most' => 4, 'early' => true])
    </div>
    <div class="lk-lead__road">@include('web-views.partials._order-progress', ['order' => $order])</div>
    <div class="lk-lead__foot">
        <x-lk.price size="large" :now="webCurrencyConverter(amount: \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order)['totalAmount'])" />
        <div class="lk-lead__do">
            @include('web-views.users-profile.orders._actions')
            <x-lk.button kind="line" :href="route('account-order-details', ['id' => $order->id])">{{ translate('view_details') }}</x-lk.button>
            <x-lk.button kind="main" icon="route" :href="route('track-order.order-wise-result-view', ['order_id' => $order->id])">{{ translate('track_order') }}</x-lk.button>
        </div>
    </div>
</section>
