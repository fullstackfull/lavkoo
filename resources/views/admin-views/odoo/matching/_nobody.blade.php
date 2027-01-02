<x-k.empty scene="rings_apart" :title="translate('no_company_is_connected_to_odoo_yet')" :text="translate('when_one_is_connected_its_records_are_compared_here')">
    <x-slot:action><x-k.button :href="route('admin.accounting.odoo.index')" variant="primary">{{ translate('the_connection') }}</x-k.button></x-slot:action>
</x-k.empty>
