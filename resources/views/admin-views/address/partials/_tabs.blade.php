{{-- The pages of the address system. Expects $active: overview | abilities | regions | cities | legacy | import. --}}
<x-k.way class="k-atlas__way" :label="translate('address_system')">
    <x-k.way-to :href="route('admin.address-system.index')" :open="$active === 'overview'">{{ translate('overview') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.address-system.abilities.index')" :open="$active === 'abilities'">{{ translate('address_abilities_title') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.address-system.regions.index')" :open="$active === 'regions'">{{ translate('address_regions') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.address-system.cities.index')" :open="$active === 'cities'">{{ translate('address_cities') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.address-system.legacy.index')" :open="$active === 'legacy'">{{ translate('address_legacy_title') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.address-system.import.index')" :open="$active === 'import'">{{ translate('import') }}</x-k.way-to>
</x-k.way>
