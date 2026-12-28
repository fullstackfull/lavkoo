{{-- One order of the past, its goods standing on their shelf. --}}
<li class="lk-past">
    <a class="lk-past__goods" href="{{ route('account-order-details', ['id' => $order->id]) }}" tabindex="-1" aria-hidden="true">@include('web-views.users-profile.orders._goods', ['most' => 3])</a>
    <div class="lk-past__said">@include('web-views.users-profile.orders._facts', ['level' => 4])</div>
    <div class="lk-past__state">@include('web-views.users-profile.orders._state')</div>
    <div class="lk-past__sum">
        @php($orderTotalPriceSummary = \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order))
        <x-lk.price :now="webCurrencyConverter(amount:  $orderTotalPriceSummary['totalAmount'])" />
    </div>
    <div class="lk-past__do">
        @include('web-views.users-profile.orders._actions')
        <x-lk.button kind="round" icon="chevron-end" directional :href="route('account-order-details', ['id' => $order->id])" :label="translate('View_Order_Details')" />
    </div>
</li>
