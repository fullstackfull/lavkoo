<x-k.way>
    <x-k.way-to :href="route('admin.business-settings.web-config.index')" :open="Request::is('admin/business-settings/web-config')">{{ translate('General') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.website-setup')" :open="Request::is('admin/business-settings/website-setup')">{{ translate('Website_Setup') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.vendor-settings.index')" :open="Request::is('admin/business-settings/vendor-settings')">{{ translate('Vendors') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.product-settings.index')" :open="Request::is('admin/business-settings/product-settings')">{{ translate('Products') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.delivery-man-settings.index')" :open="Request::is('admin/business-settings/delivery-man-settings')">{{ translate('Delivery_Men') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.customer-settings')" :open="Request::is('admin/business-settings/customer-settings')">{{ translate('Customer') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.order-settings.index')" :open="Request::is('admin/business-settings/order-settings/index')">{{ translate('Orders') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.abandoned-cart.index')" :open="Request::is('admin/business-settings/abandoned-cart/index')">{{ translate('abandoned_cart_recovery') }}</x-k.way-to>
    @if(Route::has('admin.business-settings.auction-config') && getCheckAddonPublishedStatus(moduleName: 'Auction'))
        <x-k.way-to :href="route('admin.business-settings.auction-config')" :open="Request::is('admin/business-settings/auction-config')">{{ translate('Auction') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.business-settings.refund-setup')" :open="Request::is('admin/business-settings/refund-setup')">{{ translate('Refund') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.shipping-method.index')" :open="Request::is('admin/business-settings/shipping-method/index')">{{ translate('Shipping_Method') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.delivery-zone.index')" :open="Request::is('admin/business-settings/delivery-zone')">{{ translate('Delivery_Zone') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.business-settings.invoice-settings.index')" :open="Request::is('admin/business-settings/invoice-settings')">{{ translate('Invoice') }}</x-k.way-to>
</x-k.way>
