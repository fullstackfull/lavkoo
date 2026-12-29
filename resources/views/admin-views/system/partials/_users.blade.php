<x-k.leaders data-of="customers" :title="translate('top_customers')" :all="route('admin.customer.list', ['sorted' => '-orders'])"
             :empty="$top_customer && count($top_customer) > 0 ? null : translate('No_user_available')">
    @foreach($top_customer ?? [] as $customer)
        <x-k.leader :href="route('admin.customer.view', [$customer['id']])" :round="true"
                    :image="getStorageImages(path: $customer->image_full_url, type: 'backend-profile')"
                    :name="$customer['f_name'].' '.$customer['l_name']">
            <x-slot:sub>{{ $customer['email'] ?? translate('not_exist') }}</x-slot:sub>
            {{ number_format($customer['orders_count']) }}<small>{{ countedWord(of: 'order', count: $customer['orders_count']) }}</small>
        </x-k.leader>
    @endforeach
</x-k.leaders>
<x-k.leaders data-of="riders" :title="translate('Top_Delivery_Man')" :all="route('admin.delivery-man.list', ['sort_by' => 'rating'])"
             :empty="$topRatedDeliveryMan && count($topRatedDeliveryMan) > 0 ? null : translate('No_delivery_man_available')">
    @foreach($topRatedDeliveryMan ?? [] as $deliveryMan)
        @continue(!isset($deliveryMan['id']))
        <x-k.leader :href="route('admin.delivery-man.earning-statement-overview', [$deliveryMan['id']])" :round="true"
                    :image="getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile')"
                    :name="Str::limit($deliveryMan['f_name'].' '.$deliveryMan['l_name'], 25)">
            <x-slot:sub>{{ translate('order_delivered') }}: <span class="k-num">{{ $deliveryMan['delivered_orders_count'] }}</span></x-slot:sub>
            {{ number_format($deliveryMan['review_avg_rating'] ?? 0.00, 2, '.', ' ') }} <span class="k-leader__star" aria-hidden="true">★</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
