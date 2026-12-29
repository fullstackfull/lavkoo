<x-k.way>
    <x-k.way-to :href="route('admin.system-setup.environment-setup')" :open="Request::is('admin/system-setup/environment-setup')">{{ translate('how_the_shop_runs') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.app-settings')" :open="Request::is('admin/system-setup/app-settings')">{{ translate('App_Settings') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.app-deep-link')" :open="Request::is('admin/system-setup/app-deep-link')">{{ translate('links_that_open_the_app') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.software-update')" :open="Request::is('admin/system-setup/software-update')">{{ translate('Software_Update') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.language.index')" :open="Request::is('admin/system-setup/language')">{{ translate('languages') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.currency.view')" :open="Request::is('admin/system-setup/currency/*')">{{ translate('currencies') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.system-setup.db-index')" :open="Request::is('admin/system-setup/db-index')">{{ translate('empty_the_database') }}</x-k.way-to>
</x-k.way>
