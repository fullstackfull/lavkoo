<x-k.way>
    <x-k.way-to :href="route('admin.third-party.firebase-configuration.setup')" :open="Request::is('admin/third-party/firebase-configuration/setup')">{{ translate('configuration') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.third-party.firebase-configuration.authentication')" :open="Request::is('admin/third-party/firebase-configuration/authentication')">{{ translate('authentication') }}</x-k.way-to>
</x-k.way>
