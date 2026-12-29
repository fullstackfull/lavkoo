{{-- Following one order: the whole garden, and beside it a sheet with what one needs while waiting. For the customer in the account and for a guest who looked it up.
     What a page pushes to `beside-the-road` stands under the sheet. --}}
<div class="lk-follow">
    <section class="lk-stage lk-follow__road" data-lk-scheme="dark" aria-label="{{ translate('track_order') }}">
        @include('web-views.users-profile.orders._road', ['tallOnly' => true])
    </section>
    <div class="lk-follow__side">
    <section class="lk-pane lk-follow__sheet">
        @include('web-views.users-profile.orders._where')
        @if ($order->order_status === 'out_for_delivery' && !$road->left && ($order->delivery_man_id || $order->delivery_service_name))
            <p class="lk-follow__soon"><x-lk.icon name="truck" />{{ translate('the_courier_is_on_his_way_to_you') }}</p>
        @endif
        @if(($order->order_type == 'default_type' || $order->delivery_man_id) && getWebConfig(name: 'order_verification') && !$road->left && !$road->hasArrived())
            <x-lk.ticket class="lk-code">
                <strong>{{translate('order_verification_code')}}</strong>
                <p>{{ translate('say_it_to_the_courier_only_when_the_parcel_is_in_your_hands') }}</p>
                <x-slot:stub><bdi class="lk-code__number">{{$order['verification_code']}}</bdi></x-slot:stub>
            </x-lk.ticket>
        @endif
        <div class="lk-follow__what">
            <ul class="lk-follow__things">
                @foreach ($order->details->take(3) as $detail)
                    <li>
                        <x-lk.arch :src="getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'product')" :width="112" :height="140" />
                        <b dir="auto">{{ Str::limit($detail?->productAllStatus?->name ?? json_decode($detail->product_details)?->name, 60) }}</b>
                        <bdi dir="ltr">× {{ $detail->qty }}</bdi>
                    </li>
                @endforeach
            </ul>
            <div class="lk-follow__sum">
                <p>{{ \App\Services\Monitoring\InWords::counted('piece', (int) $order->details->sum('qty')) }}</p>
                <x-lk.price size="large" :now="webCurrencyConverter(amount: \App\Utils\OrderManager::getOrderTotalPriceSummary(order: $order)['totalAmount'])" />
            </div>
        </div>
        <div class="lk-follow__do">
            @foreach ($ways as $way => $address)
                <x-lk.button :kind="$loop->first ? 'main' : 'quiet'" :href="$address" :data-toggle="str_starts_with($address, '#') ? 'modal' : null">{{ $way }}</x-lk.button>
            @endforeach
        </div>
    </section>
    @stack('beside-the-road')
    </div>
</div>
