<x-k.way :label="translate('pages_of_the_riders_file')">
    <x-k.way-to :href="route('vendor.delivery-man.wallet.index', ['id' => $deliveryMan['id']])" :open="Request::is('vendor/delivery-man/wallet/index*') || Request::is('vendor/delivery-man/wallet/cash-collect*')">{{ translate('money_between_you') }}</x-k.way-to>
    <x-k.way-to :href="route('vendor.delivery-man.wallet.order-history', ['id' => $deliveryMan['id']])" :open="Request::is('vendor/delivery-man/wallet/order-history*')">{{ translate('their_deliveries') }}</x-k.way-to>
    <x-k.way-to :href="route('vendor.delivery-man.wallet.earning', ['id' => $deliveryMan['id']])" :open="Request::is('vendor/delivery-man/wallet/earning*')">{{ translate('what_they_earned') }}</x-k.way-to>
    <x-k.way-to :href="route('vendor.delivery-man.rating', ['id' => $deliveryMan['id']])" :open="Request::is('vendor/delivery-man/rating*')">{{ translate('what_is_said_of_them') }}</x-k.way-to>
</x-k.way>
