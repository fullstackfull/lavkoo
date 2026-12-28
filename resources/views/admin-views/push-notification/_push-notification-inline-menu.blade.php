<x-k.way>
    <x-k.way-to :href="route('admin.push-notification.index', ['type' => 'customer', 'market' => request('market')])" :open="Request::is('admin/push-notification/index') && (!request('type') || request('type') == 'customer')">{{ translate('Customer') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.push-notification.index', ['type' => 'vendor', 'market' => request('market')])" :open="Request::is('admin/push-notification/index') && request('type') == 'vendor'">{{ translate('Vendor') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.push-notification.index', ['type' => 'deliveryman', 'market' => request('market')])" :open="Request::is('admin/push-notification/index') && request('type') == 'deliveryman'">{{ translate('Deliveryman') }}</x-k.way-to>
</x-k.way>
