<x-k.leaders :title="translate('Top_Delivery_Man')" :all="route('vendor.delivery-man.list', ['sort_by' => 'rating'])"
             :empty="$topRatedDeliveryMan && count($topRatedDeliveryMan) > 0 ? null : translate('No_delivery_man_available')">
    @foreach($topRatedDeliveryMan ?? [] as $deliveryMan)
        @continue(!isset($deliveryMan['id']))
        <x-k.leader :href="route('vendor.delivery-man.wallet.index', ['id' => $deliveryMan['id']])" :round="true"
                    :image="getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile')"
                    :name="Str::limit($deliveryMan['f_name'].' '.$deliveryMan['l_name'], 25)">
            <x-slot:sub>{{ translate('order_delivered') }}: <span class="k-num">{{ $deliveryMan['delivered_orders_count'] }}</span></x-slot:sub>
            {{ number_format($deliveryMan['review_avg_rating'] ?? 0.00, 2, '.', ' ') }} <span class="k-leader__star" aria-hidden="true">★</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
