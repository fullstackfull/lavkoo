<x-k.way>
    <x-k.way-to :href="route('admin.system-setup.environment-setup')" :open="Request::is('admin/system-setup/environment-setup')">{{ translate('Environment_Settings') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.app-settings')" :open="Request::is('admin/system-setup/app-settings')">{{ translate('App_Settings') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.app-deep-link')" :open="Request::is('admin/system-setup/app-deep-link')">{{ translate('App_Deep_Link_Setup') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.software-update')" :open="Request::is('admin/system-setup/software-update')">{{ translate('Software_Update') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.language.index')" :open="Request::is('admin/system-setup/language')">{{ translate('Language') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.currency.view')" :open="Request::is('admin/system-setup/currency/*')">{{ translate('Currency') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.db-index')" :open="Request::is('admin/system-setup/db-index')">{{ translate('Clean_Database') }}</x-k.way-to>
</x-k.way>
