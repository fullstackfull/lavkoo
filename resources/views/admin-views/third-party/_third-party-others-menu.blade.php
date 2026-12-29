@use('App\Services\DeliverySyria\DeliverySyriaConfigService')
@php $isAtTheCourier = Request::is(DeliverySyriaConfigService::PAGE); @endphp
<x-k.way>
    <x-k.way-to :href="route('admin.third-party.social-login.view')" :open="Request::is('admin/third-party/social-login/view')">{{ translate('social_Media') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.third-party.mail.index')" :open="Request::is('admin/third-party/mail')">{{ translate('mail_Configuration') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.third-party.sms-module')" :open="Request::is('admin/third-party/sms-module')">{{ translate('SMS_Configuration') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.third-party.map-api')" :open="Request::is('admin/third-party/map-api')">{{ translate('Google_Map_APIs') }}</x-k.way-to>
    @if ($isAtTheCourier || app(DeliverySyriaConfigService::class)->isOfferedToThisShop())
        <x-k.way-to :href="route('admin.third-party.delivery-syria')" :open="$isAtTheCourier">{{ translate('delivery_syria') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.third-party.storage-connection-settings.index')" :open="Request::is('admin/third-party/storage-connection-settings/index')">{{ translate('storage_Connection') }}</x-k.way-to>
</x-k.way>
