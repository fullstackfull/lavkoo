<x-k.way>
    <x-k.way-to :href="route('admin.business-settings.inhouse-shop')" :open="Request::is('admin/business-settings/inhouse-shop')">{{ translate('Shop_Settings') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.inhouse-shop-setup')" :open="Request::is('admin/business-settings/inhouse-shop/setup')">{{ translate('what_a_basket_of_our_shop_needs') }}</x-k.way-to>
</x-k.way>
