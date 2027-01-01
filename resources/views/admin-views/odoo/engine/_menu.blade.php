<x-k.way :label="translate('odoo_the_shops_and_odoo')">
    <x-k.way-to :href="route('admin.accounting.odoo.shops.index')" :open="Route::is('admin.accounting.odoo.shops.index', 'admin.accounting.odoo.shops.connections.*', 'admin.accounting.odoo.shops.streams.*')">{{ translate('odoo_the_whole') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.shops.ties.index')" :open="Route::is('admin.accounting.odoo.shops.ties.*')">{{ translate('odoo_what_is_which') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.shops.waiting.index')" :open="Route::is('admin.accounting.odoo.shops.waiting.*')">{{ translate('waits_for_a_person') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.shops.trail')" :open="Route::is('admin.accounting.odoo.shops.trail')">{{ translate('odoo_who_changed_what') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.documents.index')" :open="Route::is('admin.accounting.odoo.documents.*')">{{ translate('odoo_documents') }}</x-k.way-to>
    @if (app(\App\Services\Odoo\Channels\ChannelMoney::class)->keepsStatements())<x-k.way-to :href="route('admin.accounting.odoo.settlements.index')" :open="Route::is('admin.accounting.odoo.settlements.*')">{{ translate('what_the_channels_owe') }}</x-k.way-to>@endif
    <x-k.way-to :href="route('admin.accounting.odoo.taxes.index')">{{ translate('tax_file') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.index')">{{ translate('odoo_the_books') }}</x-k.way-to>
</x-k.way>
