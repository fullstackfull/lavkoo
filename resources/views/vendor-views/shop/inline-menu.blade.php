@php($doors = app(\App\Services\Marketplace\OpenDoors::class))
@if ($doors->open(route('vendor.shop.payment-information.index')) || $doors->may('shop_settings.manage'))
<x-k.way :label="translate('Shop_Settings')">
    <x-k.way-to :href="route('vendor.shop.index')" :open="Request::is('vendor/shop/index') && !request()->has('pagetype')">{{ translate('Shop_Settings') }}</x-k.way-to>
    @if ($doors->open(route('vendor.shop.payment-information.index')))
        <x-k.way-to :href="route('vendor.shop.payment-information.index')" :open="Request::is('vendor/shop/payment-information')">{{ translate('Payment_Information') }}</x-k.way-to>
    @endif
    @if ($doors->may('shop_settings.manage'))
        <x-k.way-to :href="route('vendor.shop.other-setup')" :open="Request::is('vendor/shop/other-setup')">{{ translate('Other_Setup') }}</x-k.way-to>
    @endif
</x-k.way>
@endif
