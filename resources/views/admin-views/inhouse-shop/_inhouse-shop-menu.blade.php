<x-k.way>
    <x-k.way-to :href="route('admin.business-settings.inhouse-shop')" :open="Request::is('admin/business-settings/inhouse-shop')">{{ translate('Shop_Settings') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.inhouse-shop-setup')" :open="Request::is('admin/business-settings/inhouse-shop/setup')">{{ translate('Others') }}</x-k.way-to>
</x-k.way>
