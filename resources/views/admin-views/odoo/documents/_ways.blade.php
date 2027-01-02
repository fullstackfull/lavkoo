<x-k.way :label="translate('odoo_documents')">
    <x-k.way-to :href="route('admin.accounting.odoo.documents.index')" :open="Route::is('admin.accounting.odoo.documents.index')">{{ translate('odoo_documents') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.documents.choices.index')" :open="Route::is('admin.accounting.odoo.documents.choices.*')">{{ translate('odoo_choices') }}</x-k.way-to>
</x-k.way>
