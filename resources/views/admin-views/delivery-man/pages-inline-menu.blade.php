<x-k.way>
    <x-k.way-to :href="route('admin.delivery-man.earning-statement-overview', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/earning-statement-overview/*')">{{translate('overview')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.delivery-man.order-history-log', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/order-history-log*')">{{translate('order_History_Log')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.delivery-man.order-wise-earning', ['id' => $deliveryMan['id']])" :open="Request::is('admin/delivery-man/order-wise-earning*')">{{translate('earning')}}</x-k.way-to>
</x-k.way>
